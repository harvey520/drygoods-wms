<?php
/**
 * One-click database installer (optional convenience).
 * phpMyAdmin import of database/wms.sql does exactly the same thing.
 */

$dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
$pdo = null;
$message = null;
$installed = false;
$error = null;

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->query('USE ' . DB_NAME);
    $installed = (bool) $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
} catch (PDOException $e) {
    $error = $e->getMessage();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo && !$error) {
    $sql = file_get_contents(__DIR__ . '/../database/wms.sql');
    if ($sql === false) {
        $error = 'Cannot read database/wms.sql.';
    } else {
        try {
            $statements = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql)));
            $count = 0;
            foreach ($statements as $stmt) {
                if ($stmt === '' || substr($stmt, 0, 2) === '--') {
                    continue;
                }
                $pdo->exec($stmt);
                $count++;
            }
            $installed = true;
            $message = 'Database built: ' . $count . ' statements executed, demo data loaded.';
        } catch (PDOException $e) {
            $error = $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Install · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/bootstrap.min.css">
<link rel="icon" href="assets/img/favicon.png" type="image/png">
<link rel="stylesheet" href="assets/app.css">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width:820px">
  <h1 class="h3 mb-1"><?= e(APP_NAME) ?> — database installer</h1>
  <p class="text-secondary">Target server <code><?= e(DB_USER . '@' . DB_HOST . ':' . DB_PORT) ?></code>, database
    <code><?= e(DB_NAME) ?></code>.</p>

  <?php if ($error): ?>
    <div class="alert alert-danger"><strong>Connection problem.</strong><br><?= e($error) ?><br>
      Start MySQL in XAMPP / MAMP and check <code>app/config.php</code>.</div>
  <?php elseif ($message): ?>
    <div class="alert alert-success"><?= e($message) ?></div>
  <?php elseif ($installed): ?>
    <div class="alert alert-info">The database is already installed and contains tables.</div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm">
    <div class="card-body">
      <h2 class="h5">What this does</h2>
      <ol class="small text-secondary">
        <li>Creates the <code>drygoods_wms</code> database if it does not exist.</li>
        <li>Creates every table (users, batches, orders, deliveries, returns, humidity alerts, audit log…).</li>
        <li>Loads a demo warehouse: 8 products, 12 batches, 6 accounts, 2 deliveries, 1 open humidity alert.</li>
      </ol>
      <?php if ($installed): ?>
        <div class="alert alert-warning small mb-0">
          Running the installer again <strong>drops all existing tables and data</strong>. Prefer phpMyAdmin for a
          normal import; use the button below only for a clean reset.
        </div>
      <?php endif; ?>
    </div>
    <div class="card-footer bg-white d-flex gap-2">
      <form method="post" onsubmit="return confirm('Drop and rebuild all tables?');">
        <button class="btn btn-accent"><?= $installed ? 'Reset and reload demo data' : 'Create database and load demo data' ?></button>
      </form>
      <a class="btn btn-light" href="index.php?p=login">Go to sign-in</a>
    </div>
  </div>

  <p class="tiny text-secondary mt-3">Demo accounts: admin / admin123 · operator1 / staff123 ·
    supervisor1 / staff123 · procurement1 / staff123 · compliance1 / staff123 · finance1 / staff123</p>
</div>
</body>
</html>
