<?php
require_perm('delivery.view');

$status = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');
$allowed = ['pending', 'dispatched', 'fully_delivered', 'partially_signed', 'rejected'];
$where  = '1=1';
$params = [];
if (in_array($status, $allowed, true)) {
    $where .= ' AND d.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where .= ' AND (d.delivery_no LIKE ? OR d.destination LIKE ? OR o.order_no LIKE ?)';
    $params = array_merge($params, array_fill(0, 3, '%' . $search . '%'));
}
$total = (int) val('SELECT COUNT(*) FROM deliveries d JOIN orders o ON o.id = d.order_id WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 15);
$rows = all('SELECT d.*, o.order_no, o.customer_name,
        (SELECT COUNT(*) FROM delivery_items di WHERE di.delivery_id = d.id) AS line_count,
        (SELECT COALESCE(SUM(di.qty_kg),0) FROM delivery_items di WHERE di.delivery_id = d.id) AS qty,
        (SELECT COUNT(*) FROM returns r WHERE r.delivery_id = d.id AND r.status = \'pending_qc\') AS pending_returns
    FROM deliveries d JOIN orders o ON o.id = d.order_id
    WHERE ' . $where . ' ORDER BY d.id DESC LIMIT ' . (int) $offset . ', 15', $params);
$counts = [];
foreach (all('SELECT status, COUNT(*) c FROM deliveries GROUP BY status') as $c) {
    $counts[$c['status']] = (int) $c['c'];
}
?>
<div class="page-head">
  <div>
    <h1>Delivery records</h1>
    <p>Delivery documents generated from picking lists. Dispatchers update the signature result; rejected
       cartons automatically enter the return QC queue.</p>
  </div>
  <?php if (can('report.view')): ?>
    <a class="ms-auto btn btn-outline-dark" href="<?= e(url('reports', ['export' => 'deliveries'])) ?>"><i class="bi bi-download"></i> Export CSV</a>
  <?php endif; ?>
</div>

<div class="d-flex gap-2 mb-3 flex-wrap no-print">
  <a class="btn btn-sm <?= $status === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('deliveries')) ?>">All</a>
  <?php foreach ($allowed as $s): ?>
    <a class="btn btn-sm <?= $status === $s ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('deliveries', ['status' => $s])) ?>">
      <?= ucwords(str_replace('_', ' ', $s)) ?> <?= isset($counts[$s]) ? '(' . $counts[$s] . ')' : '' ?></a>
  <?php endforeach; ?>
</div>

<form class="row g-2 mb-3 no-print" method="get">
  <input type="hidden" name="p" value="deliveries">
  <div class="col-sm-5 col-lg-4"><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Delivery no, destination or order no"></div>
  <div class="col-auto"><button class="btn btn-outline-dark">Search</button></div>
  <div class="col-auto ms-auto tiny muted align-self-center"><?= $total ?> delivery record(s)</div>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Delivery no</th><th>Order / customer</th><th>Destination</th><th>Driver</th>
        <th class="text-end">Qty</th><th>Dispatched</th><th>Status</th><th class="no-print"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['delivery_no']) ?><div class="tiny muted"><?= fmt_date($r['created_at']) ?></div></td>
          <td class="mono tiny"><?= e($r['order_no']) ?><div class="muted"><?= e($r['customer_name']) ?></div></td>
          <td class="tiny"><?= e($r['destination']) ?></td>
          <td class="tiny"><?= e($r['driver_name'] ?? '—') ?></td>
          <td class="text-end tiny"><?= fmt_num($r['qty']) ?> kg</td>
          <td class="tiny"><?= fmt_dt($r['dispatched_at']) ?></td>
          <td>
            <?= status_badge($r['status']) ?>
            <?php if ($r['pending_returns']): ?>
              <div><a class="tiny" href="<?= e(url('returns', ['status' => 'pending_qc'])) ?>"><?= (int) $r['pending_returns'] ?> return pending QC</a></div>
            <?php endif; ?>
          </td>
          <td class="text-end no-print"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('delivery_view', ['id' => $r['id']])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty"><i class="bi bi-truck"></i>No delivery record. Confirm a picking list to generate one.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?><div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['q' => $search, 'status' => $status]) ?></div><?php endif; ?>
</div>
