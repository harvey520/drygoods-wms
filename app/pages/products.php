<?php
require_perm('product.view');
require_once __DIR__ . '/../stock.php';
$manage = can('product.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$manage) {
        http_response_code(403);
        exit('Not allowed.');
    }
    check_csrf();
    $action = post('action');
    $id     = post_int('id');

    if ($action === 'delete' && $id) {
        $used = (int) val('SELECT COUNT(*) FROM batches WHERE product_id = ?', [$id], 0);
        if ($used) {
            flash('warning', 'This product has ' . $used . ' batch record(s) and cannot be deleted. Set it to inactive instead.');
        } else {
            q('DELETE FROM products WHERE id = ?', [$id]);
            audit('delete', 'product', $id, 'Deleted product #' . $id);
            flash('success', 'Product deleted.');
        }
        redirect(url('products'));
    }

    if ($action === 'save') {
        $data = [
            'sku'              => strtoupper(post('sku')),
            'name'             => post('name'),
            'category'         => post('category'),
            'sales_unit'       => post('sales_unit') === 'jin' ? 'jin' : 'kg',
            'reorder_level_kg' => post_float('reorder_level_kg', 0),
            'unit_cost'        => post_float('unit_cost', 0),
            'is_active'        => isset($_POST['is_active']) ? 1 : 0,
        ];
        $errors = [];
        if ($data['sku'] === '')  { $errors[] = 'SKU is required.'; }
        if ($data['name'] === '') { $errors[] = 'Product name is required.'; }
        if (!in_array($data['category'], PRODUCT_CATEGORIES, true)) { $errors[] = 'Choose a valid category.'; }
        if ($data['unit_cost'] < 0) { $errors[] = 'Unit cost cannot be negative.'; }
        $dup = val('SELECT id FROM products WHERE sku = ? AND id <> ?', [$data['sku'], $id ?: 0]);
        if ($dup) { $errors[] = 'SKU ' . $data['sku'] . ' already exists.'; }

        if (!$errors) {
            if ($id) {
                update_row('products', $id, $data);
                audit('update', 'product', $id, 'Updated product ' . $data['sku']);
                flash('success', 'Product <strong>' . e($data['name']) . '</strong> updated.');
            } else {
                $id = insert_row('products', $data);
                audit('create', 'product', $id, 'Created product ' . $data['sku']);
                flash('success', 'Product <strong>' . e($data['name']) . '</strong> created.');
            }
            redirect(url('products'));
        }
        $_SESSION['form_errors'] = $errors;
        redirect(url('products', ['id' => $id ?: null, 'new' => $id ? null : 1]));
    }
}

$errors    = $_SESSION['form_errors'] ?? [];
unset($_SESSION['form_errors']);
$editId    = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$showForm  = $editId || isset($_GET['new']);
$row       = $editId ? one('SELECT * FROM products WHERE id = ?', [$editId]) : null;
if ($showForm):
    $v = fn($k, $d = '') => e($_POST[$k] ?? ($row[$k] ?? $d));
?>
<div class="page-head">
  <div>
    <h1><?= $row ? 'Edit product' : 'New product' ?></h1>
    <p>Products define the reorder point and the unit used by warehouse staff when recording quantities.</p>
  </div>
  <a class="ms-auto btn btn-outline-secondary" href="<?= e(url('products')) ?>">Back to list</a>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div>
<?php endif; ?>

