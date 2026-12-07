<?php
/**
 * Simulated sensor upload endpoint.
 *
 * POST /api/humidity.php
 * Header: X-API-Token: <INGEST_TOKEN>
 * Body (JSON or form):
 *   { "zone": "Z-A", "bin": "A-01-02", "humidity": 78.5, "recorded_at": "2026-11-15 14:30:00" }
 *
 * "bin" is optional: without it the reading is treated as a zone sensor and every
 * bin holding stock in that zone is isolated when the threshold is crossed.
 */

require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/db.php';
require __DIR__ . '/../app/stock.php';

header('Content-Type: application/json; charset=utf-8');

function api_out(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$raw = file_get_contents('php://input');
$payload = [];
if ($raw !== '' && $raw[0] === '{') {
    $payload = json_decode($raw, true) ?: [];
}
$payload = array_merge($_POST, $payload);

$token = $_SERVER['HTTP_X_API_TOKEN'] ?? ($payload['token'] ?? '');
if (!hash_equals(INGEST_TOKEN, (string) $token)) {
    api_out(['ok' => false, 'error' => 'Invalid API token.'], 401);
}

$zoneKey = trim((string) ($payload['zone'] ?? ''));
$zone = ctype_digit($zoneKey)
    ? one('SELECT * FROM zones WHERE id = ?', [(int) $zoneKey])
    : one('SELECT * FROM zones WHERE code = ?', [strtoupper($zoneKey)]);
if (!$zone) {
    api_out(['ok' => false, 'error' => 'Unknown zone. Send "zone": "Z-A".'], 422);
}

$humidity = isset($payload['humidity']) ? (float) $payload['humidity'] : null;
if ($humidity === null || $humidity < 0 || $humidity > 100) {
    api_out(['ok' => false, 'error' => 'humidity must be a number between 0 and 100.'], 422);
}

$binId = null;
if (!empty($payload['bin'])) {
    $binKey = trim((string) $payload['bin']);
    $bin = ctype_digit($binKey)
        ? one('SELECT * FROM bins WHERE id = ?', [(int) $binKey])
        : one('SELECT * FROM bins WHERE code = ?', [strtoupper($binKey)]);
    if (!$bin || (int) $bin['zone_id'] !== (int) $zone['id']) {
        api_out(['ok' => false, 'error' => 'Unknown bin for this zone.'], 422);
    }
    $binId = (int) $bin['id'];
}

$recordedAt = null;
if (!empty($payload['recorded_at'])) {
    $ts = strtotime((string) $payload['recorded_at']);
    if ($ts === false) {
        api_out(['ok' => false, 'error' => 'recorded_at is not a valid date/time.'], 422);
    }
    $recordedAt = date('Y-m-d H:i:s', $ts);
}

$result = record_humidity((int) $zone['id'], $humidity, $binId, $recordedAt, 'sensor', null);
if (!empty($result['error'])) {
    api_out(['ok' => false, 'error' => $result['error']], 422);
}

api_out([
    'ok'         => true,
    'reading_id' => $result['reading_id'],
    'zone'       => $zone['code'],
    'humidity'   => $humidity,
    'threshold'  => (float) $zone['humidity_threshold'],
    'alert'      => (bool) $result['alert'],
    'alert_id'   => $result['alert_id'] ?? null,
    'bins_isolated' => $result['bins'] ?? [],
    'message'    => $result['alert']
        ? 'Threshold exceeded: bins isolated and supervisors notified.'
        : 'Reading stored, humidity within threshold.',
]);
