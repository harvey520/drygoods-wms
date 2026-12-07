<?php
/**
 * Shared page shell: sidebar, top bar, flash messages.
 */

function nav_link(string $page, string $label, string $icon, ?string $perm = null, ?int $badge = null): string
{
    if ($perm !== null && !can($perm)) {
        return '';
    }
    $active = ($_GET['p'] ?? 'dashboard') === $page ? ' active' : '';
    $badgeHtml = $badge ? '<span class="nav-badge">' . $badge . '</span>' : '';
    return '<a class="nav-link' . $active . '" href="' . e(url($page)) . '">'
        . '<i class="bi bi-' . $icon . '"></i><span>' . e($label) . '</span>' . $badgeHtml . '</a>';
}

function nav_group(string $title, string $links): string
{
    if (trim($links) === '') {
        return '';
    }
    return '<div class="nav-group"><div class="nav-group-title">' . e($title) . '</div>' . $links . '</div>';
}

function alert_counts(): array
{
    static $counts = null;
    if ($counts !== null) {
        return $counts;
    }
    $counts = [
        'humidity' => (int) val("SELECT COUNT(*) FROM humidity_alerts WHERE status = 'open'", [], 0),
        'expiring' => (int) val('SELECT COUNT(*) FROM batches WHERE status = \'available\' AND qty_kg > 0
             AND expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL ' . EXPIRY_ALERT_DAYS . ' DAY)', [], 0),
        'lowstock' => (int) val("SELECT COUNT(*) FROM (
                SELECT p.id FROM products p
                LEFT JOIN batches b ON b.product_id = p.id AND b.status = 'available'
                WHERE p.is_active = 1
                GROUP BY p.id, p.reorder_level_kg
                HAVING COALESCE(SUM(b.qty_kg),0) < p.reorder_level_kg) t", [], 0),
        'returns'  => (int) val("SELECT COUNT(*) FROM returns WHERE status = 'pending_qc'", [], 0),
        'orders'   => (int) val("SELECT COUNT(*) FROM orders WHERE status IN ('confirmed')", [], 0),
    ];
    return $counts;
}

function notif_unread(): int
{
    $u = current_user();
    if (!$u) {
        return 0;
    }
    return (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']], 0);
}

function notif_recent(int $limit = 5): array
{
    $u = current_user();
    if (!$u) {
        return [];
    }
    return all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$u['id']]);
}

