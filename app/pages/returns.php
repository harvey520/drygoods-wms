<?php
require_perm('return.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !can('return.qc')) {
    http_response_code(403);
    exit('Not allowed.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $returnId = post_int('return_id');
    $result   = post('result'); // restock | scrap
    $remarks  = post('remarks');
    $ret = one('SELECT r.*, b.batch_no, b.status AS batch_status FROM returns r
        JOIN batches b ON b.id = r.batch_id WHERE r.id = ?', [$returnId]);
    if (!$ret || $ret['status'] !== 'pending_qc') {
        flash('danger', 'Return not found or already inspected.');
    } elseif (!in_array($result, ['restock', 'scrap'], true)) {
        flash('danger', 'Choose a QC result.');
    } else {
        tx();
        if ($result === 'restock') {
            $binState = one('SELECT bin.is_isolated FROM batches b LEFT JOIN bins bin ON bin.id = b.bin_id
                WHERE b.id = ?', [$ret['batch_id']]);
            $restockStatus = ($binState && (int) $binState['is_isolated'] === 1) ? 'isolated' : 'available';
            q('UPDATE batches SET qty_kg = qty_kg + ?, status = IF(status = \'depleted\', ?, status) WHERE id = ?',
                [$ret['qty_kg'], $restockStatus, $ret['batch_id']]);
            insert_row('inventory_movements', [
                'batch_id' => $ret['batch_id'], 'movement_type' => 'return_restock', 'qty_kg' => $ret['qty_kg'],
                'ref_type' => 'return', 'ref_id' => $returnId,
                'note' => 'Return passed QC, restocked to batch ' . $ret['batch_no'],
                'user_id' => current_user()['id'],
            ]);
            update_row('returns', $returnId, ['status' => 'restocked']);
            $text = 'Restocked ' . fmt_num($ret['qty_kg']) . ' kg into batch ' . $ret['batch_no'];
        } else {
            insert_row('losses', [
                'batch_id' => $ret['batch_id'], 'qty_kg' => $ret['qty_kg'], 'reason' => 'other',
                'note' => 'Returned goods scrapped after QC' . ($remarks ? ': ' . $remarks : ''),
                'reported_by' => current_user()['id'],
            ]);
            update_row('returns', $returnId, ['status' => 'scrapped']);
            $text = 'Scrapped ' . fmt_num($ret['qty_kg']) . ' kg from batch ' . $ret['batch_no'];
        }
        update_row('returns', $returnId, [
            'qc_result' => mb_substr($remarks !== '' ? $remarks : $text, 0, 190),
            'handled_by' => current_user()['id'], 'handled_at' => date('Y-m-d H:i:s'),
        ]);
        audit('qc', 'return', $returnId, $text . ($remarks !== '' ? ' — ' . $remarks : ''));
        db()->commit();
        flash('success', $text . '.');
        redirect(url('returns'));
    }
    redirect(url('returns'));
}

$status = $_GET['status'] ?? 'pending_qc';
$allowed = ['pending_qc', 'restocked', 'scrapped'];
if (!in_array($status, $allowed, true)) {
    $status = 'pending_qc';
}
$total = (int) val('SELECT COUNT(*) FROM returns WHERE status = ?', [$status], 0);
[$page, $pages, $offset, $total] = paginate($total, 15);
$rows = all('SELECT r.*, b.batch_no, b.expiry_date, b.unit_cost, p.name AS product_name, p.sku,
        d.delivery_no, d.destination, o.customer_name, o.order_no, u.full_name
    FROM returns r
    JOIN batches b ON b.id = r.batch_id JOIN products p ON p.id = b.product_id
    LEFT JOIN deliveries d ON d.id = r.delivery_id
    LEFT JOIN orders o ON o.id = d.order_id
    LEFT JOIN users u ON u.id = r.handled_by
    WHERE r.status = ? ORDER BY r.id DESC LIMIT ' . (int) $offset . ', 15', [$status]);
$counts = [];
foreach (all('SELECT status, COUNT(*) c, COALESCE(SUM(qty_kg),0) kg FROM returns GROUP BY status') as $c) {
    $counts[$c['status']] = $c;
}
?>
<div class="page-head">
  <div>
    <h1>Return goods QC</h1>
    <p>Goods rejected at the door must pass a quality check before they go back on the shelf. Approving a return
       adds the quantity back to its original batch; scrapping it records a stock loss.</p>
  </div>
</div>

<div class="d-flex gap-2 mb-3 flex-wrap">
  <?php foreach (['pending_qc' => 'Pending QC', 'restocked' => 'Restocked', 'scrapped' => 'Scrapped'] as $key => $label): ?>
    <a class="btn btn-sm <?= $status === $key ? 'btn-dark' : 'btn-outline-secondary' ?>" href="<?= e(url('returns', ['status' => $key])) ?>">
      <?= $label ?> <?= isset($counts[$key]) ? '(' . (int) $counts[$key]['c'] . ')' : '' ?></a>
  <?php endforeach; ?>
  <span class="ms-auto tiny muted align-self-center">
    <?= fmt_num($counts['pending_qc']['kg'] ?? 0) ?> kg awaiting inspection
  </span>
</div>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th>Return</th><th>Product / batch</th><th>Source delivery</th><th class="text-end">Qty</th>
        <th>Reason</th><th>Status</th><th>Handled</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['return_no']) ?><div class="tiny muted"><?= fmt_date($r['created_at']) ?></div></td>
          <td><div class="fw-semibold"><?= e($r['product_name']) ?></div>
            <div class="tiny mono muted"><?= e($r['batch_no']) ?> · exp <?= fmt_date($r['expiry_date']) ?></div></td>
          <td class="tiny"><?= e($r['delivery_no'] ?? '—') ?>
            <div class="muted"><?= e($r['order_no'] ?? '') ?> <?= $r['customer_name'] ? '· ' . e($r['customer_name']) : '' ?></div></td>
          <td class="text-end"><?= fmt_num($r['qty_kg']) ?> kg
          <div class="tiny muted"><?= fmt_num(kg_to_jin((float) $r['qty_kg']), 2) ?> jin · <?= money((float) $r['qty_kg'] * (float) $r['unit_cost']) ?></div></td>
          <td class="tiny"><?= e($r['reason'] ?? '—') ?></td>
          <td><?= status_badge($r['status']) ?><?php if ($r['qc_result']): ?><div class="tiny muted"><?= e($r['qc_result']) ?></div><?php endif; ?></td>
          <td class="tiny"><?= fmt_dt($r['handled_at']) ?><div class="muted"><?= e($r['full_name'] ?? '') ?></div></td>
          <td class="text-end no-print">
            <?php if ($r['status'] === 'pending_qc' && can('return.qc')): ?>
              <button class="btn btn-sm btn-outline-dark" data-bs-toggle="collapse" data-bs-target="#qc<?= (int) $r['id'] ?>">Inspect</button>
            <?php endif; ?>
          </td>
        </tr>
        <?php if ($r['status'] === 'pending_qc' && can('return.qc')): ?>
        <tr class="collapse" id="qc<?= (int) $r['id'] ?>">
          <td colspan="8" class="bg-light">
            <form method="post" class="row g-2 align-items-end p-2"
                  data-confirm="Submit this QC decision? It changes stock immediately.">
              <?= csrf_field() ?>
              <input type="hidden" name="return_id" value="<?= (int) $r['id'] ?>">
              <div class="col-md-3">
                <label class="form-label">QC decision</label>
                <select class="form-select" name="result">
                  <option value="restock">Passed — restock to batch</option>
                  <option value="scrap">Failed — scrap goods</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Inspection remarks</label>
                <input class="form-control" name="remarks" maxlength="190" placeholder="e.g. Packaging intact, no mould, restocked to A-01-01">
              </div>
              <div class="col-md-3"><button class="btn btn-dark w-100">Save QC result</button></div>
            </form>
          </td>
        </tr>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="empty"><i class="bi bi-arrow-return-left"></i>No return in this queue.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?><div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['status' => $status]) ?></div><?php endif; ?>
</div>
