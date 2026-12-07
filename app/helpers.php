<?php
/**
 * Presentation and formatting helpers shared by every page.
 */

require_once __DIR__ . '/i18n.php';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function url(string $page, array $params = []): string
{
    $params = array_merge(['p' => $page], array_filter($params, fn($v) => $v !== null && $v !== ''));
    return 'index.php?' . http_build_query($params);
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function flashes(): array
{
    $out = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $out;
}

// ---------------------------------------------------------------- CSRF
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function check_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Session expired. Please go back, reload the page and submit again.');
    }
}

// ---------------------------------------------------------- formatting
function fmt_num($n, int $dec = 3): string
{
    return rtrim(rtrim(number_format((float) $n, $dec, '.', ','), '0'), '.') ?: '0';
}

function kg_to_jin(float $kg): float
{
    return $kg / KG_PER_JIN;
}

function jin_to_kg(float $jin): float
{
    return $jin * KG_PER_JIN;
}

/** "12.5 kg (20.67 jin)" — dual-unit display required by the brief. */
function qty_label($kg, string $unit = 'kg'): string
{
    $kg  = (float) $kg;
    $jin = kg_to_jin($kg);
    return fmt_num($kg) . ' kg (' . fmt_num($jin, 2) . ' jin)';
}

function money($v): string
{
    return 'HK$' . number_format((float) $v, 2);
}

function fmt_date(?string $d): string
{
    if (!$d) {
        return '—';
    }
    return is_zh() ? date('Y年n月j日', strtotime($d)) : date('d M Y', strtotime($d));
}

function fmt_dt(?string $d): string
{
    if (!$d) {
        return '—';
    }
    return is_zh() ? date('Y年n月j日 H:i', strtotime($d)) : date('d M Y H:i', strtotime($d));
}

function days_to(?string $date): ?int
{
    if (!$date) {
        return null;
    }
    $today = new DateTimeImmutable('today');
    $target = new DateTimeImmutable(substr($date, 0, 10));
    return (int) $today->diff($target)->format('%r%a');
}

function expiry_badge(?string $date): string
{
    if (!$date) {
        return '<span class="badge text-bg-secondary">' . e(t('No expiry')) . '</span>';
    }
    $d = days_to($date);
    if ($d < 0) {
        return '<span class="badge text-bg-danger">' . e(t('Expired')) . '</span>';
    }
    $label = is_zh()
        ? '剩 ' . $d . ' 天'
        : ($d . ' day' . ($d === 1 ? '' : 's') . ' left');
    if ($d <= EXPIRY_ALERT_DAYS) {
        return '<span class="badge text-bg-warning">' . e($label) . '</span>';
    }
    return '<span class="badge text-bg-success">' . e($label) . '</span>';
}

function status_badge(string $status): string
{
    static $map = [
        'available'  => 'text-bg-success',  'isolated' => 'text-bg-warning',
        'quarantine' => 'text-bg-secondary', 'depleted' => 'text-bg-secondary',
        'scrapped'   => 'text-bg-dark',
        'draft'      => 'text-bg-secondary', 'confirmed' => 'text-bg-info',
        'allocated'  => 'text-bg-primary',   'picked'   => 'text-bg-primary',
        'shipped'    => 'text-bg-success',   'completed' => 'text-bg-success',
        'cancelled'  => 'text-bg-dark',
        'pending'    => 'text-bg-secondary', 'dispatched' => 'text-bg-info',
        'fully_delivered' => 'text-bg-success', 'partially_signed' => 'text-bg-warning',
        'rejected'   => 'text-bg-danger',
        'pending_qc' => 'text-bg-warning',   'restocked' => 'text-bg-success',
        'open'       => 'text-bg-danger',    'resolved' => 'text-bg-success',
        'picked_up'  => 'text-bg-primary',
    ];
    $cls = $map[$status] ?? 'text-bg-secondary';
    return '<span class="badge ' . $cls . '">' . e(t(ucwords(str_replace('_', ' ', $status)))) . '</span>';
}

// ------------------------------------------------------------- audit
function audit(string $action, string $entity, $entityId = null, string $details = ''): void
{
    $user = $_SESSION['user'] ?? null;
    insert_row('audit_log', [
        'user_id'   => $user['id'] ?? null,
        'username'  => $user['username'] ?? 'system',
        'action'    => $action,
        'entity'    => $entity,
        'entity_id' => $entityId === null ? null : (string) $entityId,
        'details'   => mb_substr($details, 0, 500),
        'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

// -------------------------------------------------------- input utils
function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function post_int(string $key, ?int $default = null): ?int
{
    $v = $_POST[$key] ?? null;
    return ($v === null || $v === '') ? $default : (int) $v;
}

function post_float(string $key, ?float $default = null): ?float
{
    $v = $_POST[$key] ?? null;
    if ($v === null || $v === '') {
        return $default;
    }
    return (float) str_replace(',', '', (string) $v);
}

function input_qty_kg(string $key, string $unit): ?float
{
    $v = post_float($key);
    if ($v === null) {
        return null;
    }
    return $unit === 'jin' ? jin_to_kg($v) : $v;
}

// --------------------------------------------------------- pagination
function paginate(int $total, int $perPage = 15): array
{
    $pages = max(1, (int) ceil($total / $perPage));
    $page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    return [$page, $pages, ($page - 1) * $perPage, $total];
}

function pager(int $page, int $pages, array $params = []): string
{
    if ($pages <= 1) {
        return '';
    }
    $out = '<nav><ul class="pagination pagination-sm mb-0">';
    $start = max(1, $page - 2);
    $end   = min($pages, $start + 4);
    $start = max(1, $end - 4);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $page ? ' active' : '';
        $out .= '<li class="page-item' . $active . '"><a class="page-link" href="'
            . e(url($_GET['p'] ?? 'dashboard', array_merge($params, ['page' => $i]))) . '">' . $i . '</a></li>';
    }
    $out .= '</ul></nav>';
    return $out;
}

// ---------------------------------------------------------------- CSV
function csv_download(string $filename, array $header, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens Chinese / accents correctly
    fputcsv($out, $header);
    foreach ($rows as $r) {
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

/** Small pill used in list pages, e.g. list of four summary figures. */
function stat_card(string $label, string $value, string $sub = '', string $tone = 'accent'): string
{
    return '<div class="col-6 col-lg-3"><div class="card stat h-100 border-0 shadow-sm">'
        . '<div class="card-body"><div class="stat-label">' . e($label) . '</div>'
        . '<div class="stat-value text-' . $tone . '">' . $value . '</div>'
        . ($sub !== '' ? '<div class="stat-sub">' . $sub . '</div>' : '')
        . '</div></div></div>';
}