function layout_render(string $title, string $content, string $page = ''): void
{
    $u = current_user();
    $c = alert_counts();
    $alerts = $c['humidity'] + $c['expiring'] + $c['returns'];
    ?>
<!doctype html>
<html lang="<?= is_zh() ? 'zh-Hant' : 'en' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#221a15">
<title><?= e(t($title)) ?> · <?= e(t(APP_NAME)) ?></title>
<link rel="stylesheet" href="assets/bootstrap.min.css">
<link rel="stylesheet" href="assets/bootstrap-icons.css">
<link rel="icon" href="assets/img/favicon.png" type="image/png">
<link rel="stylesheet" href="assets/app.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <div class="brand-mark"><i class="bi bi-box-seam"></i></div>
      <div>
        <div class="brand-name"><?= e(APP_NAME) ?></div>
        <div class="brand-sub">Batch · FEFO · Humidity</div>
      </div>
    </div>
    <nav class="nav flex-column">
      <?= nav_link('dashboard', 'Dashboard', 'speedometer2', 'dashboard.view') ?>
      <?= nav_group('Operations',
          nav_link('batches', 'Batches & Stock', 'boxes', 'batch.view')
        . nav_link('orders', 'Orders', 'receipt', 'order.view', $c['orders'] ?: null)
        . nav_link('picking', 'Picking Lists', 'list-check', 'picking.view')
        . nav_link('deliveries', 'Deliveries', 'truck', 'delivery.view')
        . nav_link('returns', 'Returns QC', 'arrow-return-left', 'return.view', $c['returns'] ?: null)
        . nav_link('losses', 'Stock Losses', 'clipboard-x', 'loss.view')) ?>
      <?= nav_group('Warehouse',
          nav_link('zones', 'Zones & Bins', 'grid-3x3-gap', 'bin.view')
        . nav_link('humidity', 'Humidity Alerts', 'moisture', 'humidity.view', $c['humidity'] ?: null)) ?>
      <?= nav_group('Master Data',
          nav_link('products', 'Products', 'tag', 'product.view')
        . nav_link('suppliers', 'Suppliers', 'building', 'supplier.view')
        . nav_link('receipts', 'Supplier Receipts', 'file-earmark-check', 'supplier.view')) ?>
      <?= nav_group('Administration',
          nav_link('notifications', 'Notifications', 'bell', null, notif_unread() ?: null)
        . nav_link('reports', 'Inventory & Alerts', 'bar-chart', 'report.view')
        . nav_link('users', 'Users & Roles', 'people', 'user.manage')
        . nav_link('audit', 'Audit Log', 'shield-check', 'audit.view')) ?>
    </nav>
    <div class="sidebar-foot">
      <div class="small text-uppercase text-secondary">Signed in as</div>
      <div class="fw-semibold"><?= e($u['full_name'] ?? '') ?></div>
      <div class="small text-secondary"><?= e(role_label($u['role'] ?? 'operator')) ?></div>
    </div>
  </aside>

  <div class="main">
    <header class="topbar">
      <button class="btn btn-sm btn-outline-secondary d-lg-none" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')">
        <i class="bi bi-list"></i>
      </button>
      <div class="page-title"><?= e($title) ?></div>
      <div class="ms-auto d-flex align-items-center gap-2">
        <?php if (can('humidity.view') && $c['humidity']): ?>
          <a class="topbar-chip chip-danger" href="<?= e(url('humidity')) ?>">
            <i class="bi bi-moisture"></i> <?= $c['humidity'] ?> humidity alert<?= $c['humidity'] === 1 ? '' : 's' ?>
          </a>
        <?php endif; ?>
        <?php if (can('batch.view') && $c['expiring']): ?>
          <a class="topbar-chip chip-warning" href="<?= e(url('batches', ['filter' => 'expiring'])) ?>">
            <i class="bi bi-hourglass-split"></i> <?= $c['expiring'] ?> expiring
          </a>
        <?php endif; ?>
        <?php if (can('report.view')): ?>
          <a class="topbar-chip" href="<?= e(url('reports')) ?>">
            <i class="bi bi-bell"></i> <?= $alerts ?> open items
          </a>
        <?php endif; ?>
        <?php $unread = notif_unread(); $recentNotifs = notif_recent(); ?>
        <a class="topbar-chip" href="lang.php?to=<?= is_zh() ? 'en' : 'zh_HK' ?>&back=<?= e($_GET['p'] ?? 'dashboard') ?>">
          <i class="bi bi-translate"></i> <?= is_zh() ? 'English' : '中文' ?>
        </a>
        <div class="dropdown">
          <button class="btn btn-sm btn-light position-relative" data-bs-toggle="dropdown" aria-label="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unread): ?><span class="badge rounded-pill text-bg-danger position-absolute top-0 start-100 translate-middle"><?= $unread ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end p-0 shadow" style="min-width:320px;max-width:380px">
            <div class="px-3 py-2 border-bottom d-flex">
              <strong class="small">Notifications</strong>
              <a class="ms-auto tiny" href="<?= e(url('notifications')) ?>">View all</a>
            </div>
            <?php if (!$recentNotifs): ?>
              <div class="px-3 py-4 tiny text-secondary text-center">Nothing to review.</div>
            <?php endif; ?>
            <?php foreach ($recentNotifs as $n): ?>
              <a class="dropdown-item py-2 <?= $n['is_read'] ? '' : 'bg-light' ?>" href="<?= e($n['link'] ?: url('notifications')) ?>">
                <div class="d-flex">
                  <span class="small fw-semibold me-2 <?= $n['level'] === 'danger' ? 'text-danger' : '' ?>"><?= e($n['title']) ?></span>
                </div>
                <div class="tiny text-secondary"><?= e($n['body'] ?? '') ?></div>
                <div class="tiny text-secondary"><?= fmt_dt($n['created_at']) ?></div>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="dropdown">
          <button class="btn btn-sm btn-light dropdown-toggle" data-bs-toggle="dropdown">
            <i class="bi bi-person-circle"></i> <?= e($u['username'] ?? '') ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end">
            <li><span class="dropdown-item-text small text-secondary"><?= e(role_label($u['role'] ?? 'operator')) ?></span></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="index.php?p=logout"><i class="bi bi-box-arrow-right"></i> Sign out</a></li>
          </ul>
        </div>
      </div>
    </header>

    <main class="content">
      <?php foreach (flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
          <?= tr_message_html($f['msg']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
    <footer class="app-foot">
      <?= e(t(APP_NAME)) ?> · <?= e(t('Warehouse management prototype')) ?> ·
      <?= is_zh() ? e(date('Y年n月j日 H:i')) : e(date('d M Y, H:i')) ?>
    </footer>
  </div>
</div>
<script src="assets/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
    <?php
}
