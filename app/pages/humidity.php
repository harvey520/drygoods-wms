<?php
require_perm('humidity.view');
require_once __DIR__ . '/../stock.php';
$manage = can('humidity.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$manage) {
    http_response_code(403);
    exit('Not allowed.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = post('action');

    if ($action === 'record') {
        $zoneId   = post_int('zone_id');
        $binId    = post_int('bin_id') ?: null;
        $humidity = post_float('humidity');
        $recorded = post('recorded_at') ? date('Y-m-d H:i:s', strtotime(post('recorded_at'))) : date('Y-m-d H:i:s');
        if (!$zoneId) {
            flash('danger', 'Choose a zone.');
        } elseif ($humidity === null || $humidity < 0 || $humidity > 100) {
            flash('danger', 'Humidity must be between 0 and 100 percent.');
        } else {
            if ($binId) {
                $bin = one('SELECT * FROM bins WHERE id = ?', [$binId]);
                if (!$bin || (int) $bin['zone_id'] !== $zoneId) {
                    flash('danger', 'The selected bin does not belong to that zone.');
                    redirect(url('humidity'));
                }
            }
            tx();
            $res = record_humidity($zoneId, $humidity, $binId, $recorded, 'simulated', current_user()['id']);
            db()->commit();
            if (!empty($res['error'])) {
                flash('danger', e($res['error']));
            } elseif (!$res['alert']) {
                $msg = t('Reading recorded: {pct}% in {zone} — back within the {threshold}% threshold.', [
                    'pct' => fmt_num($humidity, 2), 'zone' => e($res['zone']['code']),
                    'threshold' => fmt_num($res['zone']['humidity_threshold'], 2),
                ]);
                if (!empty($res['closed'])) {
                    $msg .= ' ' . t('{n} alert(s) closed automatically and {bins} bin(s) released.', [
                        'n' => count($res['closed']), 'bins' => (int) $res['released'],
                    ]);
                }
                flash('success', e($msg));
            } elseif (!empty($res['existing'])) {
                flash('warning', 'Humidity ' . fmt_num($humidity, 2) . '% is above the threshold, but alert #'
                    . (int) $res['alert_id'] . ' is still open. The new reading was attached to it.');
            } else {
                flash('warning', 'Threshold exceeded in ' . e($res['zone']['code']) . ' (' . fmt_num($humidity, 2)
                    . '% > ' . fmt_num($res['zone']['humidity_threshold'], 2) . '%): '
                    . (int) ($res['affected'] ?? 0) . ' batch(es) in ' . count($res['bins'] ?? []) . ' bin(s) isolated, '
                    . 'supervisors notified.');
                redirect(url('humidity', ['id' => (int) $res['alert_id']]));
            }
        }
        redirect(url('humidity'));
    }

    if ($action === 'resolve') {
        $alertId = post_int('alert_id');
        $resolution = post('resolution');
        $remarks = post('remarks');
        tx();
        $res = resolve_humidity_alert((int) $alertId, (string) $resolution, (string) $remarks, current_user()['id']);
        if (!empty($res['error'])) {
            db()->rollBack();
            flash('danger', e($res['error']));
        } else {
            db()->commit();
            $msg = t('Alert closed: {bins} bin(s) released, {batches} batch(es) scrapped.', [
                'bins' => (int) $res['released'], 'batches' => count($res['scrapped']),
            ]);
            if (!empty($res['blocked'])) {
                $msg .= ' ' . t('{n} bin(s) are still isolated by another open alert.', ['n' => (int) $res['blocked']]);
            }
            flash('success', e($msg));
        }
        redirect(url('humidity'));
    }
}

$zones  = all('SELECT * FROM zones ORDER BY code');
$binsByZone = [];
foreach ($zones as $z) {
    $binsByZone[$z['id']] = all('SELECT * FROM bins WHERE zone_id = ? ORDER BY code', [$z['id']]);
}
$latest = [];
foreach ($zones as $z) {
    $latest[$z['id']] = one('SELECT r.*, bin.code AS bin_code FROM humidity_readings r
        LEFT JOIN bins bin ON bin.id = r.bin_id
        WHERE r.zone_id = ? ORDER BY r.recorded_at DESC, r.id DESC LIMIT 1', [$z['id']]);
}
$openAlerts = all('SELECT a.*, z.code AS zone_code, z.name AS zone_name, bin.code AS bin_code, u.full_name AS raised_by
    FROM humidity_alerts a JOIN zones z ON z.id = a.zone_id
    LEFT JOIN bins bin ON bin.id = a.bin_id LEFT JOIN users u ON u.id = a.handled_by
    WHERE a.status = \'open\' ORDER BY a.raised_at DESC');
foreach ($openAlerts as &$oa) {
    $oa['bins'] = alert_bin_ids((int) $oa['id']);
}
unset($oa);
$highlight = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$readings = all('SELECT r.*, z.code AS zone_code, bin.code AS bin_code, u.full_name FROM humidity_readings r
    JOIN zones z ON z.id = r.zone_id LEFT JOIN bins bin ON bin.id = r.bin_id
    LEFT JOIN users u ON u.id = r.created_by
    ORDER BY r.recorded_at DESC, r.id DESC LIMIT 15');
$history = all('SELECT a.*, z.code AS zone_code, u.full_name FROM humidity_alerts a
    JOIN zones z ON z.id = a.zone_id LEFT JOIN users u ON u.id = a.handled_by
    WHERE a.status = \'resolved\' ORDER BY a.resolved_at DESC LIMIT 8');
$shopFloor = all('SELECT bin.*, z.code AS zone_code, COALESCE(SUM(b.qty_kg),0) AS kg
    FROM bins bin JOIN zones z ON z.id = bin.zone_id
    LEFT JOIN batches b ON b.bin_id = bin.id AND b.status IN (\'available\',\'isolated\')
    GROUP BY bin.id ORDER BY bin.code');
?>
<div class="page-head">
  <div>
    <h1>Humidity monitoring</h1>
  </div>
  <?php if (can('report.view')): ?>
    <a class="ms-auto btn btn-outline-dark" href="<?= e(url('reports')) ?>"><i class="bi bi-bar-chart"></i> Reports</a>
  <?php endif; ?>
</div>

<?php if ($openAlerts): ?>
  <div class="alert alert-danger d-flex gap-3 align-items-start shadow-sm">
    <i class="bi bi-exclamation-octagon fs-4"></i>
    <div>
      <strong><?= count($openAlerts) ?> open humidity alert(s).</strong>
      Picking is suspended for the affected bins until a supervisor closes the alert.
      A notification has been sent to every supervisor.
    </div>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <?php foreach ($zones as $z):
      $last = $latest[$z['id']] ?? null;
      $h    = $last ? (float) $last['humidity'] : null;
      $over = $h !== null && $h > (float) $z['humidity_threshold'];
  ?>
  <div class="col-md-6 col-xl-4">
    <div class="card border-0 shadow-sm h-100 <?= $over ? 'border-start border-4 border-danger' : '' ?>">
      <div class="card-body">
        <div class="d-flex">
          <div>
            <div class="section-title"><?= e($z['code']) ?></div>
            <div class="fw-semibold"><?= e($z['name']) ?></div>
          </div>
          <div class="ms-auto text-end">
            <div class="stat-value <?= $over ? 'text-danger' : 'text-success' ?>" style="font-size:22px">
              <?= $h === null ? '—' : fmt_num($h, 2) . '%' ?>
            </div>
            <div class="tiny muted">threshold <?= fmt_num($z['humidity_threshold'], 2) ?>%</div>
          </div>
        </div>
        <div class="progress mt-3" style="height:7px">
          <div class="progress-bar <?= $over ? 'bg-danger' : 'bg-success' ?>" style="width:<?= $h === null ? 0 : min(100, $h) ?>%"></div>
        </div>
        <div class="tiny muted mt-2">
          <?= $last ? 'Last reading ' . fmt_dt($last['recorded_at']) . ' · ' . e($last['source'])
                . ($last['bin_id'] ? ' · bin ' . e($last['bin_code'] ?? '') : ' · zone sensor') : 'No reading recorded yet' ?>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-xl-5">
    <?php if ($manage): ?>
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-thermometer-half"></i> Record a sensor reading</div>
      <form method="post" class="card-body">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="record">
        <div class="mb-2">
          <label class="form-label">Zone</label>
          <select class="form-select" name="zone_id" id="zoneSel" required>
            <?php foreach ($zones as $z): ?>
              <option value="<?= (int) $z['id'] ?>" data-threshold="<?= fmt_num($z['humidity_threshold'], 2) ?>">
                <?= e(t('{code} · {name} (threshold {pct}%)', ['code' => $z['code'], 'name' => t($z['name']), 'pct' => fmt_num($z['humidity_threshold'], 2)])) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label">Sensor position</label>
          <select class="form-select" name="bin_id" id="binSel">
            <option value="">Whole zone — isolate every stocked bin if exceeded</option>
            <?php foreach ($zones as $z): foreach ($binsByZone[$z['id']] as $b): ?>
              <option value="<?= (int) $b['id'] ?>" data-zone="<?= (int) $z['id'] ?>">
                <?= e(t('Bin {code} ({zone})', ['code' => $b['code'], 'zone' => $z['code']])) ?><?= $b['is_isolated'] ? ' — ' . e(t('Isolated')) : '' ?>
              </option>
            <?php endforeach; endforeach; ?>
          </select>
          <div class="unit-hint">Choose a single bin to follow the requirement “only the affected bin is isolated”.</div>
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label">Humidity (%)</label>
            <input class="form-control" name="humidity" type="number" step="0.1" min="0" max="100" required id="humInput">
          </div>
          <div class="col-6">
            <label class="form-label">Recorded at</label>
            <input class="form-control" name="recorded_at" type="datetime-local" value="<?= date('Y-m-d\TH:i') ?>">
          </div>
        </div>
        <div class="d-flex gap-2 mt-3">
          <button class="btn btn-accent">Upload reading</button>
          <button type="button" class="btn btn-outline-secondary" id="simBtn">Simulate high reading</button>
        </div>
        <div class="unit-hint mt-2">Source is stored as simulated. Above the threshold, the affected bin(s) are
          isolated and every supervisor gets a notification.</div>
      </form>
    </div>

    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-plug"></i> Simulated sensor endpoint</div>
      <div class="card-body tiny">
        <p class="mb-2">A sensor (or the demo script) can push a reading without opening the UI:</p>
        <pre class="mb-2 p-2 bg-light rounded small">curl -X POST http://localhost:8888/drygoods-wms/api/humidity.php \
  -H "X-API-Token: <?= e(INGEST_TOKEN) ?>" \
  -H "Content-Type: application/json" \
  -d '{"zone":"Z-C","bin":"C-01-01","humidity":78.5}'</pre>
        <div class="text-secondary">Leave bin out for a zone-wide reading. The token lives in app/config.php (INGEST_TOKEN).</div>
      </div>
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-clock-history"></i> Recent readings</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Zone</th><th class="text-end">Humidity</th><th>Sensor</th><th>Recorded</th><th>By</th></tr></thead>
          <tbody>
          <?php foreach ($readings as $r):
              $zz = null; foreach ($zones as $cand) { if ($cand['id'] == $r['zone_id']) { $zz = $cand; } }
              $over = $zz && (float) $r['humidity'] > (float) $zz['humidity_threshold'];
          ?>
            <tr>
              <td class="mono"><?= e($r['zone_code']) ?></td>
              <td class="text-end <?= $over ? 'text-danger fw-semibold' : '' ?>"><?= fmt_num($r['humidity'], 2) ?>%</td>
              <td class="tiny"><?= $r['bin_id'] ? 'bin ' . e($r['bin_code'] ?? '') : 'zone' ?></td>
              <td class="tiny"><?= fmt_dt($r['recorded_at']) ?></td>
              <td class="tiny muted"><?= e($r['full_name'] ?? 'sensor') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$readings): ?><tr><td colspan="5" class="empty">No reading recorded.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-xl-7">
    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-exclamation-octagon text-danger"></i> Open alerts</div>
      <div class="card-body">
        <?php if (!$openAlerts): ?>
          <div class="empty"><i class="bi bi-check2-circle"></i>No open humidity alert.</div>
        <?php endif; ?>
        <?php if ($openAlerts && !$manage): ?>
          <div class="alert alert-light border small">
            <?= e(t('Your role can view alerts only. A warehouse supervisor or the system administrator must close them.')) ?>
          </div>
        <?php endif; ?>
        <?php foreach ($openAlerts as $a):
            $affectedBins = all('SELECT bin.code FROM humidity_alert_bins hab JOIN bins bin ON bin.id = hab.bin_id WHERE hab.alert_id = ? ORDER BY bin.code', [$a['id']]);
            $codes = array_column($affectedBins, 'code');
        ?>
          <div class="border rounded-3 p-3 mb-3 <?= $highlight === (int) $a['id'] ? 'border-danger shadow-sm' : '' ?>" id="alert-<?= (int) $a['id'] ?>">
            <div class="d-flex flex-wrap gap-2 align-items-center">
              <div class="fw-semibold"><?= e($a['zone_code']) ?> · <?= e($a['zone_name']) ?></div>
              <span class="badge text-bg-danger"><?= fmt_num($a['humidity'], 2) ?>% &gt; <?= fmt_num($a['threshold'], 2) ?>%</span>
              <span class="badge text-bg-light border"><?= $a['scope'] === 'bin' ? 'bin sensor' : 'zone sensor' ?></span>
              <span class="tiny muted ms-auto">raised <?= fmt_dt($a['raised_at']) ?></span>
            </div>
            <div class="tiny muted mt-1">
              <?= count($codes) ?> bin(s) isolated: <span class="mono"><?= e(implode(', ', $codes)) ?></span>.
              Picking is suspended for the batches stored there.
              <?php if ($a['remarks']): ?><br><?= e($a['remarks']) ?><?php endif; ?>
            </div>
            <?php if ($manage): ?>
            <form method="post" class="row g-2 mt-2 align-items-end"
                  data-confirm="Close this alert and apply the chosen stock handling?">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="resolve">
              <input type="hidden" name="alert_id" value="<?= (int) $a['id'] ?>">
              <div class="col-sm-4">
                <label class="form-label">Inspection result</label>
                <select class="form-select" name="resolution">
                  <option value="released">Goods are fine — release</option>
                  <option value="scrapped">Goods damaged — scrap</option>
                </select>
              </div>
              <div class="col-sm-5">
                <label class="form-label">Remarks</label>
                <input class="form-control" name="remarks" placeholder="On-site check notes">
              </div>
              <div class="col-sm-3"><button class="btn btn-dark w-100">Close alert</button></div>
            </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
      <div class="card-header"><i class="bi bi-grid-3x3-gap"></i> Bin status</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Bin</th><th>Zone</th><th class="text-end">Stock</th><th>State</th></tr></thead>
          <tbody>
          <?php foreach ($shopFloor as $b): ?>
            <tr>
              <td class="mono"><?= e($b['code']) ?></td>
              <td class="tiny"><?= e($b['zone_code']) ?></td>
              <td class="text-end tiny"><?= fmt_num($b['kg']) ?> kg</td>
              <td><?= $b['is_isolated'] ? '<span class="badge text-bg-warning">Isolated</span>' : '<span class="badge text-bg-success">In service</span>' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header"><i class="bi bi-clipboard-check"></i> Closed alerts</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Zone</th><th class="text-end">Peak</th><th>Resolution</th><th>Handled</th><th>By</th></tr></thead>
          <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td class="mono"><?= e($h['zone_code']) ?></td>
              <td class="text-end"><?= fmt_num($h['humidity'], 2) ?>%</td>
              <td><span class="badge <?= $h['resolution'] === 'scrapped' ? 'text-bg-danger' : 'text-bg-success' ?>">
                    <?= e(t(ucwords(str_replace('_', ' ', $h['resolution'])))) ?></span></td>
              <td class="tiny"><?= fmt_dt($h['resolved_at']) ?></td>
              <td class="tiny muted"><?= e($h['full_name'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$history): ?><tr><td colspan="5" class="empty">No alert has been closed yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<script>
const sim = document.getElementById('simBtn');
if (sim) sim.addEventListener('click', function () {
  document.getElementById('humInput').value = (66 + Math.random() * 14).toFixed(1);
});
const zoneSel = document.getElementById('zoneSel');
const binSel = document.getElementById('binSel');
if (zoneSel && binSel) {
  const filterBins = function () {
    const zone = zoneSel.value;
    Array.from(binSel.options).forEach(function (opt) {
      if (!opt.dataset.zone) return;
      const match = opt.dataset.zone === zone;
      opt.hidden = !match;
      opt.disabled = !match;
    });
    if (binSel.selectedOptions[0] && binSel.selectedOptions[0].disabled) binSel.value = '';
  };
  zoneSel.addEventListener('change', filterBins);
  filterBins();
}
</script>
