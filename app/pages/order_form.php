<?php
require_perm('order.manage');
require_once __DIR__ . '/../stock.php';

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$order  = $editId ? one('SELECT * FROM orders WHERE id = ?', [$editId]) : null;
if ($editId && !$order) {
    flash('danger', 'Order not found.');
    redirect(url('orders'));
}
if ($order && !in_array($order['status'], ['draft', 'confirmed'], true)) {
    flash('warning', 'An order that has been allocated can no longer be edited.');
    redirect(url('order_view', ['id' => $order['id']]));
}

$products = all('SELECT * FROM products WHERE is_active = 1 ORDER BY name');
$available = [];
foreach ($products as $p) {
    $available[$p['id']] = available_kg((int) $p['id']);
}
$items = $order ? all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [$order['id']]) : [];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $data = [
        'customer_name' => post('customer_name'),
        'customer_type' => post('customer_type') === 'wholesale' ? 'wholesale' : 'retail',
        'order_date'    => post('order_date'),
        'is_preorder'   => isset($_POST['is_preorder']) ? 1 : 0,
        'notes'         => post('notes') ?: null,
        'status'        => post('status') === 'confirmed' ? 'confirmed' : 'draft',
    ];
    if ($data['customer_name'] === '') { $errors[] = 'Customer name is required.'; }
    if (!$data['order_date']) { $errors[] = 'Order date is required.'; }

    $lines = [];
    $prods = $_POST['prod'] ?? [];
    foreach ($prods as $i => $pid) {
        $pid = (int) $pid;
        $qty = post_float('qty_' . $i);
        $unit = ($_POST['unit_' . $i] ?? 'kg') === 'jin' ? 'jin' : 'kg';
        $price = post_float('price_' . $i, 0);
        if (!$pid || $qty === null || $qty <= 0) {
            continue;
        }
        $kg = $unit === 'jin' ? jin_to_kg($qty) : $qty;
        $lines[] = ['product_id' => $pid, 'qty_kg' => round($kg, 3), 'unit_price' => $price, 'unit' => $unit, 'entered' => $qty];
    }
    if (!$lines) { $errors[] = 'Add at least one order line with a product and quantity.'; }

    if (!$errors) {
        tx();
        $orderData = $data;
        if ($editId) {
            update_row('orders', $editId, $orderData);
            q('DELETE FROM order_items WHERE order_id = ?', [$editId]);
            $orderId = $editId;
            audit('update', 'order', $orderId, 'Updated order ' . $order['order_no']);
            $msg = 'Order ' . $order['order_no'] . ' updated.';
        } else {
            $orderData['order_no']  = next_no('orders', 'order_no', 'SO');
            $orderData['created_by'] = current_user()['id'];
            $orderId = insert_row('orders', $orderData);
            audit('create', 'order', $orderId, 'Created order ' . $orderData['order_no'] . ' for ' . $data['customer_name']);
            $msg = 'Order ' . $orderData['order_no'] . ' created.';
        }
        foreach ($lines as $l) {
            insert_row('order_items', [
                'order_id' => $orderId, 'product_id' => $l['product_id'], 'qty_kg' => $l['qty_kg'],
                'unit_price' => $l['unit_price'], 'line_note' => $l['unit'] === 'jin' ? ('Entered as ' . fmt_num($l['entered'], 2) . ' jin') : null,
            ]);
        }
        db()->commit();
        flash('success', $msg . ' Lines: ' . count($lines) . '.');
        redirect(url('order_view', ['id' => $orderId]));
    }
}

$lines = $items ?: [];
?>
<div class="page-head">
  <div>
    <h1><?= $order ? 'Edit order ' . e($order['order_no']) : 'New customer order' ?></h1>
    <p>Enter the order lines in kilograms or catty (jin). Confirming the order makes it ready for FEFO allocation.</p>
  </div>
  <a class="ms-auto btn btn-outline-secondary" href="<?= e($order ? url('order_view', ['id' => $order['id']]) : url('orders')) ?>">Cancel</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div>
<?php endif; ?>

