<?php
require_perm('picking.view');
require_once __DIR__ . '/../stock.php';

$id = (int) ($_GET['id'] ?? 0);
$list = one('SELECT pl.*, o.order_no, o.customer_name, o.status AS order_status, u.full_name
    FROM picking_lists pl JOIN orders o ON o.id = pl.order_id
    LEFT JOIN users u ON u.id = pl.created_by WHERE pl.id = ?', [$id]);
if (!$list) {
    flash('danger', 'Picking list not found.');
    redirect(url('picking'));
}
$items = all('SELECT pi.*, b.batch_no, b.expiry_date, b.qty_kg AS on_hand, p.name AS product_name, p.sku,
        bin.code AS bin_code, z.code AS zone_code
    FROM picking_items pi
    JOIN batches b ON b.id = pi.batch_id JOIN products p ON p.id = pi.product_id
    LEFT JOIN bins bin ON bin.id = b.bin_id LEFT JOIN zones z ON z.id = bin.zone_id
    WHERE pi.list_id = ? ORDER BY pi.seq', [$id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('picking.execute')) {
    check_csrf();
    if (post('action') === 'pick') {
        tx();
        // 1. store what the operator actually picked
        foreach ($items as $it) {
            $qty = post_float('picked_' . $it['id'], 0);
            $qty = max(0, min((float) $it['qty_kg'], (float) $qty));
            update_row('picking_items', $it['id'], ['picked_kg' => $qty]);
        }
        // 2. confirm: deduct stock, create delivery
        $res = confirm_picking($id, current_user()['id']);
        if (!empty($res['error'])) {
            db()->rollBack();
            flash('danger', e($res['error']));
        } else {
            db()->commit();
            $msg = 'Picking confirmed: ' . fmt_num($res['picked']) . ' kg deducted and delivery document created.';
            if (!empty($res['remaining'])) {
                $msg .= ' <strong>' . fmt_num($res['remaining']) . ' kg remains open</strong> — the order went back to '
                    . 'confirmed so the balance can be allocated again.';
            }
            flash('success', $msg);
            redirect(url('delivery_view', ['id' => $res['delivery_id']]));
        }
        redirect(url('picking_view', ['id' => $id]));
    }
}

$totalQty = 0;
foreach ($items as $it) { $totalQty += (float) $it['qty_kg']; }
?>
<div class="page-head">
  <div>
    <h1>Picking list <?= e($list['list_no']) ?> <?= status_badge($list['status'] === 'open' ? 'pending' : $list['status']) ?></h1>
    <p>Order <span class="mono"><?= e($list['order_no']) ?></span> · <?= e($list['customer_name']) ?> ·
       <?= count($items) ?> line(s) · <?= fmt_num($totalQty) ?> kg (<?= fmt_num(kg_to_jin($totalQty), 1) ?> jin)</p>
  </div>
  <div class="ms-auto d-flex gap-2 no-print">
    <button class="btn btn-outline-dark" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('order_view', ['id' => $list['order_id']])) ?>">Order</a>
  </div>
</div>

<?php if ($list['status'] === 'open'): ?>
<form method="post">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="pick">
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-header d-flex">
    <span><i class="bi bi-list-ol"></i> Pick in this sequence (earliest expiry first)</span>
    <span class="ms-auto tiny muted">FEFO</span>
  </div>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead><tr><th style="width:50px">Seq</th><th>Product / batch</th><th>Bin</th><th>Expiry</th>
        <th class="text-end">Allocated</th><th class="text-end" style="width:150px">Picked qty (kg)</th></tr></thead>
      <tbody>
      <?php foreach ($items as $it): ?>
        <tr>
          <td><span class="badge text-bg-dark"><?= (int) $it['seq'] ?></span></td>
          <td><div class="fw-semibold"><?= e($it['product_name']) ?></div>
            <div class="tiny mono muted"><?= e($it['batch_no']) ?> · <?= e($it['sku']) ?></div></td>
          <td><span class="mono"><?= e($it['bin_code'] ?? '—') ?></span><div class="tiny muted"><?= e($it['zone_code'] ?? '') ?></div></td>
          <td class="tiny"><?= fmt_date($it['expiry_date']) ?><br><?= expiry_badge($it['expiry_date']) ?></td>
          <td class="text-end"><?= fmt_num($it['qty_kg']) ?> kg<div class="tiny muted"><?= fmt_num(kg_to_jin((float) $it['qty_kg']), 2) ?> jin</div></td>
          <td class="text-end">
            <?php if ($list['status'] === 'open'): ?>
              <input class="form-control form-control-sm text-end" type="number" step="0.001" min="0"
                     max="<?= fmt_num($it['qty_kg']) ?>" name="picked_<?= (int) $it['id'] ?>"
                     value="<?= fmt_num($it['qty_kg']) ?>">
            <?php else: ?>
              <strong><?= fmt_num($it['picked_kg']) ?> kg</strong>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$items): ?><tr><td colspan="6" class="empty">This picking list has no line.</td></tr><?php endif; ?>
      </tbody>
      <tfoot>
        <tr><th colspan="4" class="text-end">Total</th><th class="text-end"><?= fmt_num($totalQty) ?> kg</th><th></th></tr>
      </tfoot>
    </table>
  </div>
</div>

<?php if ($list['status'] === 'open'): ?>
  <div class="d-flex gap-2 no-print">
    <button class="btn btn-accent" data-confirm="Confirm picking? Stock is deducted and a delivery document is created.">
      <i class="bi bi-check2-circle"></i> Confirm picking &amp; create delivery
    </button>
    <span class="tiny muted align-self-center">If you pick less than allocated, stock is released and the order stays open for the balance.</span>
  </div>
</form>
<?php else: ?>
  <div class="alert alert-success">
    Picked at <?= fmt_dt($list['picked_at']) ?> by <?= e($list['picked_by'] ? (one('SELECT full_name FROM users WHERE id = ?', [$list['picked_by']])['full_name'] ?? '—') : '—') ?>.
    <a class="alert-link" href="<?= e(url('deliveries')) ?>">See delivery records</a>.
  </div>
<?php endif; ?>
