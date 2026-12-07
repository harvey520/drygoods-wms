<?php
require_login();
$u = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');
    if ($action === 'read_all') {
        q('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0', [$u['id']]);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'read') {
        $id = post_int('id');
        q('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?', [$id, $u['id']]);
    }
    redirect(url('notifications'));
}

$unread = (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$u['id']], 0);
$rows = all('SELECT * FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 100', [$u['id']]);
?>
<div class="page-head">
  <div>
    <h1>Notifications</h1>
    <p>System messages for your role — humidity alerts, stock holds and QC decisions that need a supervisor.</p>
  </div>
  <?php if ($unread): ?>
    <form method="post" class="ms-auto">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="read_all">
      <button class="btn btn-outline-dark"><i class="bi bi-check2-all"></i> Mark all as read (<?= $unread ?>)</button>
    </form>
  <?php endif; ?>
</div>

<div class="card border-0 shadow-sm">
  <div class="list-group list-group-flush">
    <?php foreach ($rows as $n): ?>
      <div class="list-group-item py-3 <?= $n['is_read'] ? '' : 'bg-light' ?>">
        <div class="d-flex gap-3">
          <i class="bi <?= $n['level'] === 'danger' ? 'bi-exclamation-octagon text-danger' : ($n['level'] === 'warning' ? 'bi-exclamation-triangle text-warning' : 'bi-info-circle text-secondary') ?> fs-5"></i>
          <div class="flex-grow-1">
            <div class="fw-semibold"><?= e($n['title']) ?></div>
            <div class="small text-secondary"><?= e($n['body'] ?? '') ?></div>
            <div class="tiny text-secondary mt-1"><?= fmt_dt($n['created_at']) ?><?= $n['is_read'] ? ' · read ' . fmt_dt($n['read_at']) : ' · unread' ?></div>
          </div>
          <div class="text-end">
            <?php if ($n['link']): ?>
              <a class="btn btn-sm btn-outline-secondary" href="<?= e($n['link']) ?>">Open</a>
            <?php endif; ?>
            <?php if (!$n['is_read']): ?>
              <form method="post" class="d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="read">
                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button class="btn btn-sm btn-light">Mark read</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
      <div class="empty"><i class="bi bi-bell-slash"></i>No notification yet. Humidity breaches and QC requests appear here.</div>
    <?php endif; ?>
  </div>
</div>
