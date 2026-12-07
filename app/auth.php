<?php
/**
 * Session, login and role based access control (RBAC).
 *
 * Roles follow the stakeholder analysis in the requirements document:
 * admin, operator, supervisor, finance, compliance, procurement.
 */

function all_perms(): array
{
    return [
        'dashboard.view',
        'product.view', 'product.manage',
        'batch.view', 'batch.manage',
        'bin.view', 'bin.manage',
        'order.view', 'order.manage',
        'picking.view', 'picking.execute',
        'delivery.view', 'delivery.manage',
        'return.view', 'return.qc',
        'loss.view', 'loss.manage',
        'humidity.view', 'humidity.manage',
        'supplier.view', 'supplier.manage',
        'audit.view',
        'report.view',
        'user.manage',
    ];
}

function role_perms(): array
{
    $operator = [
        'dashboard.view',
        'product.view',
        'batch.view', 'batch.manage',
        'bin.view',
        'order.view', 'order.manage',
        'picking.view', 'picking.execute',
        'delivery.view', 'delivery.manage',
        'return.view',
        'loss.view', 'loss.manage',
        'humidity.view',
        'supplier.view',
        'report.view',
    ];
    $supervisor = array_merge($operator, [
        'bin.manage', 'return.qc', 'humidity.manage', 'audit.view',
        'product.manage', 'order.manage', 'delivery.manage',
    ]);
    $finance = [
        'dashboard.view', 'product.view', 'batch.view', 'order.view',
        'delivery.view', 'loss.view', 'return.view', 'report.view',
    ];
    $compliance = [
        'dashboard.view', 'product.view', 'batch.view', 'order.view',
        'delivery.view', 'loss.view', 'return.view', 'humidity.view',
        'audit.view', 'report.view',
    ];
    $procurement = [
        'dashboard.view', 'product.view', 'batch.view', 'supplier.view',
        'supplier.manage', 'report.view', 'order.view',
    ];
    return [
        'admin'       => ['*'],
        'supervisor'  => array_values(array_unique($supervisor)),
        'operator'    => $operator,
        'finance'     => $finance,
        'compliance'  => $compliance,
        'procurement' => $procurement,
    ];
}

function role_label(string $role): string
{
    $label = [
        'admin' => 'System Administrator', 'operator' => 'Warehouse Operator',
        'supervisor' => 'Warehouse Supervisor', 'finance' => 'Finance Staff',
        'compliance' => 'Compliance Officer', 'procurement' => 'Procurement Specialist',
    ][$role] ?? ucfirst($role);
    return t($label);
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function can(string $perm): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $perms = role_perms()[$user['role']] ?? [];
    return in_array('*', $perms, true) || in_array($perm, $perms, true);
}

function require_login(): void
{
    if (!current_user()) {
        $_SESSION['intended'] = $_GET['p'] ?? 'dashboard';
        redirect('index.php?p=login');
    }
}

function require_perm(string $perm): void
{
    require_login();
    if (!can($perm)) {
        http_response_code(403);
        echo '<!doctype html><meta charset="utf-8"><title>403 · Access denied</title>'
            . '<link rel="stylesheet" href="assets/bootstrap.min.css">'
            . '<body class="bg-light"><div class="container" style="max-width:640px;margin-top:12vh">'
            . '<div class="card border-0 shadow-sm"><div class="card-body p-5 text-center">'
            . '<div class="display-6 mb-2">403</div><h4>Access denied</h4>'
            . '<p class="text-secondary">Your role (<strong>' . e(role_label(current_user()['role']))
            . '</strong>) does not include the permission <code>' . e($perm) . '</code>.</p>'
            . '<a class="btn btn-dark" href="index.php?p=dashboard">Back to dashboard</a>'
            . '</div></div></div>';
        exit;
    }
}

function attempt_login(string $username, string $password): bool
{
    $u = one('SELECT * FROM users WHERE username = ? AND is_active = 1', [$username]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int) $u['id'], 'username' => $u['username'],
        'full_name' => $u['full_name'], 'role' => $u['role'],
    ];
    q('UPDATE users SET last_login = NOW() WHERE id = ?', [$u['id']]);
    audit('login', 'user', $u['id'], 'Signed in as ' . $u['role']);
    return true;
}

function logout_user(): void
{
    if (current_user()) {
        audit('logout', 'user', current_user()['id'], 'Signed out');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
