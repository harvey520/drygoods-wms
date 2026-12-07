<?php
require_perm('batch.manage');

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$batch  = $editId ? one('SELECT b.*, p.name AS product_name, p.sku, p.sales_unit, bin.code AS bin_code
        FROM batches b JOIN products p ON p.id = b.product_id
        LEFT JOIN bins bin ON bin.id = b.bin_id WHERE b.id = ?', [$editId]) : null;
if ($editId && !$batch) {
    flash('danger', 'Batch not found.');
    redirect(url('batches'));
}

$products  = all('SELECT * FROM products WHERE is_active = 1 ORDER BY name');
$suppliers = all('SELECT * FROM suppliers WHERE is_active = 1 ORDER BY name');
$bins      = all('SELECT bin.*, z.code AS zone_code, z.name AS zone_name FROM bins bin
        JOIN zones z ON z.id = bin.zone_id ORDER BY bin.code');

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');

    // -------------------------------------------------- report a stock loss
    if ($action === 'loss' && $batch) {
        $qty    = post_float('loss_qty');
        $reason = post('loss_reason');
        $note   = post('loss_note');
        $free   = (float) $batch['qty_kg'] - (float) $batch['reserved_kg'];
        if (!$qty || $qty <= 0) {
            $errors[] = 'Enter a loss quantity greater than zero.';
        } elseif ($qty > $free) {
            $errors[] = 'Only ' . fmt_num($free) . ' kg is free to write off (reserved stock is excluded).';
        } elseif (!in_array($reason, ['damaged', 'expired', 'humidity', 'other'], true)) {
            $errors[] = 'Choose a loss reason.';
        } else {
            tx();
            insert_row('losses', [
                'batch_id' => $batch['id'], 'qty_kg' => $qty, 'reason' => $reason,
                'note' => $note, 'reported_by' => current_user()['id'],
            ]);
            $newQty = (float) $batch['qty_kg'] - $qty;
            update_row('batches', $batch['id'], [
                'qty_kg' => $newQty,
                'status' => $newQty <= 0 ? 'depleted' : ($batch['status'] === 'depleted' ? 'available' : $batch['status']),
            ]);
            insert_row('inventory_movements', [
                'batch_id' => $batch['id'], 'movement_type' => 'loss', 'qty_kg' => -$qty,
                'ref_type' => 'loss', 'ref_id' => db()->lastInsertId(),
                'note' => ucfirst($reason) . ' loss' . ($note !== '' ? ': ' . $note : ''),
                'user_id' => current_user()['id'],
            ]);
            audit('loss', 'batch', $batch['id'], 'Wrote off ' . fmt_num($qty) . ' kg of ' . $batch['batch_no'] . ' (' . $reason . ')');
            db()->commit();
            flash('success', 'Loss recorded: ' . fmt_num($qty) . ' kg deducted from ' . e($batch['batch_no']) . '.');
            redirect(url('batch_form', ['id' => $batch['id']]));
        }
    }

    // ------------------------------------------------------------- save
    if ($action === 'save') {
        $productId = post_int('product_id');
        $binId     = post_int('bin_id');
        $unit      = post('qty_unit') === 'jin' ? 'jin' : 'kg';
        $qty       = input_qty_kg('qty_input', $unit);
        $data = [
            'batch_no'        => strtoupper(post('batch_no')),
            'product_id'      => $productId,
            'supplier_id'     => post_int('supplier_id') ?: null,
            'origin'          => post('origin') ?: null,
            'production_year' => post_int('production_year') ?: null,
            'inbound_date'    => post('inbound_date'),
            'expiry_date'     => post('expiry_date') ?: null,
            'unit_cost'       => post_float('unit_cost', 0),
            'bin_id'          => $binId ?: null,
            'notes'           => post('notes') ?: null,
        ];
        if ($data['batch_no'] === '') { $errors[] = 'Batch number is required.'; }
        if (!$productId)              { $errors[] = 'Select a product.'; }
        if ($qty === null || $qty <= 0) { $errors[] = 'Quantity must be greater than zero.'; }
        if (!$data['inbound_date'])   { $errors[] = 'Inbound date is required.'; }
        if ($data['expiry_date'] && $data['inbound_date'] && $data['expiry_date'] < $data['inbound_date']) {
            $errors[] = 'Expiry date cannot be before the inbound date.';
        }
        if ($editId && $batch && $qty !== null && $qty < (float) $batch['reserved_kg']) {
            $errors[] = 'Quantity cannot be lower than the ' . fmt_num($batch['reserved_kg'])
                . ' kg already reserved for open orders. Release or cancel those allocations first.';
        }
        if ($data['unit_cost'] < 0) {
            $errors[] = 'Unit cost cannot be negative.';
        }
        if (val('SELECT id FROM batches WHERE batch_no = ? AND id <> ?', [$data['batch_no'], $editId])) {
            $errors[] = 'Batch number ' . $data['batch_no'] . ' is already used.';
        }
        if ($binId) {
            $bin = one('SELECT * FROM bins WHERE id = ?', [$binId]);
            if ($bin && $bin['is_isolated'] && !$editId) {
                $errors[] = 'Bin ' . $bin['code'] . ' is isolated because of a humidity alert. Choose another bin.';
            }
        }

        if (!$errors) {
            tx();
            if ($editId && $batch) {
                $delta   = $qty - (float) $batch['qty_kg'];
                $status  = post('status');
                if (!in_array($status, ['available', 'isolated', 'quarantine'], true)) {
                    $status = $batch['status'];
                }
                if ($data['bin_id']) {
                    $bin = one('SELECT is_isolated FROM bins WHERE id = ?', [$data['bin_id']]);
                    if ($bin && (int) $bin['is_isolated'] === 1) {
                        $status = 'isolated';
                    }
                }
                $update = $data + ['qty_kg' => $qty, 'status' => $qty <= 0 ? 'depleted' : $status];
                update_row('batches', $editId, $update);
                if (abs($delta) > 0.0001) {
                    insert_row('inventory_movements', [
                        'batch_id' => $editId, 'movement_type' => 'adjustment', 'qty_kg' => $delta,
                        'ref_type' => 'batch', 'ref_id' => $editId,
                        'note' => 'Stock adjustment from ' . fmt_num($batch['qty_kg']) . ' kg to ' . fmt_num($qty) . ' kg',
                        'user_id' => current_user()['id'],
                    ]);
                }
                audit('update', 'batch', $editId, 'Updated batch ' . $data['batch_no'] . ' (qty ' . fmt_num($qty) . ' kg)');
                $msg = 'Batch <strong>' . e($data['batch_no']) . '</strong> updated.';
            } else {
                $status = 'available';
                if ($data['bin_id']) {
                    $bin = one('SELECT is_isolated FROM bins WHERE id = ?', [$data['bin_id']]);
                    if ($bin && (int) $bin['is_isolated'] === 1) {
                        $status = 'isolated';
                    }
                }
                $newId = insert_row('batches', $data + [
                    'qty_received_kg' => $qty, 'qty_kg' => $qty, 'status' => $status,
                    'created_by' => current_user()['id'],
                ]);
                insert_row('inventory_movements', [
                    'batch_id' => $newId, 'movement_type' => 'inbound', 'qty_kg' => $qty,
                    'ref_type' => 'batch', 'ref_id' => $newId,
                    'note' => 'Inbound receipt recorded at bin ' . ($data['bin_id'] ? 'assigned' : 'unassigned'),
                    'user_id' => current_user()['id'],
                ]);
                audit('create', 'batch', $newId, 'Inbound ' . fmt_num($qty) . ' kg as ' . $data['batch_no']);
                $msg = 'Inbound batch <strong>' . e($data['batch_no']) . '</strong> created with ' . fmt_num($qty) . ' kg.';
            }
            db()->commit();
            flash('success', $msg);
            redirect(url('batches'));
        }
    }
}

$isNew   = !$batch;
$v       = fn($key, $default = '') => $_POST[$key] ?? ($batch[$key] ?? $default);
$nextNo  = 'B-' . date('ym') . '-' . str_pad((string) ((int) val('SELECT COALESCE(MAX(id),0) FROM batches') + 1), 3, '0', STR_PAD_LEFT);
$movements = $batch ? all('SELECT m.*, u.full_name FROM inventory_movements m
        LEFT JOIN users u ON u.id = m.user_id WHERE m.batch_id = ? ORDER BY m.created_at DESC, m.id DESC', [$batch['id']]) : [];
?>
<div class="page-head">
  <div>
    <h1><?= $isNew ? 'Record inbound batch' : 'Batch ' . e($batch['batch_no']) ?></h1>
    <p><?= $isNew
      ? 'Capture the consignment, its shelf life and its bin location. Quantity can be entered in kg or catty (jin).'
      : e($batch['product_name']) . ' · ' . e($batch['sku']) . ' · received ' . fmt_date($batch['inbound_date']) ?></p>
  </div>
  <a class="ms-auto btn btn-outline-secondary" href="<?= e(url('batches')) ?>">Back to batches</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-xl-8">
    <form method="post" class="card border-0 shadow-sm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <div class="card-header"><i class="bi bi-box"></i> Batch details</div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-5">
            <label class="form-label">Batch number</label>
            <input class="form-control mono" name="batch_no" required maxlength="40"
                   value="<?= e($v('batch_no', $isNew ? $nextNo : '')) ?>">
          </div>
          <div class="col-md-7">
            <label class="form-label">Product</label>
            <select class="form-select" name="product_id" required>
              <option value="">— select product —</option>
              <?php foreach ($products as $p): ?>
                <option value="<?= (int) $p['id'] ?>" data-cost="<?= fmt_num($p['unit_cost'], 2) ?>"
                  <?= (int) $v('product_id') === (int) $p['id'] ? 'selected' : '' ?>>
                  <?= e($p['name']) ?> (<?= e($p['sku']) ?>) · <?= e($p['sales_unit']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Supplier</label>
            <select class="form-select" name="supplier_id">
              <option value="">— not recorded —</option>
              <?php foreach ($suppliers as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= (int) $v('supplier_id') === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Origin</label>
            <input class="form-control" name="origin" maxlength="60" value="<?= e($v('origin')) ?>" placeholder="Thailand">
          </div>
          <div class="col-md-3">
            <label class="form-label">Production year</label>
            <input class="form-control" name="production_year" type="number" min="1990" max="2100"
                   value="<?= e($v('production_year', date('Y'))) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Inbound date</label>
            <input class="form-control" name="inbound_date" type="date" required value="<?= e($v('inbound_date', date('Y-m-d'))) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Expiry date</label>
            <input class="form-control" name="expiry_date" type="date" value="<?= e($v('expiry_date')) ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label">Bin location</label>
            <select class="form-select" name="bin_id">
              <option value="">— unassigned —</option>
              <?php foreach ($bins as $b): ?>
                <option value="<?= (int) $b['id'] ?>" <?= (int) $v('bin_id') === (int) $b['id'] ? 'selected' : '' ?>>
                  <?= e($b['code']) ?> · <?= e($b['zone_code']) ?><?= $b['is_isolated'] ? ' (ISOLATED)' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-md-5" data-unit-converter>
            <label class="form-label"><?= $isNew ? 'Quantity received' : 'Quantity on hand' ?></label>
            <div class="input-group">
              <input class="form-control" name="qty_input" type="number" step="0.001" min="0" required
                     value="<?= e($v('qty_input', $isNew ? '' : fmt_num($batch['qty_kg']))) ?>">
              <select class="form-select" name="qty_unit" style="max-width:110px">
                <option value="kg"  <?= $v('qty_unit', 'kg') === 'kg' ? 'selected' : '' ?>>kg</option>
                <option value="jin" <?= $v('qty_unit', 'kg') === 'jin' ? 'selected' : '' ?>>jin (斤)</option>
              </select>
            </div>
            <div class="unit-hint mt-1" data-converted></div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Status</label>
            <?php if ($isNew): ?>
              <input class="form-control" value="Available (or Isolated if the bin is under alert)" disabled>
            <?php else: ?>
              <select class="form-select" name="status">
                <?php foreach (['available', 'isolated', 'quarantine'] as $s): ?>
                  <option value="<?= $s ?>" <?= $v('status') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
                <?php if (in_array($batch['status'], ['depleted', 'scrapped'], true)): ?>
                  <option value="<?= e($batch['status']) ?>" selected><?= ucfirst($batch['status']) ?></option>
                <?php endif; ?>
              </select>
              <div class="unit-hint">Picking is suspended while a batch is isolated or quarantined.</div>
            <?php endif; ?>
          </div>
          <div class="col-md-3">
            <label class="form-label">Reserved</label>
            <input class="form-control" value="<?= fmt_num($batch['reserved_kg'] ?? 0) ?> kg" disabled>
            <div class="unit-hint">Allocated to open orders; quantity cannot drop below this.</div>
          </div>
          <div class="col-md-3">
            <label class="form-label">Unit cost (HK$/kg)</label>
            <input class="form-control" name="unit_cost" type="number" step="0.01" min="0" id="costInput"
                   value="<?= e($v('unit_cost', $isNew ? '' : fmt_num($batch['unit_cost'], 2))) ?>">
            <div class="unit-hint">Used by finance for stock value and loss value.</div>
          </div>
          <div class="col-12">
            <label class="form-label">Notes</label>
            <input class="form-control" name="notes" maxlength="190" value="<?= e($v('notes')) ?>" placeholder="Handling instructions, QC remarks…">
          </div>
        </div>
      </div>
      <div class="card-footer bg-white d-flex gap-2">
        <button class="btn btn-accent"><?= $isNew ? 'Save inbound batch' : 'Save changes' ?></button>
        <a class="btn btn-light" href="<?= e(url('batches')) ?>">Cancel</a>
      </div>
    </form>
  </div>

  <div class="col-xl-4">
    <?php if (!$isNew): ?>
      <div class="card border-0 shadow-sm mb-3">
        <div class="card-header"><i class="bi bi-clipboard-x text-danger"></i> Write off stock</div>
        <form method="post" class="card-body" data-confirm="Deduct this quantity from the batch? This is logged as a loss.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="loss">
          <div class="mb-2">
            <label class="form-label">Quantity to write off (kg)</label>
            <input class="form-control" name="loss_qty" type="number" step="0.001" min="0.001" required>
            <div class="unit-hint">Free to write off: <?= fmt_num((float) $batch['qty_kg'] - (float) $batch['reserved_kg']) ?> kg</div>
          </div>
          <div class="mb-2">
            <label class="form-label">Reason</label>
            <select class="form-select" name="loss_reason">
              <option value="damaged">Damaged</option>
              <option value="expired">Expired</option>
              <option value="humidity">Humidity / mould</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Note</label>
            <input class="form-control" name="loss_note" maxlength="255">
          </div>
          <button class="btn btn-outline-danger w-100">Record loss</button>
        </form>
      </div>

      <div class="card border-0 shadow-sm">
        <div class="card-header"><i class="bi bi-clock-history"></i> Movement history</div>
        <div class="card-body">
          <ul class="timeline">
            <?php foreach ($movements as $m): ?>
              <li>
                <div class="d-flex">
                  <span class="fw-semibold text-capitalize"><?= e(str_replace('_', ' ', $m['movement_type'])) ?></span>
                  <span class="ms-auto mono <?= $m['qty_kg'] < 0 ? 'text-danger' : 'text-success' ?>">
                    <?= ($m['qty_kg'] > 0 ? '+' : '') . fmt_num($m['qty_kg']) ?> kg</span>
                </div>
                <div class="tiny muted"><?= fmt_dt($m['created_at']) ?> · <?= e($m['full_name'] ?? 'system') ?>
                  <?php if ($m['note']): ?><br><?= e($m['note']) ?><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
            <?php if (!$movements): ?><li class="empty">No movement yet.</li><?php endif; ?>
          </ul>
        </div>
      </div>
    <?php else: ?>
      <div class="card border-0 shadow-sm">
        <div class="card-body">
          <div class="section-title mb-2">Inbound checklist</div>
          <ul class="small muted mb-0 ps-3">
            <li>Check the delivery note against the quantity received.</li>
            <li>Record the production year and origin for traceability.</li>
            <li>Enter the expiry date exactly as printed on the package.</li>
            <li>Bind the batch to a bin; isolated bins are rejected.</li>
            <li>Quantities may be typed in catty (jin); the system stores kg.</li>
          </ul>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
(function () {
  const product = document.querySelector('select[name="product_id"]');
  const cost = document.getElementById('costInput');
  if (!product || !cost) return;
  product.addEventListener('change', function () {
    if (cost.value !== '') return;
    const opt = product.selectedOptions[0];
    if (opt && opt.dataset.cost) cost.value = opt.dataset.cost;
  });
})();
</script>
