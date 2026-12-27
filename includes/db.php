<?php

require_once __DIR__ . '/boot.php';
app_boot_errors();

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = app_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'] ?? '127.0.0.1',
        $cfg['port'] ?? '3306',
        $cfg['name'] ?? 'gaomaja',
        $cfg['charset'] ?? 'utf8mb4'
    );

    $pdo = new PDO($dsn, (string) ($cfg['user'] ?? ''), (string) ($cfg['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ]);

    return $pdo;
}

function levels(): array
{
    static $levels = null;
    if ($levels === null) {
        $levels = require __DIR__ . '/levels.php';
    }
    return $levels;
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Digits only, strip leading 91 / 0 — store as 10-digit India mobile. */
function normalize_mobile(?string $mobile): string
{
    $d = preg_replace('/\D+/', '', (string) $mobile);
    if (strlen($d) >= 12 && str_starts_with($d, '91')) {
        $d = substr($d, 2);
    }
    if (strlen($d) === 11 && str_starts_with($d, '0')) {
        $d = substr($d, 1);
    }
    return $d;
}

/** Display: +91 9876543210 */
function format_mobile(?string $mobile, string $empty = '—'): string
{
    $d = normalize_mobile($mobile);
    if ($d === '') {
        return $empty;
    }
    if (strlen($d) === 10) {
        return '+91 ' . $d;
    }
    return '+91 ' . $d;
}

/**
 * Mobile input with fixed +91 prefix.
 * Value shown/stored as 10 digits; DB save should use normalize_mobile().
 */
function mobile_input(string $id, string $name, ?string $value = null, array $attrs = []): string
{
    $required = !empty($attrs['required']);
    $disabled = !empty($attrs['disabled']);
    $placeholder = (string) ($attrs['placeholder'] ?? '10-digit number');
    $extra = (string) ($attrs['extra'] ?? '');
    $val = normalize_mobile($value);
    if (strlen($val) > 10) {
        $val = substr($val, -10);
    }
    $html = '<div class="mobile-input">';
    $html .= '<span class="mobile-prefix" aria-hidden="true">+91</span>';
    $html .= '<input type="tel" id="' . e($id) . '" name="' . e($name) . '"';
    $html .= ' class="mobile-input-field" maxlength="10" minlength="10" pattern="[0-9]{10}"';
    $html .= ' inputmode="numeric" autocomplete="tel" placeholder="' . e($placeholder) . '"';
    $html .= ' value="' . e($val) . '"';
    if ($required) {
        $html .= ' required';
    }
    if ($disabled) {
        $html .= ' disabled';
    }
    if ($extra !== '') {
        $html .= ' ' . $extra;
    }
    $html .= '>';
    $html .= '</div>';
    return $html;
}
