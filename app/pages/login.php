<?php
if (current_user()) {
    redirect('index.php?p=dashboard');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $username = post('username');
    $password = $_POST['password'] ?? '';
    if (attempt_login($username, (string) $password)) {
        $target = $_SESSION['intended'] ?? 'dashboard';
        unset($_SESSION['intended']);
        flash('success', 'Welcome back, <strong>' . e(current_user()['full_name']) . '</strong>.');
        redirect('index.php?p=' . urlencode($target));
    }
    $error = 'Incorrect username or password, or the account has been deactivated.';
    insert_row('audit_log', [
        'username' => mb_substr($username, 0, 40), 'action' => 'login_failed', 'entity' => 'user',
        'details' => 'Failed sign-in attempt', 'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#221a15">
<title>Sign in · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="assets/bootstrap.min.css">
<link rel="stylesheet" href="assets/bootstrap-icons.css">
<link rel="icon" href="assets/img/favicon.png" type="image/png">
<link rel="stylesheet" href="assets/app.css">
<style>
  body { background: #221a15; }
  .login-wrap { min-height: 100vh; display: grid; grid-template-columns: 1.1fr .9fr; }
  .login-hero {
    background-image: linear-gradient(105deg, rgba(24, 17, 12, .96) 0%, rgba(24, 17, 12, .86) 42%, rgba(24, 17, 12, .82) 100%),
                      url("assets/img/shop-onkee.jpg");
    background-size: cover, cover;
    background-position: center, center;
    color: #f3e9dd; padding: 64px; display: flex; flex-direction: column; justify-content: center;
  }
  .login-hero h1 { font-size: 34px; font-weight: 700; letter-spacing: -.5px; text-shadow: 0 2px 10px rgba(0,0,0,.45); }
  .login-hero p { color: #e7dacb; max-width: 460px; text-shadow: 0 1px 4px rgba(0,0,0,.45); }
  .feature { display: flex; gap: 12px; align-items: flex-start; margin-top: 18px; max-width: 480px; }
  .feature i { color: #e3b378; font-size: 17px; margin-top: 2px; }
  .login-panel { background: #fbf7ee; display: flex; align-items: center; justify-content: center; padding: 40px; }
  .login-card { width: 100%; max-width: 380px; }
  .demo-account { font-size: 12px; cursor: pointer; }
  .demo-account:hover { background: #f2e9db; }
  .login-lang {
    position: fixed; top: 18px; right: 20px; z-index: 10;
    background: #fff; color: #0f172a; border-radius: 999px;
    padding: 6px 14px; font-size: 12.5px; text-decoration: none;
    box-shadow: 0 2px 10px rgba(0,0,0,.15);
  }
  @media (max-width: 900px) { .login-wrap { grid-template-columns: 1fr; } .login-hero { display: none; } }
</style>
</head>
<body>
<a class="login-lang" href="lang.php?to=<?= is_zh() ? 'en' : 'zh_HK' ?>&back=login">
  <i class="bi bi-translate"></i> <?= is_zh() ? 'English' : '中文' ?>
</a>
<div class="login-wrap">
  <section class="login-hero">
    <div class="d-flex align-items-center gap-3 mb-4">
      <div class="brand-mark" style="width:46px;height:46px;font-size:22px"><i class="bi bi-box-seam"></i></div>
      <div>
        <div class="fw-bold fs-5 text-white"><?= e(APP_NAME) ?></div>
        <div class="text-uppercase" style="color:#a08a76;font-size:11px;letter-spacing:.14em">Hong Kong dried seafood wholesale</div>
      </div>
    </div>
    <h1>Batches, shelf life and<br>humidity under control.</h1>
    <p class="mt-3">A web based warehouse management prototype for a Hong Kong dried seafood wholesaler: record
       inbound batches of conpoy, fish maw and sea cucumber, bind them to bin locations, get FEFO picking suggestions,
       and handle deliveries, rejected cartons and humidity alerts.</p>
    <div class="feature"><i class="bi bi-hourglass-split"></i>
      <div><strong class="text-white">FEFO picking</strong><br>First-Expired-First-Out suggestions, with an alert 7 days before expiry.</div></div>
    <div class="feature"><i class="bi bi-moisture"></i>
      <div><strong class="text-white">Humidity alerts</strong><br>Readings above the zone threshold isolate only the affected bins.</div></div>
    <div class="feature"><i class="bi bi-shield-check"></i>
      <div><strong class="text-white">Audit ready</strong><br>Every stock movement, QC decision and login is written to the audit log.</div></div>
  </section>

  <section class="login-panel">
    <div class="login-card">
      <h2 class="h4 fw-bold mb-1">Sign in</h2>
      <p class="text-secondary mb-4">Use your warehouse account. Access is role based.</p>

      <?php if ($error): ?>
        <div class="alert alert-danger py-2"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="username">Username</label>
          <input class="form-control" id="username" name="username" required autofocus
                 value="<?= e($_POST['username'] ?? '') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label" for="password">Password</label>
          <input class="form-control" id="password" name="password" type="password" required>
        </div>
        <button class="btn btn-accent w-100 py-2">Sign in</button>
      </form>

      <div class="mt-4">
        <div class="section-title mb-2">Demo accounts</div>
        <div class="list-group list-group-flush border rounded-3">
          <div class="list-group-item demo-account" data-u="admin" data-p="admin123">
            <strong>admin</strong> / admin123 <span class="text-secondary">· System Administrator</span>
          </div>
          <div class="list-group-item demo-account" data-u="operator1" data-p="staff123">
            <strong>operator1</strong> / staff123 <span class="text-secondary">· Warehouse Operator</span>
          </div>
          <div class="list-group-item demo-account" data-u="supervisor1" data-p="staff123">
            <strong>supervisor1</strong> / staff123 <span class="text-secondary">· Warehouse Supervisor</span>
          </div>
          <div class="list-group-item demo-account" data-u="procurement1" data-p="staff123">
            <strong>procurement1</strong> / staff123 <span class="text-secondary">· Procurement Specialist</span>
          </div>
          <div class="list-group-item demo-account" data-u="compliance1" data-p="staff123">
            <strong>compliance1</strong> / staff123 <span class="text-secondary">· Compliance Officer</span>
          </div>
        </div>
        <div class="tiny text-secondary mt-2">Click an account to fill the form.</div>
      </div>
    </div>
  </section>
</div>
<script src="assets/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.demo-account').forEach(function (el) {
  el.addEventListener('click', function () {
    document.getElementById('username').value = el.dataset.u;
    document.getElementById('password').value = el.dataset.p;
  });
});
</script>
</body>
</html>
