<?php
require_perm('bin.view');
require_once __DIR__ . '/../stock.php';
$manage = can('bin.manage');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$manage) {
        http_response_code(403);
        exit('Not allowed.');
    }
    check_csrf();
    $action = post('action');
    $errors = [];

    if ($action === 'save_zone') {
        $id     = post_int('id');
        $data   = ['code' => strtoupper(post('code')), 'name' => post('name'),
                   'humidity_threshold' => post_float('humidity_threshold', 65), 'notes' => post('notes') ?: null];
        if ($data['code'] === '') { $errors[] = 'Zone code is required.'; }
        if ($data['name'] === '') { $errors[] = 'Zone name is required.'; }
        if ($data['humidity_threshold'] < 20 || $data['humidity_threshold'] > 100) { $errors[] = 'Humidity threshold must be between 20 and 100.'; }
        if (val('SELECT id FROM zones WHERE code = ? AND id <> ?', [$data['code'], $id ?: 0])) { $errors[] = 'Zone code already exists.'; }
        if (!$errors) {
            if ($id) {
                update_row('zones', $id, $data);
                audit('update', 'zone', $id, 'Zone ' . $data['code'] . ' threshold ' . $data['humidity_threshold'] . '%');
                flash('success', 'Zone updated.');
            } else {
                $id = insert_row('zones', $data);
                audit('create', 'zone', $id, 'Created zone ' . $data['code']);
                flash('success', 'Zone created.');
            }
            redirect(url('zones'));
        }
    }

    if ($action === 'save_bin') {
        $data = ['code' => strtoupper(post('code')), 'zone_id' => post_int('zone_id')];
        if ($data['code'] === '') { $errors[] = 'Bin code is required.'; }
        if (!$data['zone_id'] || !val('SELECT id FROM zones WHERE id = ?', [$data['zone_id']])) { $errors[] = 'Choose a zone.'; }
        if (val('SELECT id FROM bins WHERE code = ?', [$data['code']])) { $errors[] = 'Bin code already exists.'; }
        if (!$errors) {
            $id = insert_row('bins', $data);
            audit('create', 'bin', $id, 'Created bin ' . $data['code']);
            flash('success', 'Bin ' . e($data['code']) . ' created.');
            redirect(url('zones'));
        }
    }

    if ($action === 'isolate' || $action === 'release') {
        $binId = post_int('bin_id');
        $bin = one('SELECT * FROM bins WHERE id = ?', [$binId]);
        if (!$bin) {
            $errors[] = 'Bin not found.';
        } elseif ($action === 'isolate') {
            $reason = post('reason') ?: 'Manual isolation by supervisor';
            $n = isolate_bins([$binId], $reason);
            audit('isolate', 'bin', $binId, 'Bin ' . $bin['code'] . ' isolated: ' . $reason . ' (' . $n . ' batch suspended)');
            flash('warning', 'Bin ' . e($bin['code']) . ' isolated. Picking is suspended for ' . $n . ' batch(es).');
            redirect(url('zones'));
        } else {
            $n = release_bins([$binId]);
            audit('release', 'bin', $binId, 'Bin ' . $bin['code'] . ' released (' . $n . ' batch back to available)');
            flash('success', 'Bin ' . e($bin['code']) . ' released, ' . $n . ' batch(es) available again.');
            redirect(url('zones'));
        }
    }
}

