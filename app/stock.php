<?php
/**
 * Warehouse domain logic: bin isolation, FEFO allocation, picking, returns.
 * Kept in one place so every page applies the same business rules.
 */

function next_no(string $table, string $column, string $prefix): string
{
    $n = (int) val("SELECT COALESCE(MAX(id),0) FROM $table") + 1;
    return $prefix . '-' . date('ym') . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
}

/** Bins that belong to a zone. */
function zone_bins(int $zoneId): array
{
    return all('SELECT * FROM bins WHERE zone_id = ? ORDER BY code', [$zoneId]);
}

/** Isolate bins and suspend picking for every available batch stored in them. */
function isolate_bins(array $binIds, string $reason): int
{
    $binIds = array_values(array_filter(array_map('intval', $binIds)));
    if (!$binIds) {
        return 0;
    }
    $in = implode(',', array_fill(0, count($binIds), '?'));
    q("UPDATE bins SET is_isolated = 1, isolated_at = NOW(), isolation_reason = ? WHERE id IN ($in)",
        array_merge([$reason], $binIds));
    $st = q("UPDATE batches SET status = 'isolated' WHERE bin_id IN ($in) AND status = 'available' AND qty_kg > 0",
        $binIds);
    return $st->rowCount();
}

/** Lift the isolation and make the stock available for picking again. */
function release_bins(array $binIds): int
{
    $binIds = array_values(array_filter(array_map('intval', $binIds)));
    if (!$binIds) {
        return 0;
    }
    $in = implode(',', array_fill(0, count($binIds), '?'));
    q("UPDATE bins SET is_isolated = 0, isolated_at = NULL, isolation_reason = NULL WHERE id IN ($in)", $binIds);
    $st = q("UPDATE batches SET status = 'available' WHERE bin_id IN ($in) AND status = 'isolated'", $binIds);
    return $st->rowCount();
}

/**
 * Release any open picking line that points at a batch which is about to be
 * scrapped, so reservations and order counters stay consistent.
 */
