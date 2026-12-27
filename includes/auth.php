<?php

require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/user_types.php';
require_once __DIR__ . '/tasks.php';

function auth_boot(): PDO
{
    $pdo = db();
    ensure_users_schema($pdo);
    ensure_user_types_schema($pdo);
    ensure_tasks_schema($pdo);
    return $pdo;
}

function auth_user(): ?array
{
    app_session_start();
    $u = $_SESSION['auth'] ?? null;
    return is_array($u) ? $u : null;
}

function auth_is_logged_in(): bool
{
    return auth_user() !== null;
}

function auth_is_admin(): bool
{
    $u = auth_user();
    return $u !== null && ($u['role'] ?? '') === 'admin';
}

/** @return list<string> */
function auth_permissions_for_user(PDO $pdo, array $row): array
{
    if (($row['role'] ?? '') === 'admin') {
        return array_keys(user_type_permission_defs());
    }
    $type = trim((string) ($row['user_type'] ?? ''));
    if ($type === '') {
        return user_type_default_permissions();
    }
    $role = user_type_by_slug($pdo, $type);
    if (!$role) {
        return user_type_default_permissions();
    }
    $permissions = user_type_normalize_permissions($role['permissions'] ?? '');
    return $permissions ?: user_type_default_permissions();
}

function auth_store_user(PDO $pdo, array $row): void
{
    app_session_start();
    $_SESSION['auth'] = [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'mobile' => (string) $row['mobile'],
        'role' => (string) $row['role'],
        'user_type' => (string) ($row['user_type'] ?? ''),
        'permissions' => auth_permissions_for_user($pdo, $row),
    ];
}

function auth_can(string $permission): bool
{
    if (auth_is_admin()) {
        return true;
    }
    $u = auth_user();
    if (!$u) {
        return false;
    }
    $permissions = user_type_normalize_permissions($u['permissions'] ?? []);
    if (in_array($permission, $permissions, true)) {
        return true;
    }
    if (!str_contains($permission, '.')) {
        return in_array($permission . '.read', $permissions, true);
    }
    return false;
}

function auth_can_manage_projects(): bool
{
    return auth_can('projects.create') || auth_can('projects.update') || auth_can('projects.delete');
}

function auth_home(): string
{
    $map = [
        'projects.read' => 'projects.php',
        'location.read' => 'location.php',
        'import_export.read' => 'templates.php',
        'roles.read' => 'roles.php',
        'users.read' => 'users.php',
    ];
    foreach ($map as $permission => $page) {
        if (auth_can($permission)) {
            return $page;
        }
    }
    return 'login.php';
}

function auth_refresh(): void
{
    $u = auth_user();
    if (!$u) {
        return;
    }
    $pdo = auth_boot();
    $row = app_user_get($pdo, (int) ($u['id'] ?? 0));
    if (!$row || ($row['status'] ?? '') !== 'active') {
        auth_logout();
        return;
    }
    auth_store_user($pdo, $row);
}

function auth_login(string $mobile, string $password): bool
{
    $pdo = auth_boot();
    $mobile = normalize_mobile($mobile);
    $row = app_user_by_mobile($pdo, $mobile);
    if (!$row || ($row['status'] ?? '') !== 'active') {
        return false;
    }
    if (!password_verify($password, (string) $row['password_hash'])) {
        return false;
    }
    app_session_start();
    session_regenerate_id(true);
    auth_store_user($pdo, $row);
    return true;
}

function auth_logout(): void
{
    app_session_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}

function auth_require_login(): void
{
    auth_refresh();
    if (auth_is_logged_in()) {
        return;
    }
    $next = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'location.php'));
    header('Location: login.php?next=' . urlencode($next));
    exit;
}

function auth_require_admin(): void
{
    auth_require_login();
    if (auth_is_admin()) {
        return;
    }
    header('Location: ' . auth_home());
    exit;
}

function auth_require_access(string $permission): void
{
    auth_require_login();
    if (auth_can($permission)) {
        return;
    }
    $home = auth_home();
    if ($home === 'login.php') {
        auth_logout();
    }
    header('Location: ' . $home);
    exit;
}

function auth_require_api(): void
{
    auth_refresh();
    if (auth_is_logged_in()) {
        return;
    }
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Login required', 'items' => []], JSON_UNESCAPED_UNICODE);
    exit;
}
