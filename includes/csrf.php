<?php

require_once __DIR__ . '/boot.php';

/**
 * CSRF token helpers (session-based).
 */
function csrf_token(): string
{
    app_session_start();
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Read token from POST, JSON body field, or X-CSRF-Token header.
 */
function csrf_request_token(?array $jsonBody = null): string
{
    if (isset($_POST['_csrf']) && is_string($_POST['_csrf'])) {
        return $_POST['_csrf'];
    }
    if (is_array($jsonBody) && isset($jsonBody['_csrf']) && is_string($jsonBody['_csrf'])) {
        return $jsonBody['_csrf'];
    }
    $hdr = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($hdr) ? $hdr : '';
}

function csrf_validate(?string $token = null, ?array $jsonBody = null): bool
{
    app_session_start();
    $expected = $_SESSION['_csrf'] ?? '';
    if (!is_string($expected) || $expected === '') {
        return false;
    }
    $got = $token ?? csrf_request_token($jsonBody);
    return is_string($got) && $got !== '' && hash_equals($expected, $got);
}

function csrf_require(?array $jsonBody = null): void
{
    if (csrf_validate(null, $jsonBody)) {
        return;
    }
    $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
        || str_starts_with($_SERVER['SCRIPT_NAME'] ?? '', '/gaomaja/api/')
        || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');

    if ($wantsJson) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token. Refresh the page.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    http_response_code(403);
    echo 'Invalid CSRF token. Go back and refresh the page.';
    exit;
}
