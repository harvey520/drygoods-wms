<?php
require_perm('order.view');
require_once __DIR__ . '/../stock.php';

$id = (int) ($_GET['id'] ?? 0);
$order = one('SELECT o.*, u.full_name FROM orders o LEFT JOIN users u ON u.id = o.created_by WHERE o.id = ?', [$id]);
if (!$order) {
    flash('danger', 'Order not found.');
    redirect(url('orders'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('order.manage')) {
    check_csrf();
    $action = post('action');

    if ($action === 'allocate') {
        tx();
        $res = allocate_order($id, current_user()['id']);
        if (!empty($res['error'])) {
            db()->rollBack();
            flash('warning', e($res['error']));
        } else {
            db()->commit();
            $msg = 'FEFO allocation complete: ' . $res['lines'] . ' picking line(s).';
            if ($res['shortfalls']) {
                $parts = [];
                foreach ($res['shortfalls'] as $prod => $kg) {
                    $parts[] = e($prod) . ' short by ' . fmt_num($kg) . ' kg';
                }
                $msg .= ' <br><strong>Shortfall:</strong> ' . implode(', ', $parts);
            }
            flash('success', $msg);
        }
        redirect(url('order_view', ['id' => $id]));
    }

    if ($action === 'cancel') {
        tx();
        $open = all('SELECT * FROM picking_lists WHERE order_id = ? AND status = \'open\'', [$id]);
        foreach ($open as $pl) {
            foreach (all('SELECT * FROM picking_items WHERE list_id = ?', [$pl['id']]) as $pi) {
                q('UPDATE batches SET reserved_kg = GREATEST(reserved_kg - ?, 0) WHERE id = ?', [$pi['qty_kg'], $pi['batch_id']]);
                q('UPDATE order_items SET allocated_kg = GREATEST(allocated_kg - ?, 0) WHERE order_id = ? AND product_id = ?',
                    [$pi['qty_kg'], $id, $pi['product_id']]);
            }
            update_row('picking_lists', $pl['id'], ['status' => 'cancelled']);
        }
        update_row('orders', $id, ['status' => 'cancelled']);
        audit('cancel', 'order', $id, 'Cancelled order ' . $order['order_no']);
        db()->commit();
        flash('success', 'Order cancelled and any reservation released.');
        redirect(url('order_view', ['id' => $id]));
    }
}

$items = all('SELECT oi.*, p.name AS product_name, p.sku FROM order_items oi
    JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? ORDER BY oi.id', [$id]);
$deliveries = all('SELECT * FROM deliveries WHERE order_id = ? ORDER BY id DESC', [$id]);
$pickingLists = all('SELECT pl.*, u.full_name FROM picking_lists pl LEFT JOIN users u ON u.id = pl.created_by
    WHERE pl.order_id = ? ORDER BY pl.id DESC', [$id]);
$openList = null;
foreach ($pickingLists as $pl) {
    if ($pl['status'] === 'open') { $openList = $pl; }
}
$value = 0;
foreach ($items as $it) { $value += (float) $it['qty_kg'] * (float) $it['unit_price']; }
?>
<div class="page-head">
  <div>
    <h1>Order <?= e($order['order_no']) ?> <?= status_badge($order['status']) ?></h1>
    <p><?= e($order['customer_name']) ?> · <?= e(ucfirst($order['customer_type'])) ?> ·
       ordered <?= fmt_date($order['order_date']) ?><?= $order['is_preorder'] ? ' · seasonal pre-order' : '' ?></p>
  </div>
  <div class="ms-auto d-flex gap-2 no-print flex-wrap">
    <?php if (can('order.manage') && in_array($order['status'], ['draft', 'confirmed'], true)): ?>
      <a class="btn btn-outline-secondary" href="<?= e(url('order_form', ['id' => $id])) ?>">Edit order</a>
    <?php endif; ?>
    <?php if (can('order.manage') && $order['status'] === 'confirmed'): ?>
      <form method="post" data-confirm="Allocate available stock using FEFO and build the picking list?">
        <?= csrf_field() ?><input type="hidden" name="action" value="allocate">
        <button class="btn btn-accent"><i class="bi bi-hourglass-split"></i> Allocate with FEFO</button>
      </form>
    <?php endif; ?>
    <?php if ($openList): ?>
      <a class="btn btn-dark" href="<?= e(url('picking_view', ['id' => $openList['id']])) ?>">Open picking list</a>
    <?php endif; ?>
    <?php if (can('order.manage') && in_array($order['status'], ['draft', 'confirmed', 'allocated'], true)): ?>
      <form method="post" data-confirm="Cancel this order and release any reservation?">
        <?= csrf_field() ?><input type="hidden" name="action" value="cancel">
        <button class="btn btn-outline-danger">Cancel order</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-basket"></i> Order lines</div>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>Product</th><th class="text-end">Ordered</th><th class="text-end">Allocated</th>
            <th class="text-end">Picked</th><th class="text-end">Unit price</th><th class="text-end">Line value</th></tr></thead>
          <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><div class="fw-semibold"><?= e($it['product_name']) ?></div>
                <div class="tiny muted"><?= e($it['sku']) ?><?= $it['line_note'] ? ' · ' . e($it['line_note']) : '' ?></div></td>
              <td class="text-end"><?= fmt_num($it['qty_kg']) ?> kg<div class="tiny muted"><?= fmt_num(kg_to_jin((float) $it['qty_kg']), 2) ?> jin</div></td>
              <td class="text-end <?= (float) $it['allocated_kg'] < (float) $it['qty_kg'] ? 'text-warning' : '' ?>">
                <?= fmt_num($it['allocated_kg']) ?> kg</td>
              <td class="text-end <?= (float) $it['picked_kg'] > 0 ? 'text-success fw-semibold' : 'muted' ?>">
                <?= fmt_num($it['picked_kg']) ?> kg</td>
              <td class="text-end"><?= money($it['unit_price']) ?></td>
              <td class="text-end"><?= money((float) $it['qty_kg'] * (float) $it['unit_price']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
          <tfoot><tr><th colspan="5" class="text-end">Order value</th><th class="text-end"><?= money($value) ?></th></tr></tfoot>
        </table>
      </div>
    </div>

    <?php if ($order['status'] === 'confirmed'): ?>
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header"><i class="bi bi-hourglass-split text-warning"></i> FEFO preview (first expired, first out)</div>
        <div class="card-body p-0">
          <?php
          $preview = [];
          foreach ($items as $it) {
              $need = (float) $it['qty_kg'] - (float) $it['allocated_kg'];
              if ($need <= 0) { continue; }
              foreach (fefo_batches((int) $it['product_id']) as $b) {
                  if ($need <= 0) { break; }
                  $free = (float) $b['qty_kg'] - (float) $b['reserved_kg'];
                  if ($free <= 0) { continue; }
                  $take = min($free, $need);
                  $preview[] = ['product' => $it['product_name'], 'batch' => $b, 'take' => $take];
                  $need -= $take;
              }
          }
          ?>
          <?php if ($preview): ?>
          <div class="table-responsive">
            <table class="table table-sm mb-0">
              <thead><tr><th>Seq</th><th>Product</th><th>Batch</th><th>Bin</th><th>Expiry</th>
                <th class="text-end">Free stock</th><th class="text-end">Suggested pick</th></tr></thead>
              <tbody>
              <?php foreach ($preview as $i => $pv): ?>
                <tr>
                  <td><?= $i + 1 ?></td>
                  <td class="tiny"><?= e($pv['product']) ?></td>
                  <td class="mono"><?= e($pv['batch']['batch_no']) ?></td>
                  <td class="mono tiny"><?= e($pv['batch']['bin_code'] ?? '—') ?></td>
                  <td class="tiny"><?= fmt_date($pv['batch']['expiry_date']) ?> <?= expiry_badge($pv['batch']['expiry_date']) ?></td>
                  <td class="text-end tiny"><?= fmt_num((float) $pv['batch']['qty_kg'] - (float) $pv['batch']['reserved_kg']) ?> kg</td>
                  <td class="text-end fw-semibold"><?= fmt_num($pv['take']) ?> kg</td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php else: ?>
            <div class="empty"><i class="bi bi-exclamation-triangle"></i>
              No eligible stock: expired, isolated or fully reserved batches are excluded from FEFO.</div>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($openList): ?>
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header"><i class="bi bi-list-check"></i> Picking list <?= e($openList['list_no']) ?></div>
        <div class="table-responsive">
          <table class="table table-sm mb-0">
            <thead><tr><th>#</th><th>Batch</th><th>Product</th><th class="text-end">Picking qty</th><th>Expiry</th></tr></thead>
            <tbody>
            <?php foreach (all('SELECT pi.*, b.batch_no, b.expiry_date, p.name AS product_name, bin.code AS bin_code
                  FROM picking_items pi JOIN batches b ON b.id = pi.batch_id JOIN products p ON p.id = pi.product_id
                  LEFT JOIN bins bin ON bin.id = b.bin_id WHERE pi.list_id = ? ORDER BY pi.seq', [$openList['id']]) as $pi): ?>
              <tr>
                <td><?= (int) $pi['seq'] ?></td>
                <td class="mono"><?= e($pi['batch_no']) ?><div class="tiny muted">bin <?= e($pi['bin_code'] ?? '—') ?></div></td>
                <td class="tiny"><?= e($pi['product_name']) ?></td>
                <td class="text-end"><?= fmt_num($pi['qty_kg']) ?> kg</td>
                <td class="tiny"><?= fmt_date($pi['expiry_date']) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($deliveries): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-header"><i class="bi bi-truck"></i> Delivery documents</div>
        <div class="table-responsive">
          <table class="table table-sm mb-0">
            <thead><tr><th>Delivery no</th><th>Destination</th><th>Dispatched</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($deliveries as $d): ?>
              <tr>
                <td class="mono"><?= e($d['delivery_no']) ?></td>
                <td class="tiny"><?= e($d['destination']) ?></td>
                <td class="tiny"><?= fmt_dt($d['dispatched_at']) ?></td>
                <td><?= status_badge($d['status']) ?></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('delivery_view', ['id' => $d['id']])) ?>">Open</a></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-xl-4">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header">Order information</div>
      <div class="card-body tiny">
        <dl class="row mb-0">
          <dt class="col-5 muted fw-normal">Created by</dt><dd class="col-7"><?= e($order['full_name'] ?? '—') ?></dd>
          <dt class="col-5 muted fw-normal">Created at</dt><dd class="col-7"><?= fmt_dt($order['created_at']) ?></dd>
          <dt class="col-5 muted fw-normal">Last update</dt><dd class="col-7"><?= fmt_dt($order['updated_at']) ?></dd>
          <dt class="col-5 muted fw-normal">Pre-order</dt><dd class="col-7"><?= $order['is_preorder'] ? 'Yes' : 'No' ?></dd>
          <dt class="col-5 muted fw-normal">Notes</dt><dd class="col-7"><?= e($order['notes'] ?? '—') ?></dd>
        </dl>
      </div>
    </div>
    <div class="card border-0 shadow-sm">
      <div class="card-body tiny muted">
        <div class="section-title mb-2">How allocation works</div>
        Only confirmed orders can be allocated. The system walks each line, picks the earliest expiry batch with
        free stock, skips expired lots, quarantined lots and batches in isolated bins, then reserves the quantity
        and writes a picking list.
      </div>
    </div>
  </div>
</div>
