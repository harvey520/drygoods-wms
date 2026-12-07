<?php
/**
 * PDO connection + tiny query helpers.
 * All SQL in the application goes through prepared statements.
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        $hint = e(DB_USER . '@' . DB_HOST . ':' . DB_PORT . '/' . DB_NAME);
        echo '<!doctype html><meta charset="utf-8"><title>Database not available</title>'
            . '<style>body{font-family:system-ui;margin:60px auto;max-width:720px;line-height:1.6;color:#222}'
            . 'code{background:#f3f4f6;padding:2px 6px;border-radius:4px}</style>'
            . '<h2>Database connection failed</h2>'
            . '<p>Tried to connect to <code>' . $hint . '</code>.</p>'
            . '<p>Start Apache and MySQL in XAMPP / MAMP, then import '
            . '<code>database/wms.sql</code> in phpMyAdmin. If your server uses a different port or '
            . 'password, edit <code>app/config.php</code>.</p>'
            . '<p style="color:#b91c1c">' . e(DEBUG ? $e->getMessage() : 'Check the configuration and try again.') . '</p>';
        exit;
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** @return array<int,array<string,mixed>> */
function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

/** @return array<string,mixed>|null */
function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function val(string $sql, array $params = [], $default = null)
{
    $st = q($sql, $params);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}

function insert_row(string $table, array $data): int
{
    $cols = array_keys($data);
    $sql  = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES ('
        . implode(',', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($data));
    return (int) db()->lastInsertId();
}

function update_row(string $table, int $id, array $data): void
{
    if (!$data) {
        return;
    }
    $sets = [];
    foreach (array_keys($data) as $c) {
        $sets[] = $c . ' = ?';
    }
    $params = array_values($data);
    $params[] = $id;
    q('UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
}

function tx(): void
{
    if (!db()->inTransaction()) {
        db()->beginTransaction();
    }
}
