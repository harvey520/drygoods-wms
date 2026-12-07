<?php
require_perm('audit.view');

$entity = $_GET['entity'] ?? '';
$action = $_GET['action'] ?? '';
$user   = $_GET['user'] ?? '';
$from   = $_GET['from'] ?? '';
$to     = $_GET['to'] ?? '';
$search = trim($_GET['q'] ?? '');

$where  = '1=1';
$params = [];
if ($entity !== '') { $where .= ' AND a.entity = ?'; $params[] = $entity; }
if ($action !== '') { $where .= ' AND a.action = ?'; $params[] = $action; }
if ($user !== '')   { $where .= ' AND a.username = ?'; $params[] = $user; }
if ($from) { $where .= ' AND a.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if ($to)   { $where .= ' AND a.created_at <= ?'; $params[] = $to . ' 23:59:59'; }
if ($search !== '') {
    $where .= ' AND (a.details LIKE ? OR a.entity_id LIKE ? OR a.username LIKE ?)';
    $params = array_merge($params, array_fill(0, 3, '%' . $search . '%'));
}

if (($_GET['export'] ?? '') === 'csv') {
    $rows = all('SELECT a.* FROM audit_log a WHERE ' . $where . ' ORDER BY a.id DESC LIMIT 5000', $params);
    $out = [];
    foreach ($rows as $r) {
        $out[] = [$r['created_at'], $r['username'], $r['action'], $r['entity'], $r['entity_id'], $r['details'], $r['ip']];
    }
    audit('export', 'audit_log', null, 'Exported ' . count($out) . ' audit rows to CSV');
    csv_download('audit-log-' . date('Ymd-His') . '.csv',
        ['Timestamp', 'User', 'Action', 'Entity', 'Entity ID', 'Details', 'IP'], $out);
}

$total = (int) val('SELECT COUNT(*) FROM audit_log a WHERE ' . $where, $params, 0);
[$page, $pages, $offset, $total] = paginate($total, 25);
$rows = all('SELECT a.* FROM audit_log a WHERE ' . $where . ' ORDER BY a.id DESC LIMIT ' . (int) $offset . ', 25', $params);
$entities = array_column(all('SELECT DISTINCT entity FROM audit_log ORDER BY entity'), 'entity');
$actions  = array_column(all('SELECT DISTINCT action FROM audit_log ORDER BY action'), 'action');
$usernames = array_column(all('SELECT DISTINCT username FROM audit_log ORDER BY username'), 'username');
?>
<div class="page-head">
  <div>
    <h1>Audit log</h1>
    <p>Immutable trail of stock movements, QC decisions, deliveries and account activity, ready for compliance review.</p>
  </div>
  <a class="ms-auto btn btn-outline-dark" href="<?= e(url('audit', ['export' => 'csv', 'entity' => $entity, 'action' => $action, 'user' => $user, 'from' => $from, 'to' => $to, 'q' => $search])) ?>">
    <i class="bi bi-download"></i> Export CSV</a>
</div>

<form class="row g-2 mb-3 no-print" method="get">
  <input type="hidden" name="p" value="audit">
  <div class="col-sm-3 col-lg-2">
    <select class="form-select" name="entity">
      <option value="">Any entity</option>
      <?php foreach ($entities as $en): ?><option <?= $entity === $en ? 'selected' : '' ?>><?= e($en) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-sm-3 col-lg-2">
    <select class="form-select" name="action">
      <option value="">Any action</option>
      <?php foreach ($actions as $ac): ?><option <?= $action === $ac ? 'selected' : '' ?>><?= e($ac) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-sm-3 col-lg-2">
    <select class="form-select" name="user">
      <option value="">Any user</option>
      <?php foreach ($usernames as $un): ?><option <?= $user === $un ? 'selected' : '' ?>><?= e($un) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-auto"><input class="form-control" type="date" name="from" value="<?= e($from) ?>" title="From"></div>
  <div class="col-auto"><input class="form-control" type="date" name="to" value="<?= e($to) ?>" title="To"></div>
  <div class="col-sm-3 col-lg-2"><input class="form-control" name="q" value="<?= e($search) ?>" placeholder="Search details"></div>
  <div class="col-auto"><button class="btn btn-outline-dark">Filter</button></div>
</form>

<div class="card border-0 shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead><tr><th style="width:150px">Timestamp</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td class="tiny mono"><?= fmt_dt($r['created_at']) ?></td>
          <td class="tiny"><strong><?= e($r['username']) ?></strong></td>
          <td><span class="badge text-bg-light border"><?= e($r['action']) ?></span></td>
          <td class="tiny"><?= e($r['entity']) ?><?= $r['entity_id'] ? ' #' . e($r['entity_id']) : '' ?></td>
          <td class="tiny"><?= e($r['details'] ?? '') ?></td>
          <td class="tiny mono muted"><?= e($r['ip'] ?? '—') ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="empty"><i class="bi bi-shield-check"></i>No audit entry matches this filter.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <div class="card-footer bg-white d-flex align-items-center">
    <span class="tiny muted"><?= $total ?> entr<?= $total === 1 ? 'y' : 'ies' ?></span>
    <span class="ms-auto"><?= pager($page, $pages, ['entity' => $entity, 'action' => $action, 'user' => $user, 'from' => $from, 'to' => $to, 'q' => $search]) ?></span>
  </div>
</div>
