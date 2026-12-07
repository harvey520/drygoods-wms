<?php
require_perm('order.view');
require_once __DIR__ . '/../stock.php';

$status = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');
$allowed = ['draft', 'confirmed', 'allocated', 'picked', 'shipped', 'completed', 'cancelled'];

$where  = '1=1';
$params = [];
if (in_array($status, $allowed, true)) {
    $where .= ' AND o.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where .= ' AND (o.order_no LIKE ? OR o.customer_name LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}

$total = (int) val('SELECT COUNT(*) FROM orders o WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 15);

$rows = all('SELECT o.*, u.full_name,
        (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS line_count,
        (SELECT COALESCE(SUM(oi.qty_kg),0) FROM order_items oi WHERE oi.order_id = o.id) AS qty,
        (SELECT COALESCE(SUM(oi.qty_kg * oi.unit_price),0) FROM order_items oi WHERE oi.order_id = o.id) AS value,
        (SELECT d.id FROM deliveries d WHERE d.order_id = o.id ORDER BY d.id DESC LIMIT 1) AS delivery_id
    FROM orders o LEFT JOIN users u ON u.id = o.created_by
    WHERE ' . $where . ' ORDER BY o.order_date DESC, o.id DESC
    LIMIT ' . (int) $offset . ', 15', $params);
?>
<div class="page-head">
  <div>
    <h1>Customer orders</h1>
    <p>Record retail and wholesale orders, confirm them and allocate available stock with FEFO suggestions.</p>
  </div>
  <?php if (can('order.manage')): ?>
    <a class="ms-auto btn btn-accent" href="<?= e(url('order_form')) ?>"><i class="bi bi-plus-lg"></i> New order</a>
  <?php endif; ?>
</div>

<div class="d-flex gap-2 mb-3 flex-wrap no-print">
  <a class="btn btn-sm <?= $status === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('orders')) ?>">All</a>
  <?php foreach (['draft', 'confirmed', 'allocated', 'picked', 'shipped', 'completed'] as $s): ?>
    <a class="btn btn-sm <?= $status === $s ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('orders', ['status' => $s])) ?>">
      <?= ucfirst($s) ?></a>
  <?php endforeach; ?>
</div>

<form class="row g-2 mb-3 no-print" method="get">
  <input type="hidden" name="p" value="orders">
  <div class="col-sm-5 col-lg-4"><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Order no or customer"></div>
  <div class="col-auto"><button class="btn btn-outline-dark">Search</button></div>
  <div class="col-auto ms-auto tiny muted align-self-center"><?= $total ?> order(s)</div>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Order</th><th>Customer</th><th>Lines</th><th class="text-end">Qty</th>
            <th class="text-end">Value</th><th>Status</th><th class="text-end no-print"></th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['order_no']) ?>
            <div class="tiny muted"><?= fmt_date($r['order_date']) ?><?= $r['is_preorder'] ? ' · pre-order' : '' ?></div></td>
          <td><?= e($r['customer_name']) ?><div class="tiny muted"><?= e(ucfirst($r['customer_type'])) ?></div></td>
          <td class="tiny"><?= (int) $r['line_count'] ?></td>
          <td class="text-end tiny"><?= fmt_num($r['qty']) ?> kg</td>
          <td class="text-end tiny"><?= money($r['value']) ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="text-end no-print">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('order_view', ['id' => $r['id']])) ?>">Open</a>
            <?php if ($r['delivery_id']): ?>
              <a class="btn btn-sm btn-outline-dark" href="<?= e(url('delivery_view', ['id' => $r['delivery_id']])) ?>">Delivery</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="7" class="empty"><i class="bi bi-receipt"></i>No order matches this filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?><div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['q' => $search, 'status' => $status]) ?></div><?php endif; ?>
</div>
