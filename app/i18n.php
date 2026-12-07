<?php
/**
 * Server-side language switching (English / Traditional Chinese).
 *
 * The selected locale is kept in the session and in a cookie, so every page is
 * rendered in the chosen language by PHP — no client side translation tables.
 */

function available_langs(): array
{
    return ['en' => 'English', 'zh_HK' => '繁體中文'];
}

function locale(): string
{
    static $locale = null;
    if ($locale !== null) {
        return $locale;
    }
    $candidate = $_SESSION['lang'] ?? ($_COOKIE['wms_lang'] ?? '');
    if (!isset(available_langs()[$candidate])) {
        $candidate = 'zh_HK';
    }
    return $locale = $candidate;
}

function set_locale(string $lang): void
{
    if (!isset(available_langs()[$lang])) {
        $lang = 'en';
    }
    $_SESSION['lang'] = $lang;
    setcookie('wms_lang', $lang, [
        'expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax',
    ]);
    $_COOKIE['wms_lang'] = $lang;
}

function is_zh(): bool
{
    return locale() === 'zh_HK';
}

function normalize_text(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', $s));
}

/** Exact phrase lookup; returns the input when no translation exists. */
function tr(string $text): string
{
    static $dict = null;
    if ($dict === null) {
        $dict = require __DIR__ . '/lang/zh_HK.php';
    }
    $key = normalize_text($text);
    if (isset($dict[$key])) {
        return $dict[$key];
    }
    static $rules = null;
    if ($rules === null) {
        $rules = require __DIR__ . '/lang/zh_dynamic.php';
    }
    foreach ($rules as $rule) {
        if (preg_match($rule[0], $key, $m)) {
            $out = $rule[1];
            foreach ($m as $i => $v) {
                $out = str_replace('$' . $i, $v, $out);
            }
            return $out;
        }
    }
    return $key;
}

/** Translate a UI phrase for the active locale (used by PHP-rendered labels). */
function t(string $en, array $args = []): string
{
    $s = is_zh() ? tr($en) : $en;
    foreach ($args as $k => $v) {
        $s = str_replace('{' . $k . '}', (string) $v, $s);
    }
    return $s;
}

/** Message rules: dynamic server messages (flash / validation) that cannot be a fixed key. */
function tr_message_html(string $html): string
{
    if (!is_zh()) {
        return $html;
    }
    $plain = normalize_text(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
    static $rules = null;
    if ($rules === null) {
        $rules = require __DIR__ . '/lang/zh_messages.php';
    }
    foreach ($rules as $rule) {
        if (preg_match($rule[0], $plain, $m)) {
            $out = $rule[1];
            foreach ($m as $i => $v) {
                $out = str_replace('$' . $i, $v, $out);
            }
            return $out;
        }
    }
    return tr($plain);
}

/**
 * Localise a rendered HTML fragment: text nodes and the few user visible
 * attributes. Entity decoding happens before the lookup and the result is
 * re-encoded, so "&amp;" style keys are handled transparently.
 */
function localize_html(string $html): string
{
    if (!is_zh()) {
        return $html;
    }
    $html = preg_replace_callback(
        '/\b(placeholder|title|aria-label|data-confirm)="([^"]*)"/u',
        function ($m) {
            $decoded = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            $key = normalize_text($decoded);
            if ($key === '' || !preg_match('/[A-Za-z]/', $key)) {
                return $m[0];
            }
            $tr = tr($key);
            if ($tr === $key) {
                return $m[0];
            }
            return $m[1] . '="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
        },
        $html
    );
    return preg_replace_callback(
        '/>([^<>]+)</u',
        function ($m) {
            $raw = $m[1];
            $decoded = html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
            $key = normalize_text($decoded);
            if ($key === '' || !preg_match('/[A-Za-z]/', $key)) {
                return $m[0];
            }
            $tr = tr($key);
            if ($tr === $key) {
                return $m[0];
            }
            preg_match('/^(\s*)(.*?)(\s*)$/us', $raw, $w);
            return '>' . $w[1] . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . $w[3] . '<';
        },
        $html
    );
}
