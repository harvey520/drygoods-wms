<?php
require_perm('picking.view');

$status = $_GET['status'] ?? '';
$where  = '1=1';
$params = [];
if (in_array($status, ['open', 'picked', 'cancelled'], true)) {
    $where .= ' AND pl.status = ?';
    $params[] = $status;
}

$total = (int) val('SELECT COUNT(*) FROM picking_lists pl WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 15);
$rows = all('SELECT pl.*, o.order_no, o.customer_name, o.status AS order_status, u.full_name,
        (SELECT COUNT(*) FROM picking_items pi WHERE pi.list_id = pl.id) AS line_count,
        (SELECT COALESCE(SUM(pi.qty_kg),0) FROM picking_items pi WHERE pi.list_id = pl.id) AS qty
    FROM picking_lists pl
    JOIN orders o ON o.id = pl.order_id
    LEFT JOIN users u ON u.id = pl.created_by
    WHERE ' . $where . ' ORDER BY pl.id DESC LIMIT ' . (int) $offset . ', 15', $params);
?>
<div class="page-head">
  <div>
    <h1>Picking lists</h1>
    <p>Each confirmation of stock builds a picking list ordered by expiry date. Pick the lines in the given
       sequence, then confirm to deduct stock and generate the delivery document.</p>
  </div>
</div>

<div class="d-flex gap-2 mb-3 no-print">
  <a class="btn btn-sm <?= $status === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('picking')) ?>">All</a>
  <a class="btn btn-sm <?= $status === 'open' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('picking', ['status' => 'open'])) ?>">Open</a>
  <a class="btn btn-sm <?= $status === 'picked' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('picking', ['status' => 'picked'])) ?>">Picked</a>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>List no</th><th>Order</th><th>Customer</th><th>Lines</th><th class="text-end">Qty</th>
        <th>Status</th><th>Created</th><th class="no-print"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['list_no']) ?></td>
          <td class="mono"><?= e($r['order_no']) ?><div class="tiny muted"><?= e($r['order_status']) ?></div></td>
          <td class="tiny"><?= e($r['customer_name']) ?></td>
          <td><?= (int) $r['line_count'] ?></td>
          <td class="text-end tiny"><?= fmt_num($r['qty']) ?> kg</td>
          <td><?= status_badge($r['status'] === 'open' ? 'pending' : $r['status']) ?></td>
          <td class="tiny"><?= fmt_dt($r['created_at']) ?><div class="muted"><?= e($r['full_name'] ?? '') ?></div></td>
          <td class="text-end no-print"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('picking_view', ['id' => $r['id']])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty"><i class="bi bi-list-check"></i>No picking list yet. Allocate a confirmed order first.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?><div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['status' => $status]) ?></div><?php endif; ?>
</div>