$zones = all('SELECT z.*, COUNT(bin.id) AS bin_count,
        COALESCE(SUM(CASE WHEN bin.is_isolated = 1 THEN 1 ELSE 0 END),0) AS isolated_bins
    FROM zones z LEFT JOIN bins bin ON bin.zone_id = z.id
    GROUP BY z.id, z.code ORDER BY z.code');

$bins = all('SELECT bin.*, z.code AS zone_code, z.name AS zone_name,
        COALESCE(SUM(b.qty_kg),0) AS stock_kg, COUNT(b.id) AS batches
    FROM bins bin
    JOIN zones z ON z.id = bin.zone_id
    LEFT JOIN batches b ON b.bin_id = bin.id AND b.status IN (\'available\',\'isolated\',\'quarantine\')
    GROUP BY bin.id, z.code, z.name ORDER BY bin.code');
?>
<div class="page-head">
  <div>
    <h1>Zones &amp; bin locations</h1>
    <p>Each zone has its own humidity threshold. Isolating a bin suspends picking for the goods stored in it
       without freezing the rest of the warehouse.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $er) echo '<li>' . e($er) . '</li>'; ?></ul></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <?php foreach ($zones as $z): ?>
    <div class="col-md-6 col-xl-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body">
          <div class="d-flex align-items-start">
            <div>
              <div class="section-title"><?= e($z['code']) ?></div>
              <div class="fw-semibold"><?= e($z['name']) ?></div>
            </div>
            <div class="ms-auto text-end">
              <span class="badge <?= $z['isolated_bins'] ? 'text-bg-warning' : 'text-bg-success' ?>">
                <?= (int) $z['isolated_bins'] ?> isolated</span>
            </div>
          </div>
          <div class="d-flex justify-content-between mt-3 tiny muted">
            <span><i class="bi bi-grid-3x3-gap"></i> <?= (int) $z['bin_count'] ?> bins</span>
            <span><i class="bi bi-moisture"></i> threshold <?= fmt_num($z['humidity_threshold'], 2) ?>%</span>
          </div>
          <?php if ($manage): ?>
            <form method="post" class="mt-3">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="save_zone">
              <input type="hidden" name="id" value="<?= (int) $z['id'] ?>">
              <input type="hidden" name="code" value="<?= e($z['code']) ?>">
              <input type="hidden" name="name" value="<?= e($z['name']) ?>">
              <input type="hidden" name="notes" value="<?= e($z['notes'] ?? '') ?>">
              <div class="input-group input-group-sm">
                <span class="input-group-text">Threshold</span>
                <input class="form-control" type="number" step="0.1" name="humidity_threshold"
                       value="<?= fmt_num($z['humidity_threshold'], 2) ?>">
                <button class="btn btn-outline-dark">Save</button>
              </div>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($manage): ?>
<div class="card border-0 shadow-sm mb-4 no-print">
  <div class="card-header d-flex">
    <span>Add zone or bin</span>
    <button class="ms-auto btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#addForms">Toggle</button>
  </div>
  <div class="collapse" id="addForms">
    <div class="card-body">
      <div class="row g-4">
        <div class="col-md-6">
          <div class="section-title mb-2">New zone</div>
          <form method="post" class="row g-2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_zone">
            <div class="col-4"><input class="form-control" name="code" placeholder="Zone code" required></div>
            <div class="col-8"><input class="form-control" name="name" placeholder="Zone name" required></div>
            <div class="col-5"><input class="form-control" name="humidity_threshold" type="number" step="0.1" value="65" required></div>
            <div class="col-7"><input class="form-control" name="notes" placeholder="Notes (optional)"></div>
            <div class="col-12"><button class="btn btn-dark btn-sm">Create zone</button></div>
          </form>
        </div>
        <div class="col-md-6">
          <div class="section-title mb-2">New bin</div>
          <form method="post" class="row g-2">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_bin">
            <div class="col-5"><input class="form-control" name="code" placeholder="Bin code (A-03-01)" required></div>
            <div class="col-7">
              <select class="form-select" name="zone_id" required>
                <option value="">— zone —</option>
                <?php foreach ($zones as $z): ?><option value="<?= (int) $z['id'] ?>"><?= e($z['code'] . ' · ' . $z['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="col-12"><button class="btn btn-dark btn-sm">Create bin</button></div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
  <div class="card-header"><i class="bi bi-grid-3x3-gap"></i> Bin register</div>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr><th>Bin</th><th>Zone</th><th>Storage</th><th class="text-end">Stock</th><th>State</th><th class="no-print"></th></tr>
      </thead>
      <tbody>
      <?php foreach ($bins as $b): ?>
        <tr class="<?= $b['is_isolated'] ? 'table-warning' : '' ?>">
          <td class="mono fw-semibold"><?= e($b['code']) ?></td>
          <td><?= e($b['zone_code']) ?><div class="tiny muted"><?= e($b['zone_name']) ?></div></td>
          <td class="tiny"><?= (int) $b['batches'] ?> batch(es)</td>
          <td class="text-end"><?= fmt_num($b['stock_kg']) ?> kg<div class="tiny muted"><?= fmt_num(kg_to_jin((float) $b['stock_kg']), 1) ?> jin</div></td>
          <td>
            <?php if ($b['is_isolated']): ?>
              <span class="badge text-bg-warning">Isolated</span>
              <div class="tiny muted"><?= e($b['isolation_reason'] ?? '') ?><br><?= fmt_dt($b['isolated_at']) ?></div>
            <?php else: ?>
              <span class="badge text-bg-success">In service</span>
            <?php endif; ?>
          </td>
          <td class="text-end no-print">
            <?php if ($manage): ?>
              <?php if ($b['is_isolated']): ?>
                <form method="post" class="d-inline" data-confirm="Release <?= e($b['code']) ?> and make its stock available again?">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="release">
                  <input type="hidden" name="bin_id" value="<?= (int) $b['id'] ?>">
                  <button class="btn btn-sm btn-outline-success">Release</button>
                </form>
              <?php else: ?>
                <form method="post" class="d-inline" data-confirm="Isolate <?= e($b['code']) ?>? Picking is suspended for its goods.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="isolate">
                  <input type="hidden" name="bin_id" value="<?= (int) $b['id'] ?>">
                  <input type="hidden" name="reason" value="Manual isolation pending inspection">
                  <button class="btn btn-sm btn-outline-warning">Isolate</button>
                </form>
              <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
