<?php
require_perm('loss.view');

$reason = $_GET['reason'] ?? '';
$from   = $_GET['from'] ?? '';
$to     = $_GET['to'] ?? '';
$where  = '1=1';
$params = [];
if (in_array($reason, ['damaged', 'expired', 'humidity', 'other'], true)) {
    $where .= ' AND l.reason = ?';
    $params[] = $reason;
}
if ($from) { $where .= ' AND l.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to)   { $where .= ' AND l.created_at <= ?'; $params[] = $to . ' 23:59:59'; }

$total = (int) val('SELECT COUNT(*) FROM losses l WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 20);
$rows = all('SELECT l.*, b.batch_no, b.qty_kg AS batch_qty, b.unit_cost, p.name AS product_name, p.sku, p.reorder_level_kg,
        u.full_name, bin.code AS bin_code
    FROM losses l JOIN batches b ON b.id = l.batch_id JOIN products p ON p.id = b.product_id
    LEFT JOIN users u ON u.id = l.reported_by LEFT JOIN bins bin ON bin.id = b.bin_id
    WHERE ' . $where . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (int) $offset . ', 20', $params);
$sum = one('SELECT COUNT(*) c, COALESCE(SUM(l.qty_kg),0) kg, COALESCE(SUM(l.qty_kg * b.unit_cost),0) value
    FROM losses l JOIN batches b ON b.id = l.batch_id WHERE ' . $where, $params);
$byReason = all('SELECT reason, COUNT(*) c, SUM(qty_kg) kg FROM losses l WHERE ' . $where . ' GROUP BY reason ORDER BY SUM(qty_kg) DESC', $params);
?>
<div class="page-head">
  <div>
    <h1>Stock losses</h1>
    <p>Damaged, expired, humidity-damaged and scrapped goods. Every entry deducts stock and is written to the audit log.</p>
  </div>
  <?php if (can('batch.manage')): ?>
    <a class="ms-auto btn btn-outline-dark" href="<?= e(url('batches')) ?>"><i class="bi bi-box"></i> Go to batches to record a loss</a>
  <?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <?= stat_card('Loss records', (string) (int) $sum['c'], 'in the selected period') ?>
  <?= stat_card('Quantity lost', fmt_num($sum['kg']) . ' kg',
        fmt_num(kg_to_jin((float) $sum['kg']), 1) . ' jin · ' . money($sum['value']), 'danger') ?>
  <?php foreach (array_slice($byReason, 0, 2) as $r): ?>
    <?= stat_card(ucfirst($r['reason']) . ' losses', fmt_num($r['kg']) . ' kg', (int) $r['c'] . ' record(s)', 'secondary') ?>
  <?php endforeach; ?>
</div>

<form class="row g-2 mb-3 no-print" method="get">
  <input type="hidden" name="p" value="losses">
  <div class="col-sm-4 col-lg-3">
    <select class="form-select" name="reason">
      <option value="">All reasons</option>
      <?php foreach (['damaged', 'expired', 'humidity', 'other'] as $r): ?>
        <option value="<?= $r ?>" <?= $reason === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto"><input class="form-control" type="date" name="from" value="<?= e($from) ?>"></div>
  <div class="col-auto"><input class="form-control" type="date" name="to" value="<?= e($to) ?>"></div>
  <div class="col-auto"><button class="btn btn-outline-dark">Filter</button></div>
  <?php if (can('report.view')): ?>
    <div class="col-auto ms-auto"><a class="btn btn-outline-dark" href="<?= e(url('reports', ['export' => 'losses'])) ?>"><i class="bi bi-download"></i> CSV</a></div>
  <?php endif; ?>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Date</th><th>Product / batch</th><th>Bin</th><th>Reason</th><th class="text-end">Quantity</th>
        <th>Note</th><th>Reported by</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="tiny"><?= fmt_dt($r['created_at']) ?></td>
          <td><div class="fw-semibold"><?= e($r['product_name']) ?></div>
            <div class="tiny mono muted"><?= e($r['batch_no']) ?> · <?= e($r['sku']) ?></div></td>
          <td class="mono tiny"><?= e($r['bin_code'] ?? '—') ?></td>
          <td>
            <?php $cls = ['damaged' => 'text-bg-warning', 'expired' => 'text-bg-danger', 'humidity' => 'text-bg-info', 'other' => 'text-bg-secondary'][$r['reason']] ?? 'text-bg-secondary'; ?>
            <span class="badge <?= $cls ?>"><?= e(ucfirst($r['reason'])) ?></span>
          </td>
          <td class="text-end"><?= fmt_num($r['qty_kg']) ?> kg
            <div class="tiny muted"><?= fmt_num(kg_to_jin((float) $r['qty_kg']), 2) ?> jin ·
              <?= money((float) $r['qty_kg'] * (float) $r['unit_cost']) ?></div></td>
          <td class="tiny"><?= e($r['note'] ?? '—') ?></td>
          <td class="tiny"><?= e($r['full_name'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="empty"><i class="bi bi-clipboard-x"></i>No loss recorded in this period.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?><div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['reason' => $reason, 'from' => $from, 'to' => $to]) ?></div><?php endif; ?>
</div>
