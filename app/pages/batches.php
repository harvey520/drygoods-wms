<?php
require_perm('batch.view');

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$filter = $_GET['filter'] ?? '';
$allowed = ['available', 'isolated', 'quarantine', 'depleted', 'scrapped'];

$where  = '1=1';
$params = [];
if ($search !== '') {
    $where .= ' AND (b.batch_no LIKE ? OR p.name LIKE ? OR p.sku LIKE ? OR bin.code LIKE ?)';
    $params = array_merge($params, array_fill(0, 4, '%' . $search . '%'));
}
if (in_array($status, $allowed, true)) {
    $where .= ' AND b.status = ?';
    $params[] = $status;
}
if ($filter === 'expiring') {
    $where .= ' AND b.status = \'available\' AND b.qty_kg > 0 AND b.expiry_date IS NOT NULL
                AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . EXPIRY_ALERT_DAYS . ' DAY)';
} elseif ($filter === 'expired') {
    $where .= ' AND b.expiry_date < CURDATE() AND b.qty_kg > 0 AND b.status <> \'scrapped\'';
} elseif ($filter === 'isolated') {
    $where .= ' AND (b.status = \'isolated\' OR bin.is_isolated = 1)';
}

$total = (int) val('SELECT COUNT(*) FROM batches b
    JOIN products p ON p.id = b.product_id
    LEFT JOIN bins bin ON bin.id = b.bin_id
    WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 15);

$rows = all('SELECT b.*, p.name AS product_name, p.sku, p.sales_unit, s.name AS supplier_name,
        bin.code AS bin_code, z.code AS zone_code, bin.is_isolated
    FROM batches b
    JOIN products p ON p.id = b.product_id
    LEFT JOIN suppliers s ON s.id = b.supplier_id
    LEFT JOIN bins bin ON bin.id = b.bin_id
    LEFT JOIN zones z ON z.id = bin.zone_id
    WHERE ' . $where . '
    ORDER BY b.expiry_date IS NULL, b.expiry_date ASC, b.id DESC
    LIMIT ' . (int) $offset . ', 15', $params);

$totals = one('SELECT COALESCE(SUM(b.qty_kg),0) AS kg, COUNT(*) AS batches FROM batches b
    JOIN products p ON p.id = b.product_id LEFT JOIN bins bin ON bin.id = b.bin_id WHERE ' . $where, $params);
?>
<div class="page-head">
  <div>
    <h1>Batches &amp; stock</h1>
    <p>Every inbound consignment becomes a batch. Quantities are kept in kg and shown with the
       equivalent catty (jin) value for dry goods trading.</p>
  </div>
  <div class="ms-auto d-flex gap-2 no-print">
    <?php if (can('batch.manage')): ?>
      <a class="btn btn-accent" href="<?= e(url('batch_form')) ?>"><i class="bi bi-box-arrow-in-down"></i> Record inbound</a>
    <?php endif; ?>
    <?php if (can('report.view')): ?>
      <a class="btn btn-outline-dark" href="<?= e(url('reports', ['export' => 'stock'])) ?>"><i class="bi bi-download"></i> CSV</a>
    <?php endif; ?>
  </div>
</div>

<div class="d-flex gap-2 mb-3 flex-wrap no-print">
  <a class="btn btn-sm <?= $filter === '' && $status === '' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('batches')) ?>">All batches</a>
  <a class="btn btn-sm <?= $filter === 'expiring' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('batches', ['filter' => 'expiring'])) ?>">
    Expiring ≤ <?= EXPIRY_ALERT_DAYS ?> days</a>
  <a class="btn btn-sm <?= $filter === 'expired' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('batches', ['filter' => 'expired'])) ?>">Expired</a>
  <a class="btn btn-sm <?= $filter === 'isolated' ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('batches', ['filter' => 'isolated'])) ?>">Isolated bins</a>
</div>

<form class="row g-2 mb-3 no-print" method="get">
  <input type="hidden" name="p" value="batches">
  <div class="col-sm-5 col-lg-4">
    <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Batch no, product, SKU or bin">
  </div>
  <div class="col-sm-4 col-lg-3">
    <select class="form-select" name="status">
      <option value="">Any status</option>
      <?php foreach ($allowed as $s): ?>
        <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto"><button class="btn btn-outline-dark">Search</button></div>
  <div class="col-auto align-self-center ms-auto tiny muted">
    <?= (int) $totals['batches'] ?> batch(es) · <?= fmt_num($totals['kg']) ?> kg ·
    <?= fmt_num(kg_to_jin((float) $totals['kg']), 1) ?> jin
  </div>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Batch</th><th>Product</th><th>Location</th><th>Origin</th>
          <th>Inbound</th><th>Expiry</th><th class="text-end">On hand</th>
          <th class="text-end">Free</th><th class="text-end">Reserved</th><th>Status</th><th class="no-print"></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['batch_no']) ?></td>
          <td>
            <div class="fw-semibold"><?= e($r['product_name']) ?></div>
            <div class="tiny muted"><?= e($r['sku']) ?> · <?= e($r['supplier_name'] ?? 'No supplier') ?></div>
          </td>
          <td>
            <?php if ($r['bin_code']): ?>
              <span class="mono"><?= e($r['bin_code']) ?></span>
              <div class="tiny muted"><?= e($r['zone_code']) ?></div>
              <?php if ($r['is_isolated']): ?><span class="badge text-bg-warning">Bin isolated</span><?php endif; ?>
            <?php else: ?><span class="muted">Unassigned</span><?php endif; ?>
          </td>
          <td class="tiny"><?= e($r['origin'] ?? '—') ?><?php if ($r['production_year']): ?><br>Harvest <?= (int) $r['production_year'] ?><?php endif; ?></td>
          <td class="tiny"><?= fmt_date($r['inbound_date']) ?></td>
          <td class="tiny"><?= fmt_date($r['expiry_date']) ?><br><?= expiry_badge($r['expiry_date']) ?></td>
          <td class="text-end">
            <?= fmt_num($r['qty_kg']) ?> kg
            <div class="tiny muted"><?= fmt_num(kg_to_jin((float) $r['qty_kg']), 2) ?> jin</div>
          </td>
          <td class="text-end tiny"><?= fmt_num((float) $r['qty_kg'] - (float) $r['reserved_kg']) ?> kg</td>
          <td class="text-end tiny"><?= $r['reserved_kg'] > 0 ? fmt_num($r['reserved_kg']) . ' kg' : '—' ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="text-end no-print">
            <?php if (can('batch.manage')): ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('batch_form', ['id' => $r['id']])) ?>">Open</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="11" class="empty"><i class="bi bi-boxes"></i>No batch matches this filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['q' => $search, 'status' => $status, 'filter' => $filter]) ?></div>
  <?php endif; ?>
</div>