<form method="post" class="card border-0 shadow-sm">
  <?= csrf_field() ?>
  <div class="card-body">
    <div class="row g-3 mb-3">
      <div class="col-md-5">
        <label class="form-label">Customer name</label>
        <input class="form-control" name="customer_name" required maxlength="100"
               value="<?= e($_POST['customer_name'] ?? $order['customer_name'] ?? '') ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Channel</label>
        <select class="form-select" name="customer_type">
          <?php $ct = $_POST['customer_type'] ?? $order['customer_type'] ?? 'retail'; ?>
          <option value="retail" <?= $ct === 'retail' ? 'selected' : '' ?>>Retail</option>
          <option value="wholesale" <?= $ct === 'wholesale' ? 'selected' : '' ?>>Wholesale</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Order date</label>
        <input class="form-control" type="date" name="order_date" required
               value="<?= e($_POST['order_date'] ?? $order['order_date'] ?? date('Y-m-d')) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Status</label>
        <select class="form-select" name="status">
          <?php $st = $_POST['status'] ?? $order['status'] ?? 'draft'; ?>
          <option value="draft" <?= $st === 'draft' ? 'selected' : '' ?>>Draft</option>
          <option value="confirmed" <?= $st === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
        </select>
      </div>
      <div class="col-md-7">
        <label class="form-label">Notes</label>
        <input class="form-control" name="notes" maxlength="255" value="<?= e($_POST['notes'] ?? $order['notes'] ?? '') ?>">
      </div>
      <div class="col-md-5 d-flex align-items-end">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_preorder" id="pre" <?= ($_POST['is_preorder'] ?? $order['is_preorder'] ?? 0) ? 'checked' : '' ?>>
          <label class="form-check-label" for="pre">Seasonal pre-order (allocate when stock arrives)</label>
        </div>
      </div>
    </div>

    <div class="d-flex align-items-center mb-2">
      <div class="section-title">Order lines</div>
      <button type="button" class="btn btn-sm btn-outline-dark ms-auto" id="addLine"><i class="bi bi-plus-lg"></i> Add line</button>
    </div>
    <div class="table-responsive">
      <table class="table align-middle" id="lineTable">
        <thead><tr><th style="min-width:260px">Product</th><th style="width:150px">Quantity</th>
          <th style="width:120px">Unit</th><th style="width:150px">Unit price (HK$)</th><th style="width:150px">Line total</th><th></th></tr></thead>
        <tbody>
        <?php
        $rows = max(3, count($lines) + 1);
        for ($i = 0; $i < $rows; $i++):
            $l = $lines[$i] ?? null;
            $pid = $l['product_id'] ?? '';
            $jin = $l && $l['line_note'] && strpos($l['line_note'], 'jin') !== false;
            $qty = $l ? ($jin ? kg_to_jin((float) $l['qty_kg']) : (float) $l['qty_kg']) : '';
        ?>
          <tr>
            <td>
              <select class="form-select form-select-sm" name="prod[<?= $i ?>]">
                <option value="">— select product —</option>
                <?php foreach ($products as $p): ?>
                  <option value="<?= (int) $p['id'] ?>" data-avail="<?= (float) $available[$p['id']] ?>" <?= (int) $pid === (int) $p['id'] ? 'selected' : '' ?>>
                    <?= e($p['name']) ?> — <?= e($p['sku']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </td>
            <td><input class="form-control form-control-sm qty" type="number" step="0.001" min="0" name="qty_<?= $i ?>" value="<?= $qty !== '' ? e(fmt_num($qty)) : '' ?>"></td>
            <td>
              <select class="form-select form-select-sm" name="unit_<?= $i ?>">
                <option value="kg" <?= $jin ? '' : 'selected' ?>>kg</option>
                <option value="jin" <?= $jin ? 'selected' : '' ?>>jin (斤)</option>
              </select>
            </td>
            <td><input class="form-control form-control-sm price" type="number" step="0.01" min="0" name="price_<?= $i ?>" value="<?= $l ? e(fmt_num($l['unit_price'], 2)) : '' ?>"></td>
            <td class="line-total tiny">—</td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger remove-line">&times;</button></td>
          </tr>
        <?php endfor; ?>
        </tbody>
        <tfoot>
          <tr><th colspan="4" class="text-end">Estimated value</th><th id="grandTotal">HK$0.00</th><th></th></tr>
        </tfoot>
      </table>
    </div>
    <div class="unit-hint">Available stock is checked during allocation, not while typing. Quantities in jin are converted at 1 jin = 0.6048 kg.</div>
  </div>
  <div class="card-footer bg-white d-flex gap-2">
    <button class="btn btn-accent"><?= $order ? 'Save order' : 'Create order' ?></button>
    <a class="btn btn-light" href="<?= e(url('orders')) ?>">Back to list</a>
  </div>
</form>

<script>
const KG_PER_JIN = 0.60478982;
const tbody = document.querySelector('#lineTable tbody');

function recalc() {
  let grand = 0;
  tbody.querySelectorAll('tr').forEach(function (tr) {
    const qty = parseFloat(tr.querySelector('.qty').value || '0');
    const price = parseFloat(tr.querySelector('.price').value || '0');
    const unit = tr.querySelector('select[name^="unit_"]').value;
    const kg = unit === 'jin' ? qty * KG_PER_JIN : qty;
    const total = kg * price;
    tr.querySelector('.line-total').textContent = total ? 'HK$' + total.toFixed(2) : '—';
    grand += total;
  });
  document.getElementById('grandTotal').textContent = 'HK$' + grand.toFixed(2);
}

let next = <?= $rows ?>;
document.getElementById('addLine').addEventListener('click', function () {
  const first = tbody.querySelector('tr');
  const row = first.cloneNode(true);
  row.querySelectorAll('select, input').forEach(function (el) {
    const name = el.getAttribute('name');
    if (name) el.setAttribute('name', name.replace(/\d+/, next));
    if (el.tagName === 'INPUT') el.value = '';
    else el.selectedIndex = 0;
  });
  row.querySelector('.line-total').textContent = '—';
  tbody.appendChild(row);
  next++;
  bind(row);
});
tbody.addEventListener('input', recalc);
tbody.addEventListener('change', recalc);
tbody.addEventListener('click', function (ev) {
  if (ev.target.classList.contains('remove-line')) {
    if (tbody.querySelectorAll('tr').length > 1) { ev.target.closest('tr').remove(); recalc(); }
  }
});
function bind() { recalc(); }
recalc();
</script>