function cancel_open_picking_for_batch(int $batchId, ?int $userId = null): void
{
    $rows = all("SELECT pi.*, pl.order_id, pl.id AS list_id
        FROM picking_items pi JOIN picking_lists pl ON pl.id = pi.list_id
        WHERE pi.batch_id = ? AND pl.status = 'open'", [$batchId]);
    foreach ($rows as $r) {
        q('DELETE FROM picking_items WHERE id = ?', [$r['id']]);
        q('UPDATE order_items SET allocated_kg = GREATEST(allocated_kg - ?, 0)
             WHERE order_id = ? AND product_id = ?', [$r['qty_kg'], $r['order_id'], $r['product_id']]);
        $left = (int) val('SELECT COUNT(*) FROM picking_items WHERE list_id = ?', [$r['list_id']], 0);
        if ($left === 0) {
            update_row('picking_lists', $r['list_id'], ['status' => 'cancelled']);
            $otherOpen = (int) val("SELECT COUNT(*) FROM picking_lists WHERE order_id = ? AND status = 'open'", [$r['order_id']], 0);
            if (!$otherOpen) {
                update_row('orders', $r['order_id'], ['status' => 'confirmed']);
            }
        }
    }
}

/**
 * Scrap the isolated stock of the given bins after a humidity incident.
 * Writes one loss record and one negative movement per batch, releases any
 * reservation first (the CHECK constraint forbids reserved > on hand).
 */
function scrap_isolated_stock(array $binIds, int $userId, string $note, string $reason = 'humidity'): array
{
    $binIds = array_values(array_filter(array_map('intval', $binIds)));
    if (!$binIds) {
        return [];
    }
    $in = implode(',', array_fill(0, count($binIds), '?'));
    $batches = all("SELECT * FROM batches WHERE bin_id IN ($in) AND status = 'isolated' AND qty_kg > 0", $binIds);
    $scrapped = [];
    foreach ($batches as $b) {
        $qty = (float) $b['qty_kg'];
        if ((float) $b['reserved_kg'] > 0) {
            cancel_open_picking_for_batch((int) $b['id'], $userId);
        }
        $lossId = insert_row('losses', [
            'batch_id' => $b['id'], 'qty_kg' => $qty, 'reason' => $reason,
            'note' => $note, 'reported_by' => $userId,
        ]);
        insert_row('inventory_movements', [
            'batch_id' => $b['id'], 'movement_type' => 'scrap', 'qty_kg' => -$qty,
            'ref_type' => 'loss', 'ref_id' => $lossId, 'note' => $note, 'user_id' => $userId,
        ]);
        update_row('batches', $b['id'], ['qty_kg' => 0, 'reserved_kg' => 0, 'status' => 'scrapped']);
        $scrapped[] = $b['batch_no'];
    }
    return $scrapped;
}

/**
 * FEFO candidates: available stock, not expired, bin not isolated,
 * ordered by expiry date then inbound date (oldest first).
 */
function fefo_batches(int $productId): array
{
    return all("SELECT b.*, bin.code AS bin_code, bin.is_isolated
        FROM batches b
        LEFT JOIN bins bin ON bin.id = b.bin_id
        WHERE b.product_id = ? AND b.status = 'available'
          AND b.qty_kg > b.reserved_kg
          AND (b.expiry_date IS NULL OR b.expiry_date >= CURDATE())
          AND (bin.id IS NULL OR bin.is_isolated = 0)
        ORDER BY b.expiry_date IS NULL, b.expiry_date ASC, b.inbound_date ASC, b.id ASC", [$productId]);
}

/**
 * Allocate an order using FEFO and build its picking list.
 * Returns ['list_id' => int|null, 'shortfalls' => [product => kg], 'lines' => int].
 */
function allocate_order(int $orderId, int $userId): array
{
    $order = one('SELECT * FROM orders WHERE id = ?', [$orderId]);
    if (!$order || !in_array($order['status'], ['confirmed'], true)) {
        return ['list_id' => null, 'shortfalls' => [], 'error' => 'Only confirmed orders can be allocated.'];
    }
    $existing = one("SELECT * FROM picking_lists WHERE order_id = ? AND status = 'open'", [$orderId]);
    if ($existing) {
        return ['list_id' => (int) $existing['id'], 'shortfalls' => [], 'error' => 'This order already has an open picking list.'];
    }

    $items = all('SELECT oi.*, p.name AS product_name FROM order_items oi
        JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?', [$orderId]);
    if (!$items) {
        return ['list_id' => null, 'shortfalls' => [], 'error' => 'The order has no lines.'];
    }

    $listId = insert_row('picking_lists', [
        'list_no' => next_no('picking_lists', 'list_no', 'PK'), 'order_id' => $orderId,
        'status' => 'open', 'created_by' => $userId,
    ]);
    $shortfalls = [];
    $seq = 0;
    $totalAllocated = 0.0;

    foreach ($items as $item) {
        $need = (float) $item['qty_kg'] - (float) $item['picked_kg'] - (float) $item['allocated_kg'];
        if ($need <= 0) {
            continue;
        }
        foreach (fefo_batches((int) $item['product_id']) as $batch) {
            if ($need <= 0) {
                break;
            }
            $free = (float) $batch['qty_kg'] - (float) $batch['reserved_kg'];
            $take = min($free, $need);
            if ($take <= 0) {
                continue;
            }
            $seq++;
            insert_row('picking_items', [
                'list_id' => $listId, 'batch_id' => $batch['id'], 'product_id' => $item['product_id'],
                'qty_kg' => $take, 'picked_kg' => 0, 'seq' => $seq,
            ]);
            q('UPDATE batches SET reserved_kg = reserved_kg + ? WHERE id = ?', [$take, $batch['id']]);
            q('UPDATE order_items SET allocated_kg = allocated_kg + ? WHERE id = ?', [$take, $item['id']]);
            $need -= $take;
            $totalAllocated += $take;
        }
        if ($need > 0.0001) {
            $shortfalls[$item['product_name']] = round($need, 3);
        }
    }

    if ($totalAllocated <= 0) {
        q('DELETE FROM picking_lists WHERE id = ?', [$listId]);
        return ['list_id' => null, 'shortfalls' => $shortfalls, 'error' => 'No eligible stock is available for this order.'];
    }

    update_row('orders', $orderId, ['status' => 'allocated']);
    audit('allocate', 'order', $orderId, 'FEFO allocation created picking list #' . $listId);
    return ['list_id' => $listId, 'shortfalls' => $shortfalls, 'lines' => $seq];
}

/**
 * Confirm a picking list: validate every line against live stock, deduct the
 * picked quantity, release the reservation, write the order line counters and
 * create the delivery document. Returns ['error' => ...] on a blocked line.
 */
function confirm_picking(int $listId, int $userId): array
{
    $list = one('SELECT * FROM picking_lists WHERE id = ?', [$listId]);
    if (!$list || $list['status'] !== 'open') {
        return ['error' => 'This picking list is not open.'];
    }
    $order = one('SELECT * FROM orders WHERE id = ?', [$list['order_id']]);
    $items = all('SELECT pi.*, b.batch_no, b.status AS batch_status, b.qty_kg, b.reserved_kg,
            bin.code AS bin_code, bin.is_isolated, p.name AS product_name
        FROM picking_items pi
        JOIN batches b ON b.id = pi.batch_id
        JOIN products p ON p.id = pi.product_id
        LEFT JOIN bins bin ON bin.id = b.bin_id
        WHERE pi.list_id = ? ORDER BY pi.seq', [$listId]);

    // Validation pass: nothing is written when a single line is blocked.
    foreach ($items as $it) {
        $take = (float) $it['picked_kg'];
        if ($take <= 0) {
            continue;
        }
        if ($take > (float) $it['qty_kg'] + 0.0001) {
            return ['error' => 'Picked quantity for ' . $it['batch_no'] . ' exceeds the allocated quantity.'];
        }
        if ($it['batch_status'] !== 'available') {
            return ['error' => 'Batch ' . $it['batch_no'] . ' is ' . $it['batch_status']
                . ' and cannot be picked. Release the bin or cancel the picking line first.'];
        }
        if ((int) $it['is_isolated'] === 1) {
            return ['error' => 'Bin ' . ($it['bin_code'] ?? '—') . ' is isolated after a humidity alert. '
                . 'Close the alert before picking ' . $it['batch_no'] . '.'];
        }
    }

    $picked = 0;
    foreach ($items as $it) {
        $take  = (float) $it['picked_kg'];
        $alloc = (float) $it['qty_kg'];
        if ($take > 0) {
            q('UPDATE batches SET qty_kg = qty_kg - ?, reserved_kg = GREATEST(reserved_kg - ?, 0)
                 WHERE id = ?', [$take, $alloc, $it['batch_id']]);
            q('UPDATE batches SET status = IF(qty_kg <= 0, \'depleted\', status) WHERE id = ?',
                [$it['batch_id']]);
            insert_row('inventory_movements', [
                'batch_id' => $it['batch_id'], 'movement_type' => 'outbound', 'qty_kg' => -$take,
                'ref_type' => 'picking_list', 'ref_id' => $listId,
                'note' => 'Picked for order ' . $order['order_no'] . ' from bin ' . ($it['bin_code'] ?? '—'),
                'user_id' => $userId,
            ]);
        } else {
            // line not picked: give the reserved stock back straight away
            q('UPDATE batches SET reserved_kg = GREATEST(reserved_kg - ?, 0) WHERE id = ?', [$alloc, $it['batch_id']]);
        }
        // consume the reservation on the order line and record what left the shelf
        q('UPDATE order_items SET allocated_kg = GREATEST(allocated_kg - ?, 0),
             picked_kg = picked_kg + ?
             WHERE order_id = ? AND product_id = ?',
            [$alloc, $take, $order['id'], $it['product_id']]);
        $picked += $take;
    }
    if ($picked <= 0) {
        return ['error' => 'Enter at least one picked quantity.'];
    }

    update_row('picking_lists', $listId, ['status' => 'picked', 'picked_at' => date('Y-m-d H:i:s'), 'picked_by' => $userId]);
    $remaining = (float) val('SELECT COALESCE(SUM(qty_kg - picked_kg),0) FROM order_items WHERE order_id = ?',
        [$order['id']], 0);
    update_row('orders', $order['id'], ['status' => $remaining > 0.0001 ? 'confirmed' : 'picked']);

    $deliveryId = insert_row('deliveries', [
        'delivery_no' => next_no('deliveries', 'delivery_no', 'DN'),
        'order_id'    => $order['id'],
        'destination' => $order['customer_name'],
        'status'      => 'pending',
        'created_by'  => $userId,
    ]);
    foreach (all('SELECT * FROM picking_items WHERE list_id = ? AND picked_kg > 0', [$listId]) as $it) {
        insert_row('delivery_items', [
            'delivery_id' => $deliveryId, 'batch_id' => $it['batch_id'], 'product_id' => $it['product_id'],
            'qty_kg' => $it['picked_kg'], 'qty_accepted_kg' => 0,
        ]);
    }
    audit('picking', 'picking_list', $listId,
        'Picked ' . fmt_num($picked) . ' kg for ' . $order['order_no'] . ' and created delivery #' . $deliveryId);
    return ['delivery_id' => $deliveryId, 'picked' => $picked, 'remaining' => round($remaining, 3)];
}

/** Stock currently available for a product, excluding expired and isolated lots. */
function available_kg(int $productId): float
{
    return (float) val("SELECT COALESCE(SUM(b.qty_kg - b.reserved_kg),0) FROM batches b
        LEFT JOIN bins bin ON bin.id = b.bin_id
        WHERE b.product_id = ? AND b.status = 'available'
          AND (b.expiry_date IS NULL OR b.expiry_date >= CURDATE())
          AND (bin.id IS NULL OR bin.is_isolated = 0)", [$productId], 0);
}

/**
 * Stock breakdown for one product used by the product list, reports and
 * dashboard so every page shows the same numbers.
 */
function product_stock(int $productId): array
{
    $r = one("SELECT
            COALESCE(SUM(CASE WHEN status = 'available' THEN qty_kg END),0)              AS on_hand,
            COALESCE(SUM(CASE WHEN status = 'available' THEN reserved_kg END),0)         AS reserved,
            COALESCE(SUM(CASE WHEN status = 'available' AND expiry_date < CURDATE()
                              THEN qty_kg END),0)                                       AS expired,
            COALESCE(SUM(CASE WHEN status = 'isolated' THEN qty_kg END),0)               AS isolated,
            COALESCE(SUM(CASE WHEN status = 'available'
                               AND (expiry_date IS NULL OR expiry_date >= CURDATE())
                              THEN qty_kg - reserved_kg ELSE 0 END),0)                   AS free,
            COALESCE(SUM(CASE WHEN status IN ('available','isolated') THEN qty_kg * unit_cost END),0) AS value,
            COUNT(CASE WHEN status = 'available' THEN 1 END)                              AS batches
        FROM batches WHERE product_id = ?", [$productId]);
    foreach ($r as $k => $v) {
        $r[$k] = (float) $v;
    }
    return $r;
}

/** Notifications for one account. */
function notify_user(int $userId, string $title, string $body, ?string $link = null, string $level = 'info'): void
{
    insert_row('notifications', [
        'user_id' => $userId, 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 255),
        'link' => $link, 'level' => $level,
    ]);
}

/** Fan a notification out to every active account of a role. */
function notify_role(string $role, string $title, string $body, ?string $link = null, string $level = 'warning'): int
{
    $users = all('SELECT id FROM users WHERE role = ? AND is_active = 1', [$role]);
    foreach ($users as $u) {
        notify_user((int) $u['id'], $title, $body, $link, $level);
    }
    return count($users);
}

/** Optional e-mail hook: logs to logs/mail.log and uses mail() when configured. */
function send_alert_email(string $subject, string $body): void
{
    $to = defined('ALERT_EMAIL') ? ALERT_EMAIL : '';
    $line = '[' . date('Y-m-d H:i:s') . '] to=' . ($to !== '' ? $to : '(not configured)')
        . ' | ' . $subject . ' | ' . $body . PHP_EOL;
    $dir = __DIR__ . '/../logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    @file_put_contents($dir . '/mail.log', $line, FILE_APPEND);
    if ($to !== '' && function_exists('mail')) {
        @mail($to, $subject, $body);
    }
}

/** Bins captured by one alert. */
function alert_bin_ids(int $alertId): array
{
    return array_map('intval', array_column(
        all('SELECT bin_id FROM humidity_alert_bins WHERE alert_id = ?', [$alertId]), 'bin_id'));
}

/**
 * A reading back under the threshold clears the matching open alert(s).
 * The bins are released, the alert is closed as "auto_released" and the
 * supervisors are notified so they can still inspect / scrap damaged goods.
 */
function auto_resolve_recovered_alerts(int $zoneId, ?int $binId, float $humidity, int $readingId, ?int $userId): array
{
    if ($binId) {
        $alerts = all("SELECT * FROM humidity_alerts WHERE status = 'open' AND zone_id = ?
            AND (bin_id = ? OR scope = 'zone')", [$zoneId, $binId]);
    } else {
        $alerts = all("SELECT * FROM humidity_alerts WHERE status = 'open' AND zone_id = ?", [$zoneId]);
    }
    $released = 0;
    $closed = [];
    foreach ($alerts as $alert) {
        $bins = alert_bin_ids((int) $alert['id']);
        $blocked = [];
        if ($bins) {
            $in = implode(',', array_fill(0, count($bins), '?'));
            $blocked = array_map('intval', array_column(all("SELECT DISTINCT hab.bin_id
                FROM humidity_alert_bins hab JOIN humidity_alerts a ON a.id = hab.alert_id
                WHERE a.status = 'open' AND a.id <> ? AND hab.bin_id IN ($in)",
                array_merge([$alert['id']], $bins)), 'bin_id'));
        }
        $actionBins = array_values(array_diff($bins, $blocked));
        release_bins($actionBins);
        $released += count($actionBins);
        update_row('humidity_alerts', (int) $alert['id'], [
            'status' => 'resolved', 'resolved_at' => date('Y-m-d H:i:s'),
            'resolution' => 'auto_released',
            'recovered_at' => date('Y-m-d H:i:s'), 'recovered_humidity' => $humidity,
            'remarks' => 'Humidity back to ' . fmt_num($humidity, 2) . '% (reading #' . $readingId . '), isolation released automatically',
        ]);
        audit('auto_release', 'humidity_alert', (int) $alert['id'],
            'Humidity recovered to ' . fmt_num($humidity, 2) . '% — ' . count($actionBins) . ' bin(s) released');
        $title = 'Humidity back to normal: ' . fmt_num($humidity, 2) . '%';
        $body = 'Alert #' . $alert['id'] . ' closed automatically, ' . count($actionBins)
            . ' bin(s) released. Inspect the goods and report any damage as a loss.';
        notify_role('supervisor', $title, $body, 'index.php?p=humidity', 'info');
        notify_role('admin', $title, $body, 'index.php?p=humidity', 'info');
        $closed[] = ['id' => (int) $alert['id'], 'bins' => count($actionBins)];
    }
    return ['closed' => $closed, 'released' => $released];
}

/**
 * Store a humidity reading and apply the alert rules.
 * A bin reading isolates that bin only; a zone reading isolates every bin in the
 * zone that currently holds stock. Returns the alert state.
 */
function record_humidity(int $zoneId, float $humidity, ?int $binId, ?string $recordedAt, string $source, ?int $userId): array
{
    $zone = one('SELECT * FROM zones WHERE id = ?', [$zoneId]);
    if (!$zone) {
        return ['error' => 'Zone not found.'];
    }
    $recordedAt = $recordedAt ?: date('Y-m-d H:i:s');
    $readingId = insert_row('humidity_readings', [
        'zone_id' => $zoneId, 'bin_id' => $binId, 'humidity' => $humidity,
        'recorded_at' => $recordedAt, 'source' => in_array($source, ['sensor', 'simulated'], true) ? $source : 'simulated',
        'created_by' => $userId,
    ]);
    $threshold = (float) $zone['humidity_threshold'];
    if ($humidity <= $threshold) {
        $recovery = ['closed' => [], 'released' => 0];
        if (defined('AUTO_RELEASE_ON_RECOVERY') && AUTO_RELEASE_ON_RECOVERY) {
            $recovery = auto_resolve_recovered_alerts($zoneId, $binId, $humidity, $readingId, $userId);
        }
        audit('reading', 'humidity_reading', $readingId,
            'Humidity ' . fmt_num($humidity, 2) . '% recorded in ' . $zone['code'] . ' (within threshold)'
            . ($recovery['closed'] ? ', ' . count($recovery['closed']) . ' alert(s) auto-released' : ''));
        return ['reading_id' => $readingId, 'alert' => false, 'zone' => $zone] + $recovery;
    }

    // Reuse an open alert for the same target instead of stacking duplicates.
    if ($binId) {
        $open = one("SELECT * FROM humidity_alerts WHERE status = 'open' AND scope = 'bin' AND bin_id = ?", [$binId]);
    } else {
        $open = one("SELECT * FROM humidity_alerts WHERE status = 'open' AND scope = 'zone' AND zone_id = ?", [$zoneId]);
    }
    if ($open) {
        update_row('humidity_alerts', (int) $open['id'], [
            'humidity' => max((float) $open['humidity'], $humidity),
            'remarks'  => mb_substr('Further high reading ' . fmt_num($humidity, 2) . '% at ' . date('d M H:i', strtotime($recordedAt)), 0, 255),
        ]);
        audit('reading', 'humidity_reading', $readingId,
            'High reading ' . fmt_num($humidity, 2) . '% in ' . $zone['code'] . ' attached to open alert #' . $open['id']);
        return ['reading_id' => $readingId, 'alert' => true, 'alert_id' => (int) $open['id'], 'existing' => true, 'zone' => $zone];
    }

    if ($binId) {
        $binIds = [$binId];
    } else {
        $binIds = array_map('intval', array_column(all("SELECT DISTINCT b.bin_id FROM batches b
            JOIN bins bin ON bin.id = b.bin_id
            WHERE bin.zone_id = ? AND b.qty_kg > 0 AND b.status IN ('available','isolated','quarantine')
              AND b.bin_id IS NOT NULL", [$zoneId]), 'bin_id'));
        if (!$binIds) {
            $binIds = array_column(zone_bins($zoneId), 'id');
        }
    }
    $affected = isolate_bins($binIds, 'Humidity above threshold (' . fmt_num($humidity, 2) . '% > ' . fmt_num($threshold, 2) . '%)');
    $alertId = insert_row('humidity_alerts', [
        'zone_id' => $zoneId, 'bin_id' => $binId, 'reading_id' => $readingId,
        'threshold' => $threshold, 'humidity' => $humidity,
        'scope' => $binId ? 'bin' : 'zone', 'status' => 'open',
        'remarks' => 'Automatic alert: ' . count($binIds) . ' bin(s) isolated pending inspection',
    ]);
    foreach ($binIds as $b) {
        insert_row('humidity_alert_bins', ['alert_id' => $alertId, 'bin_id' => $b]);
    }
    $label = $binId ? ('bin ' . (one('SELECT code FROM bins WHERE id = ?', [$binId])['code'] ?? $binId)) : ('zone ' . $zone['code']);
    $title = 'Humidity alert: ' . $zone['code'] . ' ' . fmt_num($humidity, 2) . '%';
    $body  = $label . ' above ' . fmt_num($threshold, 2) . '% · ' . $affected . ' batch(es) isolated';
    notify_role('supervisor', $title, $body, 'index.php?p=humidity&id=' . $alertId, 'danger');
    notify_role('admin', $title, $body, 'index.php?p=humidity&id=' . $alertId, 'danger');
    send_alert_email($title, $body . ' — open the Humidity console to inspect and close the alert.');
    audit('alert', 'humidity_alert', $alertId,
        $title . ' — ' . $affected . ' batch(es) isolated in ' . count($binIds) . ' bin(s)');
    return ['reading_id' => $readingId, 'alert' => true, 'alert_id' => $alertId, 'bins' => $binIds,
            'affected' => $affected, 'zone' => $zone];
}

/**
 * Close an alert. Only the bins captured by this alert are released, and bins
 * still covered by another open alert stay isolated.
 */
function resolve_humidity_alert(int $alertId, string $resolution, string $remarks, int $userId): array
{
    $alert = one('SELECT * FROM humidity_alerts WHERE id = ?', [$alertId]);
    if (!$alert || $alert['status'] !== 'open') {
        return ['error' => 'Alert not found or already closed.'];
    }
    if (!in_array($resolution, ['released', 'scrapped'], true)) {
        return ['error' => 'Choose how the stock was handled.'];
    }
    $bins = alert_bin_ids($alertId);
    $blocked = [];
    if ($bins) {
        $in = implode(',', array_fill(0, count($bins), '?'));
        $blocked = array_map('intval', array_column(all("SELECT DISTINCT hab.bin_id
            FROM humidity_alert_bins hab JOIN humidity_alerts a ON a.id = hab.alert_id
            WHERE a.status = 'open' AND a.id <> ? AND hab.bin_id IN ($in)",
            array_merge([$alertId], $bins)), 'bin_id'));
    }
    $actionBins = array_values(array_diff($bins, $blocked));

    $scrapped = [];
    if ($resolution === 'scrapped') {
        $scrapped = scrap_isolated_stock($actionBins, $userId,
            'Scrapped after humidity alert #' . $alertId . ($remarks !== '' ? ': ' . $remarks : ''));
    }
    release_bins($actionBins);
    update_row('humidity_alerts', $alertId, [
        'status' => 'resolved', 'resolved_at' => date('Y-m-d H:i:s'),
        'resolution' => $resolution, 'remarks' => mb_substr($remarks, 0, 255), 'handled_by' => $userId,
    ]);
    $note = ($resolution === 'scrapped' ? count($scrapped) . ' batch(es) scrapped' : 'bins released')
        . ($blocked ? ', ' . count($blocked) . ' bin(s) still isolated by another alert' : '');
    audit('resolve_alert', 'humidity_alert', $alertId,
        'Alert closed as ' . $resolution . ' (' . count($actionBins) . ' bin(s)) — ' . $note);
    return ['released' => count($actionBins), 'scrapped' => $scrapped, 'blocked' => count($blocked), 'note' => $note];
}
