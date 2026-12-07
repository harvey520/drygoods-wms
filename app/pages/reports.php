<?php
require_perm('report.view');

$export = $_GET['export'] ?? '';
if ($export !== '') {
    $stamp = date('Ymd-His');
    if ($export === 'stock') {
        $rows = all('SELECT p.sku, p.name, p.category, p.reorder_level_kg,
                COALESCE(SUM(b.qty_kg),0) AS kg, COUNT(b.id) AS batches,
                MIN(b.expiry_date) AS next_expiry
            FROM products p LEFT JOIN batches b ON b.product_id = p.id AND b.status = \'available\'
            GROUP BY p.id ORDER BY p.name');
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['sku'], $r['name'], $r['category'], fmt_num($r['kg']), fmt_num(kg_to_jin((float) $r['kg']), 2),
                $r['reorder_level_kg'], $r['batches'], $r['next_expiry'], (float) $r['kg'] < (float) $r['reorder_level_kg'] ? 'LOW' : 'OK',
                number_format((float) $r['kg'] * (float) $r['unit_cost'], 2, '.', '')];
        }
        csv_download('stock-on-hand-' . $stamp . '.csv',
            ['SKU', 'Product', 'Category', 'On hand (kg)', 'On hand (jin)', 'Reorder level (kg)', 'Batches', 'Next expiry', 'Status'], $out);
    }
    if ($export === 'expiring' || $export === 'movements' || $export === 'deliveries' || $export === 'losses') {
        $rows = [];
        if ($export === 'expiring') {
            $rows = all('SELECT b.batch_no, p.name, p.sku, bin.code, b.qty_kg, b.expiry_date,
                    DATEDIFF(b.expiry_date, CURDATE()) AS days_left
                FROM batches b JOIN products p ON p.id = b.product_id LEFT JOIN bins bin ON bin.id = b.bin_id
                WHERE b.status = \'available\' AND b.qty_kg > 0 AND b.expiry_date IS NOT NULL
                ORDER BY b.expiry_date');
            $out = [];
            foreach ($rows as $r) {
                $out[] = [$r['batch_no'], $r['sku'], $r['name'], $r['code'], fmt_num($r['qty_kg']), $r['expiry_date'], $r['days_left']];
            }
            audit('export', 'batches', null, 'Exported expiry report');
            csv_download('expiry-report-' . $stamp . '.csv',
                ['Batch', 'SKU', 'Product', 'Bin', 'Qty (kg)', 'Expiry date', 'Days left'], $out);
        }
        if ($export === 'movements') {
            $rows = all('SELECT m.created_at, m.movement_type, b.batch_no, p.name, m.qty_kg, m.note, u.full_name
                FROM inventory_movements m JOIN batches b ON b.id = m.batch_id
                JOIN products p ON p.id = b.product_id LEFT JOIN users u ON u.id = m.user_id
                ORDER BY m.id DESC LIMIT 5000');
            $out = [];
            foreach ($rows as $r) {
                $out[] = [$r['created_at'], $r['movement_type'], $r['batch_no'], $r['name'], fmt_num($r['qty_kg']), $r['note'], $r['full_name']];
            }
            audit('export', 'inventory_movements', null, 'Exported movement report');
            csv_download('stock-movements-' . $stamp . '.csv',
                ['Timestamp', 'Type', 'Batch', 'Product', 'Qty (kg)', 'Note', 'User'], $out);
        }
        if ($export === 'deliveries') {
            $rows = all('SELECT d.delivery_no, d.destination, d.driver_name, d.dispatched_at, d.signed_at, d.status,
                    o.order_no, o.customer_name, SUM(di.qty_kg) AS qty, SUM(di.qty_accepted_kg) AS accepted,
                    SUM(di.rejection_qty_kg) AS rejected
                FROM deliveries d JOIN orders o ON o.id = d.order_id
                LEFT JOIN delivery_items di ON di.delivery_id = d.id
                GROUP BY d.id, o.order_no, o.customer_name ORDER BY d.id DESC');
            $out = [];
            foreach ($rows as $r) {
                $out[] = [$r['delivery_no'], $r['order_no'], $r['customer_name'], $r['destination'], $r['driver_name'],
                    $r['dispatched_at'], $r['signed_at'], $r['status'], fmt_num($r['qty']), fmt_num($r['accepted']), fmt_num($r['rejected'])];
            }
            audit('export', 'deliveries', null, 'Exported delivery records');
            csv_download('deliveries-' . $stamp . '.csv',
                ['Delivery', 'Order', 'Customer', 'Destination', 'Driver', 'Dispatched', 'Signed', 'Status',
                 'Loaded (kg)', 'Accepted (kg)', 'Rejected (kg)'], $out);
        }
        if ($export === 'losses') {
            $rows = all('SELECT l.created_at, l.reason, b.batch_no, p.name, l.qty_kg, l.note, u.full_name
                FROM losses l JOIN batches b ON b.id = l.batch_id JOIN products p ON p.id = b.product_id
                LEFT JOIN users u ON u.id = l.reported_by ORDER BY l.id DESC');
            $out = [];
            foreach ($rows as $r) {
                $out[] = [$r['created_at'], $r['reason'], $r['batch_no'], $r['name'], fmt_num($r['qty_kg']), $r['note'], $r['full_name']];
            }
            audit('export', 'losses', null, 'Exported loss report');
            csv_download('stock-losses-' . $stamp . '.csv',
                ['Timestamp', 'Reason', 'Batch', 'Product', 'Qty (kg)', 'Note', 'Reported by'], $out);
        }
    }
    redirect(url('reports'));
}

$stock = all("SELECT p.*,
        COALESCE(SUM(CASE WHEN b.status = 'available' THEN b.qty_kg END),0)                                AS on_hand,
        COALESCE(SUM(CASE WHEN b.status = 'available' THEN b.reserved_kg END),0)                           AS reserved,
        COALESCE(SUM(CASE WHEN b.status = 'available' AND b.expiry_date < CURDATE() THEN b.qty_kg END),0)  AS expired,
        COALESCE(SUM(CASE WHEN b.status = 'isolated' THEN b.qty_kg END),0)                                 AS isolated,
        COALESCE(SUM(CASE WHEN b.status = 'available' AND (b.expiry_date IS NULL OR b.expiry_date >= CURDATE())
                          THEN b.qty_kg - b.reserved_kg ELSE 0 END),0)                                     AS free,
        COALESCE(SUM(CASE WHEN b.status IN ('available','isolated') THEN b.qty_kg * b.unit_cost ELSE 0 END),0) AS value,
        COUNT(CASE WHEN b.status = 'available' THEN 1 END)                                                 AS batches,
        MIN(CASE WHEN b.status = 'available' THEN b.expiry_date END)                                       AS next_expiry
    FROM products p LEFT JOIN batches b ON b.product_id = p.id
    WHERE p.is_active = 1 GROUP BY p.id ORDER BY p.name");
$totalFree = 0.0; $totalValue = 0.0; $lowCount = 0; $isolatedValue = 0.0;
foreach ($stock as $s1) {
    $totalFree  += (float) $s1['free'];
    $totalValue += (float) $s1['value'];
    $isolatedValue += (float) $s1['isolated'] * (float) $s1['unit_cost'];
    if ((float) $s1['free'] < (float) $s1['reorder_level_kg']) { $lowCount++; }
}
$byCategory = all('SELECT p.category, COUNT(DISTINCT b.id) batches, COALESCE(SUM(b.qty_kg),0) kg
    FROM products p LEFT JOIN batches b ON b.product_id = p.id AND b.status = \'available\'
    GROUP BY p.category ORDER BY COALESCE(SUM(b.qty_kg),0) DESC');
$byZone = all('SELECT z.code, z.name, z.humidity_threshold, COUNT(b.id) batches, COALESCE(SUM(b.qty_kg),0) kg
    FROM zones z LEFT JOIN bins bin ON bin.zone_id = z.id
    LEFT JOIN batches b ON b.bin_id = bin.id AND b.status IN (\'available\',\'isolated\')
    GROUP BY z.id ORDER BY z.code');
$movementSummary = all('SELECT movement_type, COUNT(*) c, COALESCE(SUM(qty_kg),0) kg
    FROM inventory_movements WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY movement_type');
$lossSummary = all('SELECT l.reason, COUNT(*) c, COALESCE(SUM(l.qty_kg),0) kg,
        COALESCE(SUM(l.qty_kg * b.unit_cost),0) value
    FROM losses l JOIN batches b ON b.id = l.batch_id GROUP BY l.reason ORDER BY COALESCE(SUM(l.qty_kg),0) DESC');
$expiringCount = (int) val('SELECT COUNT(*) FROM batches WHERE status = \'available\' AND qty_kg > 0
    AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . EXPIRY_ALERT_DAYS . ' DAY)', [], 0);
$expiredCount = (int) val("SELECT COUNT(*) FROM batches WHERE status='available' AND qty_kg>0 AND expiry_date < CURDATE()", [], 0);
$isolatedKg = (float) val("SELECT COALESCE(SUM(qty_kg),0) FROM batches WHERE status='isolated'", [], 0);
$lossKg = 0.0;
foreach ($lossSummary as $l) { $lossKg += (float) $l['kg']; }
?>
<div class="page-head">
  <div>
    <h1>Inventory reports</h1>
    <p>Stock position by product, zone and category, plus expiry and loss summaries for supervisors, finance and purchasing.</p>
  </div>
  <div class="ms-auto d-flex gap-2 flex-wrap no-print">
    <a class="btn btn-outline-dark" href="<?= e(url('reports', ['export' => 'stock'])) ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Stock CSV</a>
    <a class="btn btn-outline-dark" href="<?= e(url('reports', ['export' => 'movements'])) ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Movements CSV</a>
    <a class="btn btn-outline-dark" href="<?= e(url('reports', ['export' => 'expiring'])) ?>"><i class="bi bi-file-earmark-spreadsheet"></i> Expiry CSV</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <?= stat_card('Pickable stock', fmt_num($totalFree) . ' kg',
        fmt_num(kg_to_jin($totalFree), 1) . ' jin · ' . money($totalValue) . ' at cost') ?>
  <?= stat_card('Expiring / expired', $expiringCount . ' / ' . $expiredCount,
        'alert window ' . EXPIRY_ALERT_DAYS . ' days', $expiredCount ? 'danger' : 'warning') ?>
  <?= stat_card('Low stock lines', (string) $lowCount, 'below reorder level', $lowCount ? 'warning' : 'success') ?>
  <?= stat_card('Stock held by alerts', fmt_num($isolatedKg) . ' kg', 'isolated pending inspection', $isolatedKg ? 'danger' : 'success') ?>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-tag"></i> Stock by product</div>
      <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
          <thead><tr><th>Product</th><th class="text-end">On hand</th><th class="text-end">Free</th>
            <th class="text-end">Expired / isolated</th><th class="text-end">Value</th>
            <th class="text-end">Reorder at</th><th>Next expiry</th><th>State</th></tr></thead>
          <tbody>
          <?php foreach ($stock as $s1): $low = (float) $s1['free'] < (float) $s1['reorder_level_kg']; ?>
            <tr>
              <td><div class="fw-semibold"><?= e($s1['name']) ?></div><div class="tiny muted"><?= e($s1['sku']) ?> · <?= e($s1['category']) ?></div></td>
              <td class="text-end"><?= fmt_num($s1['on_hand']) ?> kg
                <div class="tiny muted"><?= fmt_num(kg_to_jin((float) $s1['on_hand']), 1) ?> jin</div></td>
              <td class="text-end"><?= fmt_num($s1['free']) ?> kg
                <div class="tiny muted">reserved <?= fmt_num($s1['reserved']) ?></div></td>
              <td class="text-end tiny"><?= fmt_num($s1['expired']) ?> / <?= fmt_num($s1['isolated']) ?> kg</td>
              <td class="text-end tiny"><?= money($s1['value']) ?></td>
              <td class="text-end tiny"><?= fmt_num($s1['reorder_level_kg']) ?> kg</td>
              <td class="tiny"><?= fmt_date($s1['next_expiry']) ?></td>
              <td><?= $low ? '<span class="badge text-bg-warning">Low</span>' : '<span class="badge text-bg-success">OK</span>' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-arrow-left-right"></i> Stock movements, last 30 days</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Movement type</th><th class="text-end">Entries</th><th class="text-end">Net kg</th></tr></thead>
          <tbody>
          <?php foreach ($movementSummary as $m): ?>
            <tr><td class="text-capitalize"><?= e(str_replace('_', ' ', $m['movement_type'])) ?></td>
              <td class="text-end"><?= (int) $m['c'] ?></td>
              <td class="text-end <?= $m['kg'] < 0 ? 'text-danger' : 'text-success' ?>"><?= fmt_num($m['kg']) ?> kg</td></tr>
          <?php endforeach; ?>
          <?php if (!$movementSummary): ?><tr><td colspan="3" class="empty">No movement in the last 30 days.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-xl-5">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-grid-3x3-gap"></i> Stock by zone</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Zone</th><th class="text-end">Batches</th><th class="text-end">Stock</th><th class="text-end">Threshold</th></tr></thead>
          <tbody>
          <?php foreach ($byZone as $z): ?>
            <tr><td><?= e($z['code']) ?><div class="tiny muted"><?= e($z['name']) ?></div></td>
              <td class="text-end"><?= (int) $z['batches'] ?></td>
              <td class="text-end"><?= fmt_num($z['kg']) ?> kg</td>
              <td class="text-end tiny"><?= fmt_num($z['humidity_threshold'], 2) ?>%</td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-clipboard-x"></i> Losses by reason</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Reason</th><th class="text-end">Records</th><th class="text-end">kg</th><th class="text-end">Share</th></tr></thead>
          <tbody>
          <?php foreach ($lossSummary as $l): ?>
            <tr><td class="text-capitalize"><?= e($l['reason']) ?></td>
              <td class="text-end"><?= (int) $l['c'] ?></td>
              <td class="text-end"><?= fmt_num($l['kg']) ?>
                <div class="tiny muted"><?= money($l['value']) ?></div></td>
              <td class="text-end tiny"><?= $lossKg > 0 ? fmt_num((float) $l['kg'] / $lossKg * 100, 1) : '0' ?>%</td></tr>
          <?php endforeach; ?>
          <?php if (!$lossSummary): ?><tr><td colspan="4" class="empty">No loss recorded.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-download"></i> Other exports</div>
      <div class="card-body d-flex flex-column gap-2">
        <a class="btn btn-outline-dark btn-sm" href="<?= e(url('reports', ['export' => 'deliveries'])) ?>">Delivery records CSV</a>
        <a class="btn btn-outline-dark btn-sm" href="<?= e(url('reports', ['export' => 'losses'])) ?>">Stock losses CSV</a>
        <?php if (can('audit.view')): ?>
          <a class="btn btn-outline-dark btn-sm" href="<?= e(url('audit', ['export' => 'csv'])) ?>">Audit log CSV</a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
