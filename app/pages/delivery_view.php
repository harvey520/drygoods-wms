<?php
require_perm('delivery.view');
require_once __DIR__ . '/../stock.php';

$id = (int) ($_GET['id'] ?? 0);
$d  = one('SELECT d.*, o.order_no, o.customer_name, o.status AS order_status, u.full_name
    FROM deliveries d JOIN orders o ON o.id = d.order_id
    LEFT JOIN users u ON u.id = d.created_by WHERE d.id = ?', [$id]);
if (!$d) {
    flash('danger', 'Delivery record not found.');
    redirect(url('deliveries'));
}
$items = all('SELECT di.*, p.name AS product_name, p.sku, b.batch_no, b.expiry_date, bin.code AS bin_code
    FROM delivery_items di JOIN batches b ON b.id = di.batch_id JOIN products p ON p.id = di.product_id
    LEFT JOIN bins bin ON bin.id = b.bin_id WHERE di.delivery_id = ? ORDER BY di.id', [$id]);
$returns = all('SELECT r.*, b.batch_no FROM returns r JOIN batches b ON b.id = r.batch_id
    WHERE r.delivery_id = ? ORDER BY r.id', [$id]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && can('delivery.manage')) {
    check_csrf();
    $action = post('action');

    if ($action === 'dispatch') {
        if ($d['status'] !== 'pending') {
            flash('warning', 'Delivery ' . e($d['delivery_no']) . ' is already ' . e($d['status'])
                . ' and cannot be dispatched again.');
            redirect(url('delivery_view', ['id' => $id]));
        }
        update_row('deliveries', $id, [
            'status' => 'dispatched',
            'dispatched_at' => date('Y-m-d H:i:s'),
            'driver_name' => post('driver_name') ?: $d['driver_name'],
            'destination' => post('destination') ?: $d['destination'],
        ]);
        if (in_array($d['order_status'], ['picked', 'allocated'], true)) {
            update_row('orders', $d['order_id'], ['status' => 'shipped']);
        }
        audit('dispatch', 'delivery', $id, 'Delivery ' . $d['delivery_no'] . ' dispatched to ' . post('destination'));
        flash('success', 'Delivery marked as dispatched.');
        redirect(url('delivery_view', ['id' => $id]));
    }

    if ($action === 'sign') {
        // Only an open delivery can be signed; prevents duplicate returns from a
        // double click or a replayed request.
        if (!in_array($d['status'], ['pending', 'dispatched'], true)) {
            flash('warning', 'Delivery ' . e($d['delivery_no']) . ' was already settled as '
                . e(str_replace('_', ' ', $d['status'])) . '. No change was made.');
            redirect(url('delivery_view', ['id' => $id]));
        }
        $lines = $_POST['accepted'] ?? [];
        $reasons = $_POST['reason'] ?? [];
        $anyAccepted = 0.0;
        $anyRejected = 0.0;
        $newReturns = 0;
        tx();
        foreach ($items as $it) {
            $accepted = isset($lines[$it['id']]) ? (float) $lines[$it['id']] : (float) $it['qty_kg'];
            $accepted = max(0, min((float) $it['qty_kg'], $accepted));
            $rejected = round((float) $it['qty_kg'] - $accepted, 3);
            $reason   = trim((string) ($reasons[$it['id']] ?? ''));
            if ($rejected > 0 && $reason === '') {
                db()->rollBack();
                flash('danger', 'Choose a rejection reason for ' . e($it['batch_no']) . ' (' . fmt_num($rejected) . ' kg rejected).');
                redirect(url('delivery_view', ['id' => $id]));
            }
            update_row('delivery_items', $it['id'], [
                'qty_accepted_kg' => $accepted,
                'rejection_qty_kg' => $rejected,
                'rejection_reason' => $rejected > 0 ? $reason : null,
            ]);
            if ($rejected > 0) {
                $anyRejected += $rejected;
                insert_row('returns', [
                    'return_no' => next_no('returns', 'return_no', 'RT'),
                    'delivery_id' => $id, 'batch_id' => $it['batch_id'],
                    'qty_kg' => $rejected, 'reason' => $reason, 'status' => 'pending_qc',
                ]);
                $newReturns++;
            }
            $anyAccepted += $accepted;
        }
        $status = 'partially_signed';
        if ($anyRejected <= 0) {
            $status = 'fully_delivered';
        } elseif ($anyAccepted <= 0) {
            $status = 'rejected';
        }
        update_row('deliveries', $id, [
            'status' => $status, 'signed_at' => date('Y-m-d H:i:s'), 'dispatched_at' => $d['dispatched_at'] ?: date('Y-m-d H:i:s'),
        ]);
        update_row('orders', $d['order_id'], ['status' => 'completed']);
        audit('delivery_signed', 'delivery', $id,
            'Delivery ' . $d['delivery_no'] . ' signed: ' . fmt_num($anyAccepted) . ' kg accepted, ' . fmt_num($anyRejected)
            . ' kg rejected, ' . $newReturns . ' return(s) queued for QC');
        db()->commit();
        flash('success', 'Signature recorded: ' . fmt_num($anyAccepted) . ' kg accepted, ' . fmt_num($anyRejected)
            . ' kg rejected. ' . ($newReturns ? $newReturns . ' carton(s) queued for return QC.' : ''));
        redirect(url('delivery_view', ['id' => $id]));
    }
}

$totalQty = 0; $acceptedQty = 0; $rejectedQty = 0;
foreach ($items as $it) {
    $totalQty += (float) $it['qty_kg'];
    $acceptedQty += (float) $it['qty_accepted_kg'];
    $rejectedQty += (float) $it['rejection_qty_kg'];
}
$canSign = can('delivery.manage') && in_array($d['status'], ['pending', 'dispatched'], true);
?>
<div class="page-head">
  <div>
    <h1>Delivery <?= e($d['delivery_no']) ?> <?= status_badge($d['status']) ?></h1>
    <p>Order <span class="mono"><?= e($d['order_no']) ?></span> · <?= e($d['customer_name']) ?> ·
       <?= count($items) ?> line(s) · <?= fmt_num($totalQty) ?> kg</p>
  </div>
  <div class="ms-auto d-flex gap-2 no-print">
    <button class="btn btn-outline-dark" onclick="window.print()"><i class="bi bi-printer"></i> Print slip</button>
    <a class="btn btn-outline-secondary" href="<?= e(url('order_view', ['id' => $d['order_id']])) ?>">Order</a>
  </div>
</div>

<?php if ($d['status'] === 'rejected' || $d['status'] === 'partially_signed'): ?>
  <div class="alert alert-warning">
    <?= fmt_num($rejectedQty) ?> kg was rejected. Rejected cartons are waiting in the
    <a href="<?= e(url('returns', ['status' => 'pending_qc'])) ?>" class="alert-link">return QC queue</a> and are not
    added back to stock until a supervisor approves the inspection.
  </div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-box-seam"></i> Delivery lines</div>
      <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="sign">
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead><tr><th>Product</th><th>Batch</th><th class="text-end">Loaded</th>
              <th class="text-end">Accepted</th><th>Rejection reason</th></tr></thead>
            <tbody>
            <?php foreach ($items as $it): ?>
              <tr>
                <td><div class="fw-semibold"><?= e($it['product_name']) ?></div>
                  <div class="tiny muted"><?= e($it['sku']) ?> · bin <?= e($it['bin_code'] ?? '—') ?></div></td>
                <td class="mono tiny"><?= e($it['batch_no']) ?><div class="muted">exp <?= fmt_date($it['expiry_date']) ?></div></td>
                <td class="text-end"><?= fmt_num($it['qty_kg']) ?> kg</td>
                <td class="text-end" style="width:140px">
                  <?php if ($canSign): ?>
                    <input class="form-control form-control-sm text-end" type="number" step="0.001" min="0"
                           max="<?= fmt_num($it['qty_kg']) ?>" name="accepted[<?= (int) $it['id'] ?>]"
                           value="<?= fmt_num($it['qty_kg']) ?>">
                  <?php else: ?>
                    <?= fmt_num($it['qty_accepted_kg']) ?> kg
                    <?php if ($it['rejection_qty_kg'] > 0): ?>
                      <div class="tiny text-danger"><?= fmt_num($it['rejection_qty_kg']) ?> kg rejected</div>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td style="min-width:190px">
                  <?php if ($canSign): ?>
                    <select class="form-select form-select-sm" name="reason[<?= (int) $it['id'] ?>]">
                      <option value="">— none / fully accepted —</option>
                      <?php foreach (REJECTION_REASONS as $r): ?><option value="<?= e($r) ?>"><?= e($r) ?></option><?php endforeach; ?>
                    </select>
                  <?php else: ?>
                    <span class="tiny"><?= e($it['rejection_reason'] ?? '—') ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr><th colspan="2" class="text-end">Totals</th>
                <th class="text-end"><?= fmt_num($totalQty) ?> kg</th>
                <th class="text-end"><?= fmt_num($acceptedQty) ?> kg</th><th></th></tr>
            </tfoot>
          </table>
        </div>
        <?php if ($canSign): ?>
          <div class="card-footer bg-white d-flex gap-2">
            <button class="btn btn-accent" data-confirm="Save the signature result? Rejected quantities are queued for return QC.">
              <i class="bi bi-check2-circle"></i> Record signature
            </button>
            <span class="tiny muted align-self-center">Leave the accepted quantity equal to loaded to mark the line fully delivered.</span>
          </div>
        <?php endif; ?>
      </form>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-arrow-return-left"></i> Returns from this delivery</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Return no</th><th>Batch</th><th class="text-end">Qty</th><th>Reason</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($returns as $r): ?>
            <tr>
              <td class="mono"><?= e($r['return_no']) ?></td>
              <td class="mono tiny"><?= e($r['batch_no']) ?></td>
              <td class="text-end"><?= fmt_num($r['qty_kg']) ?> kg</td>
              <td class="tiny"><?= e($r['reason'] ?? '—') ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="text-end tiny"><?= $r['qc_result'] ? e($r['qc_result']) : '' ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$returns): ?><tr><td colspan="6" class="empty">No return recorded for this delivery.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header">Delivery information</div>
      <div class="card-body tiny">
        <dl class="row mb-0">
          <dt class="col-5 muted fw-normal">Destination</dt><dd class="col-7"><?= e($d['destination']) ?></dd>
          <dt class="col-5 muted fw-normal">Driver</dt><dd class="col-7"><?= e($d['driver_name'] ?? '—') ?></dd>
          <dt class="col-5 muted fw-normal">Dispatched</dt><dd class="col-7"><?= fmt_dt($d['dispatched_at']) ?></dd>
          <dt class="col-5 muted fw-normal">Signed</dt><dd class="col-7"><?= fmt_dt($d['signed_at']) ?></dd>
          <dt class="col-5 muted fw-normal">Created by</dt><dd class="col-7"><?= e($d['full_name'] ?? '—') ?></dd>
          <dt class="col-5 muted fw-normal">Notes</dt><dd class="col-7"><?= e($d['notes'] ?? '—') ?></dd>
        </dl>
      </div>
    </div>

    <?php if (can('delivery.manage') && in_array($d['status'], ['pending'], true)): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-header"><i class="bi bi-truck"></i> Dispatch</div>
        <form method="post" class="card-body">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="dispatch">
          <div class="mb-2">
            <label class="form-label">Destination</label>
            <input class="form-control" name="destination" value="<?= e($d['destination']) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label">Driver</label>
            <input class="form-control" name="driver_name" value="<?= e($d['driver_name'] ?? '') ?>" placeholder="Driver name">
          </div>
          <button class="btn btn-dark w-100">Mark as dispatched</button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($canSign): ?>
      <div class="card border-0 shadow-sm">
        <div class="card-body tiny muted">
          <div class="section-title mb-2">Signature guidance</div>
          Only the accepted quantity counts as sold. Any difference creates a return record with the selected reason;
          the goods stay out of stock until the supervisor completes return QC.
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- Printable slip -->
<div class="d-none d-print-block mt-4">
  <h4>Delivery note <?= e($d['delivery_no']) ?></h4>
  <p>Order <?= e($d['order_no']) ?> · <?= e($d['customer_name']) ?> · <?= e($d['destination']) ?><br>
     Driver <?= e($d['driver_name'] ?? '—') ?> · printed <?= date('d M Y H:i') ?></p>
</div>
