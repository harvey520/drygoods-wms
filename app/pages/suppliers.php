<?php
require_perm('supplier.view');
$manage = can('supplier.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$manage) { http_response_code(403); exit('Not allowed.'); }
    check_csrf();
    $action = post('action');
    $id     = post_int('id');

    if ($action === 'delete' && $id) {
        $used = (int) val('SELECT COUNT(*) FROM batches WHERE supplier_id = ?', [$id], 0);
        if ($used) {
            flash('warning', 'This supplier is linked to ' . $used . ' batch(es) and cannot be deleted.');
        } else {
            q('DELETE FROM suppliers WHERE id = ?', [$id]);
            audit('delete', 'supplier', $id, 'Deleted supplier #' . $id);
            flash('success', 'Supplier deleted.');
        }
        redirect(url('suppliers'));
    }

    if ($action === 'save') {
        $data = [
            'name' => post('name'), 'contact_person' => post('contact_person') ?: null,
            'phone' => post('phone') ?: null, 'email' => post('email') ?: null,
            'address' => post('address') ?: null, 'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($data['name'] === '') {
            flash('danger', 'Supplier name is required.');
            redirect(url('suppliers', ['id' => $id ?: null, 'new' => $id ? null : 1]));
        }
        if ($id) {
            update_row('suppliers', $id, $data);
            audit('update', 'supplier', $id, 'Updated supplier ' . $data['name']);
            flash('success', 'Supplier updated.');
        } else {
            $id = insert_row('suppliers', $data);
            audit('create', 'supplier', $id, 'Created supplier ' . $data['name']);
            flash('success', 'Supplier created.');
        }
        redirect(url('suppliers'));
    }
}

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$showForm = $editId || isset($_GET['new']);
$row = $editId ? one('SELECT * FROM suppliers WHERE id = ?', [$editId]) : null;

if ($showForm):
    $v = fn($k, $d = '') => e($_POST[$k] ?? ($row[$k] ?? $d));
?>
<div class="page-head">
  <div><h1><?= $row ? 'Edit supplier' : 'New supplier' ?></h1>
    <p>Suppliers are referenced by inbound batches so each consignment can be traced back to its source.</p></div>
  <a class="ms-auto btn btn-outline-secondary" href="<?= e(url('suppliers')) ?>">Back</a>
</div>
<form method="post" class="card border-0 shadow-sm">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int) $editId ?>">
  <div class="card-body">
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label">Company name</label>
        <input class="form-control" name="name" required maxlength="100" value="<?= $v('name') ?>"></div>
      <div class="col-md-6"><label class="form-label">Contact person</label>
        <input class="form-control" name="contact_person" maxlength="60" value="<?= $v('contact_person') ?>"></div>
      <div class="col-md-4"><label class="form-label">Phone</label>
        <input class="form-control" name="phone" maxlength="30" value="<?= $v('phone') ?>"></div>
      <div class="col-md-4"><label class="form-label">Email</label>
        <input class="form-control" type="email" name="email" maxlength="120" value="<?= $v('email') ?>"></div>
      <div class="col-md-4"><label class="form-label">Address</label>
        <input class="form-control" name="address" maxlength="190" value="<?= $v('address') ?>"></div>
      <div class="col-12"><div class="form-check">
        <input class="form-check-input" type="checkbox" name="is_active" id="sa" <?= $v('is_active', '1') === '1' || $v('is_active') === 'on' ? 'checked' : '' ?>>
        <label class="form-check-label" for="sa">Active supplier</label>
      </div></div>
    </div>
  </div>
  <div class="card-footer bg-white"><button class="btn btn-accent"><?= $row ? 'Save changes' : 'Create supplier' ?></button></div>
</form>
<?php
    return;
endif;

$search = trim($_GET['q'] ?? '');
$where  = $search !== '' ? ' WHERE s.name LIKE ? OR s.contact_person LIKE ?' : '';
$params = $search !== '' ? ['%' . $search . '%', '%' . $search . '%'] : [];
$rows = all('SELECT s.*, COUNT(b.id) AS batches,
        (SELECT COUNT(*) FROM supplier_receipts sr WHERE sr.supplier_id = s.id) AS receipts,
        (SELECT MAX(sr.received_date) FROM supplier_receipts sr WHERE sr.supplier_id = s.id) AS last_receipt
    FROM suppliers s LEFT JOIN batches b ON b.supplier_id = s.id' . $where . ' GROUP BY s.id ORDER BY s.name', $params);
?>
<div class="page-head">
  <div><h1>Suppliers</h1><p>Supplier master list and the last acceptance receipt recorded for each supplier.</p></div>
  <?php if ($manage): ?><a class="ms-auto btn btn-accent" href="<?= e(url('suppliers', ['new' => 1])) ?>"><i class="bi bi-plus-lg"></i> New supplier</a><?php endif; ?>
</div>

<form class="row g-2 mb-3 no-print" method="get">
  <input type="hidden" name="p" value="suppliers">
  <div class="col-sm-5 col-lg-4"><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Supplier or contact"></div>
  <div class="col-auto"><button class="btn btn-outline-dark">Search</button></div>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>Supplier</th><th>Contact</th><th>Phone</th><th>Batches</th><th>Receipts</th><th>Last receipt</th><th>State</th><th class="no-print"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="fw-semibold"><?= e($r['name']) ?></div><div class="tiny muted"><?= e($r['address'] ?? '') ?></div></td>
          <td class="tiny"><?= e($r['contact_person'] ?? '—') ?><div class="muted"><?= e($r['email'] ?? '') ?></div></td>
          <td class="tiny"><?= e($r['phone'] ?? '—') ?></td>
          <td class="tiny"><?= (int) $r['batches'] ?></td>
          <td class="tiny"><?= (int) $r['receipts'] ?></td>
          <td class="tiny"><?= fmt_date($r['last_receipt']) ?></td>
          <td><?= $r['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
          <td class="text-end no-print">
            <?php if ($manage): ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('suppliers', ['id' => $r['id']])) ?>">Edit</a>
              <form method="post" class="d-inline" data-confirm="Delete <?= e($r['name']) ?>?">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Delete</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">No supplier found.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
