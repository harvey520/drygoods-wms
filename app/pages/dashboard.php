<?php
require_perm('dashboard.view');
require_once __DIR__ . '/../stock.php';

$c = alert_counts();

$stockKg   = (float) val("SELECT COALESCE(SUM(qty_kg),0) FROM batches WHERE status = 'available'", [], 0);
$batchCnt  = (int) val("SELECT COUNT(*) FROM batches WHERE status IN ('available','isolated') AND qty_kg > 0", [], 0);
$expired   = (int) val("SELECT COUNT(*) FROM batches WHERE status = 'available' AND qty_kg > 0 AND expiry_date < CURDATE()", [], 0);
$isoKg     = (float) val("SELECT COALESCE(SUM(qty_kg),0) FROM batches WHERE status = 'isolated'", [], 0);
$stockValue = (float) val("SELECT COALESCE(SUM(qty_kg * unit_cost),0) FROM batches WHERE status IN ('available','isolated')", [], 0);
$openPickLists = (int) val("SELECT COUNT(*) FROM picking_lists WHERE status = 'open'", [], 0);
$toSign = (int) val("SELECT COUNT(*) FROM deliveries WHERE status IN ('pending','dispatched')", [], 0);
$allocatedOrders = all("SELECT o.*, (SELECT COUNT(*) FROM picking_lists pl WHERE pl.order_id = o.id AND pl.status='open') AS open_lists
    FROM orders o WHERE o.status = 'allocated' ORDER BY o.updated_at ASC LIMIT 5");

$expiring = all('SELECT b.*, p.name AS product_name, p.sku, bin.code AS bin_code
    FROM batches b
    JOIN products p ON p.id = b.product_id
    LEFT JOIN bins bin ON bin.id = b.bin_id
    WHERE b.status = \'available\' AND b.qty_kg > 0 AND b.expiry_date IS NOT NULL
      AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . EXPIRY_ALERT_DAYS . ' DAY)
    ORDER BY b.expiry_date ASC LIMIT 6');

$alerts = all('SELECT a.*, z.code AS zone_code, z.name AS zone_name, bin.code AS bin_code
    FROM humidity_alerts a JOIN zones z ON z.id = a.zone_id
    LEFT JOIN bins bin ON bin.id = a.bin_id
    WHERE a.status = \'open\' ORDER BY a.raised_at DESC LIMIT 4');

// Derived table keeps the query portable across MySQL 8 and MariaDB
// (neither allows the group-level expressions to be reused in HAVING/ORDER BY).
$lowStock = all('SELECT * FROM (
        SELECT p.*, COALESCE(SUM(b.qty_kg),0) AS on_hand
        FROM products p
        LEFT JOIN batches b ON b.product_id = p.id AND b.status = \'available\'
        WHERE p.is_active = 1
        GROUP BY p.id
    ) t
    WHERE on_hand < reorder_level_kg
    ORDER BY (reorder_level_kg - on_hand) DESC
    LIMIT 5');

$awaiting = all("SELECT o.*, (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS line_count
    FROM orders o WHERE o.status = 'confirmed' ORDER BY o.order_date ASC LIMIT 5");

$openDeliveries = all("SELECT d.*, o.order_no FROM deliveries d JOIN orders o ON o.id = d.order_id
    WHERE d.status IN ('pending','dispatched') ORDER BY d.created_at DESC LIMIT 5");

$movements = all('SELECT m.*, b.batch_no, p.name AS product_name, u.full_name
    FROM inventory_movements m
    JOIN batches b ON b.id = m.batch_id
    JOIN products p ON p.id = b.product_id
    LEFT JOIN users u ON u.id = m.user_id
    ORDER BY m.created_at DESC, m.id DESC LIMIT 8');
?>
<div class="page-head page-hero">
  <div>
    <h1>Warehouse overview</h1>
    <p>Snapshot of stock on hand, batches approaching expiry, humidity alerts and outbound work in progress.</p>
  </div>
  <div class="ms-auto d-flex gap-2 no-print">
    <?php if (can('batch.manage')): ?>
      <a class="btn btn-accent" href="<?= e(url('batch_form')) ?>"><i class="bi bi-plus-lg"></i> Record inbound</a>
    <?php endif; ?>
    <?php if (can('humidity.manage')): ?>
      <a class="btn btn-outline-dark" href="<?= e(url('humidity')) ?>"><i class="bi bi-moisture"></i> Humidity console</a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <?= stat_card('Stock on hand', fmt_num($stockKg) . ' kg',
        fmt_num(kg_to_jin($stockKg), 1) . ' jin · ' . money($stockValue) . ' at cost') ?>
  <?= stat_card('Expiring in ' . EXPIRY_ALERT_DAYS . ' days', (string) $c['expiring'],
        $expired . ' already past expiry date', $c['expiring'] ? 'warning' : 'success') ?>
  <?= stat_card('Humidity alerts', (string) $c['humidity'],
        fmt_num($isoKg) . ' kg held in isolated bins', $c['humidity'] ? 'danger' : 'success') ?>
  <?= stat_card('Returns awaiting QC', (string) $c['returns'],
        'Rejected goods must pass QC before restocking', $c['returns'] ? 'warning' : 'success') ?>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-3">
    <div class="d-flex align-items-center flex-wrap gap-2">
      <span class="section-title me-3">Order to outbound</span>
      <?php
      $steps = [
          ['n' => 1, 'label' => 'Inbound', 'count' => $batchCnt, 'href' => url('batches'), 'icon' => 'box-arrow-in-down'],
          ['n' => 2, 'label' => 'Confirmed order', 'count' => $c['orders'], 'href' => url('orders', ['status' => 'confirmed']), 'icon' => 'receipt'],
          ['n' => 3, 'label' => 'FEFO allocation', 'count' => count($allocatedOrders), 'href' => url('orders', ['status' => 'allocated']), 'icon' => 'hourglass-split'],
          ['n' => 4, 'label' => 'Picking', 'count' => $openPickLists, 'href' => url('picking', ['status' => 'open']), 'icon' => 'list-check'],
          ['n' => 5, 'label' => 'Delivery & sign', 'count' => $toSign, 'href' => url('deliveries'), 'icon' => 'truck'],
          ['n' => 6, 'label' => 'Return QC', 'count' => $c['returns'], 'href' => url('returns'), 'icon' => 'arrow-return-left'],
      ];
      ?>
      <div class="flow-stamps ms-auto">
        <?php foreach ($steps as $i => $st): ?>
          <a class="flow-stamp<?= $st['count'] > 0 ? ' is-live' : '' ?>" href="<?= e($st['href']) ?>">
            <span class="stamp-disc"><?= (int) $st['n'] ?></span>
            <span class="stamp-body">
              <span class="stamp-label"><i class="bi bi-<?= e($st['icon']) ?>"></i> <?= e(t($st['label'])) ?></span>
              <span class="stamp-count"><?= (int) $st['count'] ?></span>
            </span>
          </a>
          <?php if ($i < count($steps) - 1): ?><span class="stamp-link"></span><?php endif; ?>
        <?php endforeach; ?>
      </div>
</div>
  </div>
</div>

<div class="row g-3">
  <div class="col-xl-7">
    <?php if (can('batch.view')): ?>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header d-flex align-items-center">
        <span><i class="bi bi-hourglass-split text-warning"></i> Expiring soon (FEFO priority)</span>
        <a class="ms-auto btn btn-sm btn-light" href="<?= e(url('batches', ['filter' => 'expiring'])) ?>">All batches</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead><tr><th>Batch</th><th>Product</th><th>Bin</th><th class="text-end">On hand</th><th>Expiry</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($expiring as $b): ?>
            <tr>
              <td class="mono"><?= e($b['batch_no']) ?></td>
              <td><?= e($b['product_name']) ?><div class="tiny muted"><?= e($b['sku']) ?></div></td>
              <td class="mono"><?= e($b['bin_code'] ?? '—') ?></td>
              <td class="text-end"><?= fmt_num($b['qty_kg']) ?> kg</td>
              <td><?= fmt_date($b['expiry_date']) ?> <?= expiry_badge($b['expiry_date']) ?></td>
              <td class="text-end no-print">
                <?php if (can('batch.manage')): ?>
                  <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('batch_form', ['id' => $b['id']])) ?>">Open</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$expiring): ?>
            <tr><td colspan="6" class="empty"><i class="bi bi-check2-circle"></i>No batch expires within <?= EXPIRY_ALERT_DAYS ?> days.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <?php if (can('order.view') && $allocatedOrders): ?>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-list-check text-primary"></i> Allocated — waiting to be picked</div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Order</th><th>Customer</th><th>Picking list</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($allocatedOrders as $o): ?>
            <tr>
              <td class="mono"><?= e($o['order_no']) ?></td>
              <td class="tiny"><?= e($o['customer_name']) ?></td>
              <td class="tiny"><?= (int) $o['open_lists'] ?> open</td>
              <td class="text-end"><a class="btn btn-sm btn-dark" href="<?= e(url('order_view', ['id' => $o['id']])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <?php if (can('order.view')): ?>
    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-receipt"></i> Confirmed orders waiting for FEFO allocation</div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead><tr><th>Order</th><th>Customer</th><th>Lines</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($awaiting as $o): ?>
            <tr>
              <td class="mono"><?= e($o['order_no']) ?><div class="tiny muted"><?= fmt_date($o['order_date']) ?></div></td>
              <td><?= e($o['customer_name']) ?><div class="tiny muted"><?= e(ucfirst($o['customer_type'])) ?></div></td>
              <td><?= (int) $o['line_count'] ?></td>
              <td><?= status_badge($o['status']) ?></td>
              <td class="text-end"><a class="btn btn-sm btn-dark" href="<?= e(url('order_view', ['id' => $o['id']])) ?>">Allocate</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$awaiting): ?>
            <tr><td colspan="5" class="empty"><i class="bi bi-inboxes"></i>No confirmed order is waiting for stock allocation.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="col-xl-5">
    <?php if (can('humidity.view')): ?>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header d-flex"><span><i class="bi bi-moisture text-danger"></i> Open humidity alerts</span>
        <a class="ms-auto btn btn-sm btn-light" href="<?= e(url('humidity')) ?>">Console</a></div>
      <div class="card-body p-0">
        <?php if (!$alerts): ?>
          <div class="empty"><i class="bi bi-check2-circle"></i>All zones within their humidity threshold.</div>
        <?php endif; ?>
        <?php foreach ($alerts as $a): ?>
          <div class="p-3 border-bottom">
            <div class="d-flex">
              <div class="fw-semibold"><?= e($a['zone_code']) ?> · <?= e($a['zone_name']) ?></div>
              <span class="ms-auto badge text-bg-danger"><?= fmt_num($a['humidity'], 2) ?>%</span>
            </div>
            <div class="tiny muted mt-1">
              Threshold <?= fmt_num($a['threshold'], 2) ?>% · bin <?= e($a['bin_code'] ?? '—') ?> isolated ·
              <?= fmt_dt($a['raised_at']) ?>
            </div>
            <?php if (can('humidity.manage')): ?>
              <a class="btn btn-sm btn-outline-danger mt-2" href="<?= e(url('humidity', ['id' => $a['id']])) ?>">Handle alert</a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if (can('supplier.view')): ?>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-exclamation-triangle text-warning"></i> Low stock (procurement)</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Product</th><th class="text-end">On hand</th><th class="text-end">Reorder at</th></tr></thead>
          <tbody>
          <?php foreach ($lowStock as $p): ?>
            <tr>
              <td><?= e($p['name']) ?><div class="tiny muted"><?= e($p['sku']) ?></div></td>
              <td class="text-end text-danger"><?= fmt_num($p['on_hand']) ?> kg</td>
              <td class="text-end muted"><?= fmt_num($p['reorder_level_kg']) ?> kg</td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$lowStock): ?>
            <tr><td colspan="3" class="empty">Stock levels are above every reorder point.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-arrow-left-right"></i> Recent stock movements</div>
      <div class="card-body">
        <ul class="timeline">
          <?php foreach ($movements as $m): ?>
            <li>
              <div class="d-flex">
                <span class="fw-semibold text-capitalize"><?= e(str_replace('_', ' ', $m['movement_type'])) ?></span>
                <span class="ms-auto mono <?= $m['qty_kg'] < 0 ? 'text-danger' : 'text-success' ?>">
                  <?= ($m['qty_kg'] > 0 ? '+' : '') . fmt_num($m['qty_kg']) ?> kg
                </span>
              </div>
              <div class="tiny muted">
                <span class="mono"><?= e($m['batch_no']) ?></span> · <span><?= e($m['product_name']) ?></span><br>
                <?= fmt_dt($m['created_at']) ?> · <?= e($m['full_name'] ?? 'system') ?>
              </div>
            </li>
          <?php endforeach; ?>
          <?php if (!$movements): ?>
            <li class="empty">No stock movement recorded yet.</li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</div>
