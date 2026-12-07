<?php
require_perm('user.manage');
require_once __DIR__ . '/../stock.php';

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');
    $id     = post_int('id');

    if ($action === 'save') {
        $data = [
            'full_name' => post('full_name'), 'role' => post('role'),
            'email' => post('email') ?: null, 'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $password = (string) ($_POST['password'] ?? '');
        $username = strtolower(post('username'));
        if ($data['full_name'] === '') { $errors[] = 'Full name is required.'; }
        $roleMap = role_perms();
        if (!isset($roleMap[$data['role']])) { $errors[] = 'Choose a valid role.'; }
        if (!$id) {
            if (!preg_match('/^[a-z0-9._-]{3,40}$/', $username)) { $errors[] = 'Username must be 3-40 characters (letters, digits, dot, dash, underscore).'; }
            if (strlen($password) < 8) { $errors[] = 'Password must be at least 8 characters.'; }
            if (val('SELECT id FROM users WHERE username = ?', [$username])) { $errors[] = 'That username already exists.'; }
        } elseif ($password !== '' && strlen($password) < 8) {
            $errors[] = 'The new password must be at least 8 characters.';
        }
        if ($id && $id === (int) current_user()['id'] && empty($data['is_active'])) {
            $errors[] = 'You cannot deactivate your own account.';
        }
        if (!$errors) {
            if ($id) {
                update_row('users', $id, $data);
                if ($password !== '') {
                    q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $id]);
                }
                audit('update', 'user', $id, 'Updated account ' . ($username ?: ('#' . $id)) . ' role ' . $data['role']);
                flash('success', 'Account updated.');
            } else {
                $id = insert_row('users', $data + [
                    'username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                audit('create', 'user', $id, 'Created account ' . $username . ' with role ' . $data['role']);
                flash('success', 'Account created.');
            }
            redirect(url('users'));
        }
    }

    if ($action === 'toggle' && $id) {
        if ($id === (int) current_user()['id']) {
            flash('warning', 'You cannot deactivate your own account.');
            redirect(url('users'));
        }
        $u = one('SELECT * FROM users WHERE id = ?', [$id]);
        if ($u) {
            update_row('users', $id, ['is_active' => $u['is_active'] ? 0 : 1]);
            audit('update', 'user', $id, ($u['is_active'] ? 'Deactivated' : 'Reactivated') . ' account ' . $u['username']);
            flash('success', 'Account ' . ($u['is_active'] ? 'deactivated' : 'reactivated') . '.');
        }
        redirect(url('users'));
    }
}

$editId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$showForm = $editId || isset($_GET['new']);
$row = $editId ? one('SELECT * FROM users WHERE id = ?', [$editId]) : null;
$totals = one('SELECT COUNT(*) c, SUM(is_active = 1) active FROM users');

if ($showForm):
    $v = fn($k, $d = '') => e($_POST[$k] ?? ($row[$k] ?? $d));
?>
<div class="page-head">
  <div><h1><?= $row ? 'Edit account' : 'New account' ?></h1>
    <p>Accounts are role based. The role decides which modules and actions the user can reach.</p></div>
  <a class="ms-auto btn btn-outline-secondary" href="<?= e(url('users')) ?>">Back</a>
</div>
<?php if ($errors): ?><div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $err) echo '<li>' . e($err) . '</li>'; ?></ul></div><?php endif; ?>
<form method="post" class="card border-0 shadow-sm">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="id" value="<?= (int) $editId ?>">
  <div class="card-body">
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Username</label>
        <input class="form-control" name="username" value="<?= $v('username') ?>" <?= $row ? 'readonly' : 'required' ?>>
      </div>
      <div class="col-md-4"><label class="form-label">Full name</label>
        <input class="form-control" name="full_name" required value="<?= $v('full_name') ?>"></div>
      <div class="col-md-4"><label class="form-label">Email</label>
        <input class="form-control" type="email" name="email" value="<?= $v('email') ?>"></div>
      <div class="col-md-5">
        <label class="form-label">Role</label>
        <select class="form-select" name="role">
          <?php foreach (role_perms() as $r => $perms): ?>
            <option value="<?= e($r) ?>" <?= $v('role', 'operator') === $r ? 'selected' : '' ?>><?= e(role_label($r)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-5">
        <label class="form-label"><?= $row ? 'Reset password (leave blank to keep)' : 'Password' ?></label>
        <input class="form-control" type="password" name="password" <?= $row ? '' : 'required' ?> autocomplete="new-password">
        <div class="unit-hint">At least 8 characters.</div>
      </div>
      <div class="col-md-2 d-flex align-items-end">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_active" id="act" <?= $v('is_active', '1') === '1' || $v('is_active') === 'on' ? 'checked' : '' ?>>
          <label class="form-check-label" for="act">Active</label>
        </div>
      </div>
    </div>
  </div>
  <div class="card-footer bg-white"><button class="btn btn-accent"><?= $row ? 'Save account' : 'Create account' ?></button></div>
</form>
<?php
    return;
endif;

$users = all('SELECT * FROM users ORDER BY role, username');
?>
<div class="page-head">
  <div><h1>Users &amp; roles</h1><p><?= (int) $totals['active'] ?> active of <?= (int) $totals['c'] ?> accounts. Administrators create, modify and deactivate accounts.</p></div>
  <a class="ms-auto btn btn-accent" href="<?= e(url('users', ['new' => 1])) ?>"><i class="bi bi-person-plus"></i> New account</a>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th>User</th><th>Role</th><th>Email</th><th>Last login</th><th>State</th><th class="no-print"></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><div class="fw-semibold"><?= e($u['full_name']) ?></div><div class="tiny mono muted"><?= e($u['username']) ?></div></td>
          <td class="tiny"><?= e(role_label($u['role'])) ?></td>
          <td class="tiny"><?= e($u['email'] ?? '—') ?></td>
          <td class="tiny"><?= fmt_dt($u['last_login']) ?></td>
          <td><?= $u['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
          <td class="text-end no-print">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('users', ['id' => $u['id']])) ?>">Edit</a>
            <?php if ((int) $u['id'] !== (int) current_user()['id']): ?>
              <form method="post" class="d-inline">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <button class="btn btn-sm btn-outline-warning"><?= $u['is_active'] ? 'Deactivate' : 'Reactivate' ?></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header"><i class="bi bi-shield-lock"></i> Permission matrix (role based access control)</div>
  <div class="table-responsive">
    <table class="table table-sm mb-0">
      <thead><tr><th>Permission</th>
        <?php foreach (['operator', 'supervisor', 'procurement', 'finance', 'compliance'] as $r): ?>
          <th class="text-center"><?= e(role_label($r)) ?></th>
        <?php endforeach; ?>
      </tr></thead>
      <tbody>
      <?php foreach (all_perms() as $perm): ?>
        <tr>
          <td class="mono tiny"><?= e($perm) ?></td>
          <?php foreach (['operator', 'supervisor', 'procurement', 'finance', 'compliance'] as $r): ?>
            <td class="text-center"><?= in_array($perm, role_perms()[$r], true) ? '<i class="bi bi-check2 text-success"></i>' : '<span class="text-secondary">—</span>' ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white tiny muted">The System Administrator role holds every permission.</div>
</div>
