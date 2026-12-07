<?php
/**
 * Front controller. Every request enters here through index.php?p=<page>.
 */

require __DIR__ . '/app/config.php';
require __DIR__ . '/app/helpers.php';
require __DIR__ . '/app/db.php';
require __DIR__ . '/app/auth.php';
require_once __DIR__ . '/app/i18n.php';
require __DIR__ . '/app/layout.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
if (!@session_start()) {
    // Some bundled stacks point session.save_path at a folder PHP cannot write.
    // Fall back to the system temp folder so the prototype still works.
    $fallback = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dsh-wms-sessions';
    @mkdir($fallback, 0777, true);
    session_save_path($fallback);
    session_start();
}

$titles = [
    'dashboard'  => 'Warehouse Dashboard',
    'batches'    => 'Batches & Stock',
    'batch_form' => 'Batch Record',
    'orders'     => 'Customer Orders',
    'order_form' => 'Order Entry',
    'order_view' => 'Order Detail',
    'picking'    => 'Picking Lists',
    'picking_view' => 'Picking List',
    'deliveries' => 'Delivery Records',
    'delivery_view' => 'Delivery Detail',
    'returns'    => 'Return Goods QC',
    'losses'     => 'Stock Losses',
    'zones'      => 'Zones & Bin Locations',
    'humidity'   => 'Humidity Monitoring',
    'products'   => 'Products',
    'suppliers'  => 'Suppliers',
    'receipts'   => 'Supplier Acceptance Receipts',
    'reports'    => 'Inventory Reports',
    'users'      => 'Users & Roles',
    'audit'      => 'Audit Log',
    'notifications' => 'Notifications',
    'login'      => 'Sign in',
    'install'    => 'Install database',
];

$page = $_GET['p'] ?? 'dashboard';

if ($page === 'logout') {
    logout_user();
    redirect('index.php?p=login');
}

if (!isset($titles[$page])) {
    http_response_code(404);
    $page = 'notfound';
    $titles[$page] = 'Page not found';
}

if ($page !== 'login' && $page !== 'install') {
    require_login();
}

$pageTitle = $titles[$page];

ob_start();
require __DIR__ . '/app/pages/' . $page . '.php';
$content = ob_get_clean();

if ($page === 'login' || $page === 'install') {
    // these pages render their own standalone HTML
    echo localize_html($content);
    exit;
}

ob_start();
layout_render($pageTitle, $content, $page);
echo localize_html(ob_get_clean());
