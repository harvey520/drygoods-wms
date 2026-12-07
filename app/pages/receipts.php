<?php
require_perm('supplier.view');
require_once __DIR__ . '/../stock.php';
$manage = can('supplier.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $manage) {
    check_csrf();
    if (post('action') === 'create') {
        $supplierId = post_int('supplier_id');
        $batchId    = post_int('batch_id') ?: null;
        $date       = post('received_date') ?: date('Y-m-d');
        $notes      = post('notes') ?: null;
        $errors = [];
        if (!$supplierId || !val('SELECT id FROM suppliers WHERE id = ?', [$supplierId])) { $errors[] = 'Choose a supplier.'; }
        if (!$date) { $errors[] = 'Received date is required.'; }
        if ($batchId && !val('SELECT id FROM batches WHERE id = ?', [$batchId])) { $errors[] = 'Batch not found.'; }
        if (!$errors) {
            $receiptId = insert_row('supplier_receipts', [
                'receipt_no' => next_no('supplier_receipts', 'receipt_no', 'RC'),
                'supplier_id' => $supplierId, 'batch_id' => $batchId, 'received_date' => $date,
                'notes' => $notes, 'created_by' => current_user()['id'],
            ]);
            audit('create', 'supplier_receipt', $receiptId, 'Acceptance receipt for supplier #' . $supplierId);
            flash('success', 'Acceptance receipt recorded.');
        } else {
            flash('danger', implode(' ', array_map('e', $errors)));
        }
        redirect(url('receipts'));
    }
}

$suppliers = all('SELECT * FROM suppliers WHERE is_active = 1 ORDER BY name');
$batches = all('SELECT b.id, b.batch_no, b.expiry_date, p.name AS product_name, s.name AS supplier_name
    FROM batches b JOIN products p ON p.id = b.product_id LEFT JOIN suppliers s ON s.id = b.supplier_id
    ORDER BY b.id DESC LIMIT 200');
$rows = all('SELECT sr.*, s.name AS supplier_name, b.batch_no, p.name AS product_name, u.full_name
    FROM supplier_receipts sr JOIN suppliers s ON s.id = sr.supplier_id
    LEFT JOIN batches b ON b.id = sr.batch_id LEFT JOIN products p ON p.id = b.product_id
    LEFT JOIN users u ON u.id = sr.created_by ORDER BY sr.received_date DESC, sr.id DESC LIMIT 50');
?>
<div class="page-head">
  <div>
    <h1>Supplier acceptance receipts</h1>
    <p>Proof that goods were accepted from a supplier. Link a receipt to the inbound batch it covers.</p>
  </div>
</div>

<?php if ($manage): ?>
<div class="card border-0 shadow-sm mb-4">
  <div class="card-header"><i class="bi bi-file-earmark-plus"></i> Record acceptance receipt</div>
  <form method="post" class="card-body">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label">Supplier</label>
        <select class="form-select" name="supplier_id" required>
          <option value="">— select —</option>
          <?php foreach ($suppliers as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label">Batch received</label>
        <select class="form-select" name="batch_id">
          <option value="">— not linked —</option>
          <?php foreach ($batches as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['batch_no'] . ' · ' . $b['product_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Received date</label>
        <input class="form-control" type="date" name="received_date" value="<?= date('Y-m-d') ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Notes</label>
        <input class="form-control" name="notes" maxlength="255" placeholder="e.g. 300 kg accepted">
      </div>
      <div class="col-md-1"><button class="btn btn-accent w-100">Save</button></div>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Receipt no</th><th>Received</th><th>Supplier</th><th>Batch</th><th>Notes</th><th>By</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="mono"><?= e($r['receipt_no']) ?></td>
          <td class="tiny"><?= fmt_date($r['received_date']) ?></td>
          <td><?= e($r['supplier_name']) ?></td>
          <td class="tiny"><?php if ($r['batch_no']): ?>
              <span class="mono"><?= e($r['batch_no']) ?></span><div class="muted"><?= e($r['product_name']) ?></div>
            <?php else: ?><span class="muted">—</span><?php endif; ?></td>
          <td class="tiny"><?= e($r['notes'] ?? '—') ?></td>
          <td class="tiny"><?= e($r['full_name'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="empty">No acceptance receipt recorded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