<form method="post" class="card border-0 shadow-sm">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int) $editId ?>">
  <div class="card-body">
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">SKU</label>
        <input class="form-control mono" name="sku" required maxlength="30" value="<?= $v('sku') ?>" placeholder="P-RICE-003">
      </div>
      <div class="col-md-8">
        <label class="form-label">Product name</label>
        <input class="form-control" name="name" required maxlength="100" value="<?= $v('name') ?>">
      </div>
      <div class="col-md-4">
        <label class="form-label">Category</label>
        <select class="form-select" name="category">
          <?php foreach (PRODUCT_CATEGORIES as $c): ?>
            <option value="<?= e($c) ?>" <?= $v('category', 'Rice') === e($c) ? 'selected' : '' ?>><?= e($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label">Order unit for staff</label>
        <select class="form-select" name="sales_unit">
          <option value="kg"  <?= $v('sales_unit', 'kg') === 'kg' ? 'selected' : '' ?>>Kilogram (kg)</option>
          <option value="jin" <?= $v('sales_unit', 'kg') === 'jin' ? 'selected' : '' ?>>Catty / jin (斤)</option>
        </select>
        <div class="unit-hint">Stock is always stored in kg; the chosen unit is offered as the default entry unit.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label">Reorder level (kg)</label>
        <input class="form-control" name="reorder_level_kg" type="number" step="0.001" min="0" value="<?= $v('reorder_level_kg', '0') ?>">
        <div class="unit-hint">Low-stock alerts fire when pickable stock drops below this value.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label">Unit cost (HK$ per kg)</label>
        <input class="form-control" name="unit_cost" type="number" step="0.01" min="0" value="<?= $v('unit_cost', '0') ?>">
        <div class="unit-hint">Default cost copied into new batches; used for stock and loss value.</div>
      </div>
      <div class="col-12">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_active" id="is_active" <?= $v('is_active', '1') === '1' || $v('is_active') === 'on' ? 'checked' : '' ?>>
          <label class="form-check-label" for="is_active">Active product (available for inbound and ordering)</label>
        </div>
      </div>
    </div>
  </div>
  <div class="card-footer bg-white d-flex gap-2">
    <button class="btn btn-accent"><?= $row ? 'Save changes' : 'Create product' ?></button>
    <a class="btn btn-light" href="<?= e(url('products')) ?>">Cancel</a>
  </div>
</form>
<?php
    return;
endif;

// ------------------------------------------------------------------ list
$search   = trim($_GET['q'] ?? '');
$category = $_GET['category'] ?? '';
$where    = '1=1';
$params   = [];
if ($search !== '') {
    $where .= ' AND (p.name LIKE ? OR p.sku LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (in_array($category, PRODUCT_CATEGORIES, true)) {
    $where .= ' AND p.category = ?';
    $params[] = $category;
}
$total = (int) val('SELECT COUNT(*) FROM products p WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 12);
$rows = all('SELECT p.* FROM products p WHERE ' . $where . ' ORDER BY p.name LIMIT ' . (int) $offset . ', 12', $params);
?>
<div class="page-head page-hero page-hero--products">
  <div>
    <h1>Products</h1>
    <p>Master list of dry goods with their reorder points and the unit staff use when counting stock.</p>
  </div>
  <?php if ($manage): ?>
    <a class="ms-auto btn btn-accent" href="<?= e(url('products', ['new' => 1])) ?>"><i class="bi bi-plus-lg"></i> New product</a>
  <?php endif; ?>
</div>

<form class="row g-2 mb-3" method="get">
  <input type="hidden" name="p" value="products">
  <div class="col-sm-5 col-lg-4">
    <input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search name or SKU">
  </div>
  <div class="col-sm-4 col-lg-3">
    <select class="form-select" name="category" onchange="this.form.submit()">
      <option value="">All categories</option>
      <?php foreach (PRODUCT_CATEGORIES as $c): ?>
        <option <?= $category === $c ? 'selected' : '' ?>><?= e($c) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto"><button class="btn btn-outline-dark">Filter</button></div>
  <div class="col-auto ms-auto tiny muted align-self-center"><?= $total ?> product(s)</div>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>SKU</th><th>Product</th><th>Category</th><th class="text-end">Available</th>
            <th class="text-end">Stock value</th><th class="text-end">Reorder at</th><th>Status</th><th class="text-end no-print"></th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): $st = product_stock((int) $r['id']); $low = $st['free'] < (float) $r['reorder_level_kg']; ?>
        <tr>
          <td class="mono"><?= e($r['sku']) ?></td>
          <td>
            <div class="fw-semibold"><?= e($r['name']) ?></div>
            <div class="tiny muted">Default entry unit: <?= e($r['sales_unit']) ?> · <?= (int) $st['batches'] ?> batch(es)</div>
          </td>
          <td><span class="pill-soft"><?= e($r['category']) ?></span></td>
          <td class="text-end">
            <?= fmt_num($st['free']) ?> kg
            <div class="tiny muted">on hand <?= fmt_num($st['on_hand']) ?> · reserved <?= fmt_num($st['reserved']) ?>
              <?= $st['expired'] > 0 ? '· expired ' . fmt_num($st['expired']) : '' ?></div>
            <?php if ($st['isolated'] > 0): ?><div class="tiny text-warning"><?= e(t('isolated')) ?> <?= fmt_num($st['isolated']) ?> kg</div><?php endif; ?>
          </td>
          <td class="text-end tiny"><?= money($st['value']) ?></td>
          <td class="text-end"><?= fmt_num($r['reorder_level_kg']) ?> kg</td>
          <td>
            <?php if (!$r['is_active']): ?><span class="badge text-bg-secondary">Inactive</span>
            <?php elseif ($low): ?><span class="badge text-bg-warning">Low stock</span>
            <?php else: ?><span class="badge text-bg-success">In stock</span><?php endif; ?>
          </td>
          <td class="text-end no-print">
            <?php if ($manage): ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('products', ['id' => $r['id']])) ?>">Edit</a>
              <form method="post" class="d-inline" data-confirm="Delete <?= e($r['name']) ?>?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="empty"><i class="bi bi-tag"></i>No product matches this filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <div class="card-footer bg-white d-flex"><?= pager($page, $pages, ['q' => $search, 'category' => $category]) ?></div>
  <?php endif; ?>
</div>
