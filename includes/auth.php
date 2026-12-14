<?php

require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/db.php';

function auth_admin_mobile(): string
{
    $cfg = app_config();
    return normalize_mobile((string) ($cfg['admin_mobile'] ?? '9999999999'));
}

function auth_admin_password(): string
{
    $cfg = app_config();
    return (string) ($cfg['admin_pass'] ?? 'admin123');
}

function auth_admin_name(): string
{
    $cfg = app_config();
    $name = trim((string) ($cfg['admin_name'] ?? 'Admin'));
    return $name !== '' ? $name : 'Admin';
}

function auth_user(): ?array
{
    app_session_start();
    $u = $_SESSION['auth'] ?? null;
    if (!is_array($u)) {
        return null;
    }

    // Stale session (before Role Master) — refresh once from DB
    if (!isset($u['permissions']) || !is_array($u['permissions']) || !isset($u['role_slug'])) {
        $uid = (int) ($u['user_id'] ?? 0);
        if ($uid > 0) {
            auth_refresh_session_user($uid);
            $u = $_SESSION['auth'] ?? null;
            return is_array($u) ? $u : null;
        }
        // Old admin session without user_id — force re-login
        unset($_SESSION['auth']);
        return null;
    }

    return $u;
}

/** Reload permissions/role into session from DB. */
function auth_refresh_session_user(int $userId): bool
{
    try {
        require_once __DIR__ . '/todos.php';
        require_once __DIR__ . '/roles.php';
        $pdo = db();
        ensure_todo_schema($pdo);
        ensure_role_schema($pdo);

        $st = $pdo->prepare(
            "SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.permissions AS role_permissions
             FROM task_users u
             LEFT JOIN app_roles r ON r.id = u.role_id AND r.status = 'active'
             WHERE u.id = ? AND u.status = 'active'
             LIMIT 1"
        );
        $st->execute([$userId]);
        $row = $st->fetch();
        if (!$row) {
            unset($_SESSION['auth']);
            return false;
        }

        $roleSlug = (string) ($row['role_slug'] ?? '');
        $roleName = (string) ($row['role_name'] ?? '');
        $permsRaw = $row['role_permissions'] ?? null;

        if ($roleSlug === '' && (string) ($row['role'] ?? '') === 'admin') {
            $adminRole = role_get_by_slug($pdo, 'admin');
            if ($adminRole) {
                $roleSlug = 'admin';
                $roleName = (string) $adminRole['name'];
                $permsRaw = $adminRole['permissions'];
            }
        }
        if ($roleSlug === '') {
            $userRole = role_get_by_slug($pdo, 'user');
            if ($userRole) {
                $roleSlug = 'user';
                $roleName = (string) $userRole['name'];
                $permsRaw = $userRole['permissions'];
            }
        }

        $permissions = role_merge_permissions(
            role_normalize_permissions($permsRaw ?? []),
            role_normalize_permissions($row['extra_permissions'] ?? [])
        );
        if ($roleSlug === 'admin' || (string) ($row['role'] ?? '') === 'admin') {
            $roleSlug = 'admin';
            $permissions = role_all_permissions_on();
        }

        app_session_start();
        $_SESSION['auth'] = [
            'role' => $roleSlug === 'admin' ? 'admin' : 'user',
            'role_slug' => $roleSlug,
            'role_name' => $roleName !== '' ? $roleName : $roleSlug,
            'role_id' => (int) ($row['role_id'] ?? 0),
            'permissions' => $permissions,
            'name' => (string) $row['name'],
            'user_id' => (int) $row['id'],
            'mobile' => (string) ($row['mobile'] ?? ''),
        ];
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

function auth_is_logged_in(): bool
{
    return auth_user() !== null;
}

function auth_permissions(): array
{
    $u = auth_user();
    if ($u === null) {
        return [];
    }
    $perms = $u['permissions'] ?? [];
    return is_array($perms) ? $perms : [];
}

function auth_can(string $permission): bool
{
    if (auth_is_admin()) {
        return true;
    }
    $perms = auth_permissions();
    return !empty($perms[$permission]);
}

function auth_is_admin(): bool
{
    $u = auth_user();
    if ($u === null) {
        return false;
    }
    if (($u['role_slug'] ?? '') === 'admin' || ($u['role'] ?? '') === 'admin') {
        return true;
    }
    require_once __DIR__ . '/roles.php';
    $perms = auth_permissions();
    if ($perms === []) {
        return false;
    }
    foreach (role_permission_keys() as $k) {
        if (empty($perms[$k])) {
            return false;
        }
    }
    return true;
}

function auth_is_task_user(): bool
{
    if (!auth_is_logged_in()) {
        return false;
    }
    if (auth_is_admin() || auth_can('other_tasks_manage') || auth_can('my_tasks') || auth_can('location') || auth_can('users')) {
        return false;
    }
    return !empty(auth_permissions()['other_tasks_assigned']);
}

function auth_user_id(): int
{
    $u = auth_user();
    return $u ? (int) ($u['user_id'] ?? 0) : 0;
}

function auth_task_user_id(): int
{
    if (!auth_is_logged_in() || auth_is_admin()) {
        return 0;
    }
    $perms = auth_permissions();
    if (!empty($perms['other_tasks_manage'])) {
        return 0;
    }
    return !empty($perms['other_tasks_assigned']) ? auth_user_id() : 0;
}

function auth_display_name(): string
{
    $u = auth_user();
    if ($u === null) {
        return '';
    }
    return (string) ($u['name'] ?? '');
}

function auth_role_name(): string
{
    $u = auth_user();
    return $u ? (string) ($u['role_name'] ?? '') : '';
}

function auth_login(PDO $pdo, string $mobile, string $password): array
{
    require_once __DIR__ . '/todos.php';
    require_once __DIR__ . '/roles.php';
    ensure_todo_schema($pdo);
    ensure_role_schema($pdo);

    $mobile = normalize_mobile($mobile);
    if ($mobile === '' || strlen($mobile) !== 10) {
        return ['ok' => false, 'error' => 'Enter 10-digit mobile'];
    }
    if ($password === '') {
        return ['ok' => false, 'error' => 'Password required'];
    }

    $st = $pdo->prepare(
        "SELECT u.*, r.name AS role_name, r.slug AS role_slug, r.permissions AS role_permissions
         FROM task_users u
         LEFT JOIN app_roles r ON r.id = u.role_id AND r.status = 'active'
         WHERE u.mobile = ? AND u.status = 'active'
         LIMIT 1"
    );
    $st->execute([$mobile]);
    $row = $st->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'Invalid mobile or password'];
    }

    $hash = (string) ($row['password_hash'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
        return ['ok' => false, 'error' => 'Invalid mobile or password'];
    }

    app_session_start();
    session_regenerate_id(true);
    if (!auth_refresh_session_user((int) $row['id'])) {
        return ['ok' => false, 'error' => 'Could not start session'];
    }

    return ['ok' => true, 'role' => (string) (auth_user()['role_slug'] ?? '')];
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
    if (auth_is_logged_in()) {
        return;
    }
    $next = $_SERVER['REQUEST_URI'] ?? 'login.php';
    header('Location: login.php?next=' . urlencode($next));
    exit;
}

function auth_require_perm(string $permission): void
{
    auth_require_login();
    if (auth_can($permission)) {
        return;
    }
    $home = auth_home_url();
    // Avoid redirect loops
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($home === $script || $home === 'login.php' || $home === 'logout.php') {
        header('Location: logout.php');
        exit;
    }
    header('Location: ' . $home);
    exit;
}

function auth_require_admin(): void
{
    auth_require_login();
    if (auth_is_admin()) {
        return;
    }
    header('Location: ' . auth_home_url());
    exit;
}

function auth_require_task_user(): void
{
    auth_require_login();
    $perms = auth_permissions();
    if (!empty($perms['other_tasks_assigned']) || auth_is_admin()) {
        return;
    }
    header('Location: ' . auth_home_url());
    exit;
}

function auth_home_url(): string
{
    if (!auth_is_logged_in()) {
        return 'login.php';
    }
    if (auth_is_admin() || auth_can('other_tasks_manage')) {
        return 'other_todos.php';
    }
    if (auth_can('my_tasks')) {
        return 'my_todos.php';
    }
    if (auth_can('location')) {
        return 'location.php';
    }
    if (auth_can('users')) {
        return 'users.php';
    }
    if (auth_can('roles')) {
        return 'roles.php';
    }
    if (auth_can('import_export')) {
        return 'templates.php';
    }
    if (!empty(auth_permissions()['other_tasks_assigned'])) {
        return 'user_tasks.php';
    }
    // Logged in but no usable access — break loops via logout
    return 'logout.php';
}
