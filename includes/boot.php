<?php

/**
 * Early bootstrap — optional debug for cPanel blank-page diagnosis.
 * Enable: in config/db.php set 'debug' => true
 * Disable after fixing (security).
 */
function app_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config/db.php';
        if (!is_array($cfg)) {
            $cfg = [];
        }
    }
    return $cfg;
}

function app_debug_enabled(): bool
{
    $cfg = app_config();
    return !empty($cfg['debug']);
}

function app_boot_errors(): void
{
    if (!app_debug_enabled()) {
        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        error_reporting(E_ALL);
        return;
    }
    ini_set('display_errors', '1');
    ini_set('display_startup_errors', '1');
    error_reporting(E_ALL);
}

function app_request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    $fwd = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    return $fwd === 'https';
}

/** Start session once with Secure / HttpOnly / SameSite cookies. */
function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = app_request_is_https();
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** Safe API error text — never leak paths/SQL when debug is off. */
function app_api_error_message(Throwable $e): string
{
    if (app_debug_enabled()) {
        return $e->getMessage();
    }
    return 'Server error. Please try again later.';
}

function app_render_fatal(Throwable $e): void
{
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }
    if (!app_debug_enabled()) {
        echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Error</title></head><body>';
        echo '<p>Server error. Please try again later.</p></body></html>';
        return;
    }
    $msg = htmlspecialchars($e->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $file = htmlspecialchars($e->getFile(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $line = (int) $e->getLine();
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>GaoMaja Error</title>';
    echo '<style>body{font-family:sans-serif;padding:24px;background:#f8f0f0;color:#311}';
    echo '.box{background:#fff;border:1px solid #e0b0b0;border-radius:10px;padding:16px;max-width:720px}';
    echo 'code{background:#f5e8e8;padding:2px 6px;border-radius:4px}</style></head><body>';
    echo '<div class="box"><h1>Server error (blank page fix)</h1>';
    echo '<p><strong>Message:</strong> ' . $msg . '</p>';
    echo '<p><strong>File:</strong> <code>' . $file . '</code> line <code>' . $line . '</code></p>';
    echo '<p>Check: PHP 8.1+, <code>config/db.php</code> live credentials, DB import, PDO MySQL.</p>';
    echo '<p>Turn off debug: set <code>debug => false</code> in <code>config/db.php</code>.</p>';
    echo '</div></body></html>';
}
