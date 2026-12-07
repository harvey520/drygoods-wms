<?php
require __DIR__ . '/app/config.php';
require __DIR__ . '/app/helpers.php';
require __DIR__ . '/app/db.php';
require __DIR__ . '/app/auth.php';
require_once __DIR__ . '/app/i18n.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
if (!@session_start()) {
    $fallback = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dsh-wms-sessions';
    @mkdir($fallback, 0777, true);
    session_save_path($fallback);
    session_start();
}
$to = $_GET['to'] ?? 'zh_HK';
set_locale((string) $to);
$back = (string) ($_GET['back'] ?? 'dashboard');
if (!preg_match('/^[a-z_]+$/', $back)) {
    $back = 'dashboard';
}
header('Location: index.php?p=' . urlencode($back));
