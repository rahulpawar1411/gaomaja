<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/roles.php';
require_once __DIR__ . '/csrf.php';

/** Fixed admin mobile — PIN नहीं, सिर्फ यह नंबर */
function auth_admin_mobile(): string
{
    return '1234567890';
}

function auth_start(): void
{
    require_once __DIR__ . '/boot.php';
    app_session_start();
    // Ensure CSRF token exists for forms / AJAX
    csrf_token();
}

/** Relative path to login.php from current script. */
function auth_login_url(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_contains($script, '/admin/')) {
        return '../login.php';
    }
    return 'login.php';
}

function ensure_admin_user(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    ensure_people_schema($pdo);

    // ADMIN पद (जरूरी हो तो)
    try {
        $pdo->prepare(
            "INSERT INTO roles (code, name_mr, name_en, name_full, level_no, unit_type, parent_code, gender_rule, sort_order)
             VALUES ('ADMIN', 'ॲडमिन', 'Admin', 'ॲडमिन (ADMIN)', 99, 'office', NULL, NULL, 0)
             ON DUPLICATE KEY UPDATE name_mr = VALUES(name_mr), name_full = VALUES(name_full)"
        )->execute();
    } catch (Throwable $e) {
        // ignore
    }

    $mobile = auth_admin_mobile();
    $st = $pdo->prepare("SELECT id FROM people WHERE mobile = ? LIMIT 1");
    $st->execute([$mobile]);
    if (!$st->fetch()) {
        $pdo->prepare(
            "INSERT INTO people (role_code, name, mobile, village_lgd, village_name, status)
             VALUES ('ADMIN', 'Admin', ?, '0', 'मुख्य कार्यालय', 'active')"
        )->execute([$mobile]);
    } else {
        $pdo->prepare("UPDATE people SET role_code = 'ADMIN', status = 'active', name = COALESCE(NULLIF(name,''), 'Admin') WHERE mobile = ?")
            ->execute([$mobile]);
    }
    $done = true;
}

function auth_user(): ?array
{
    auth_start();
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if ($cached !== null && (int) $cached['id'] === (int) $_SESSION['user_id']) {
        return $cached;
    }
    $st = db()->prepare(
        "SELECT p.*, r.name_mr AS role_name, r.name_full AS role_full, r.parent_code
         FROM people p
         LEFT JOIN roles r ON r.code = p.role_code
         WHERE p.id = ? AND p.status = 'active' LIMIT 1"
    );
    $st->execute([(int) $_SESSION['user_id']]);
    $cached = $st->fetch() ?: null;
    if (!$cached) {
        unset($_SESSION['user_id']);
    }
    return $cached ?: null;
}

function auth_is_admin(?array $user = null): bool
{
    $u = $user ?? auth_user();
    if (!$u) {
        return false;
    }
    return ($u['role_code'] ?? '') === 'ADMIN'
        || (string) ($u['mobile'] ?? '') === auth_admin_mobile();
}

function auth_require(): array
{
    $u = auth_user();
    if (!$u) {
        header('Location: ' . auth_login_url());
        exit;
    }
    return $u;
}

/** For JSON APIs — 401 instead of redirect. */
function auth_require_api(): array
{
    $u = auth_user();
    if (!$u) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Login आवश्यक'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return $u;
}

/** सिर्फ 10 अंक मोबाईल — PIN नहीं (+91 strip) */
function auth_login_by_mobile(string $mobile): array
{
    $pdo = db();
    ensure_people_schema($pdo);
    ensure_admin_user($pdo);

    $mobile = normalize_mobile($mobile);
    if (strlen($mobile) !== 10) {
        return ['ok' => false, 'error' => 'मोबाईल ठीक 10 अंकी असावा (+91 वेगळे)'];
    }

    $st = $pdo->prepare(
        "SELECT * FROM people WHERE mobile = ? AND status = 'active' LIMIT 1"
    );
    $st->execute([$mobile]);
    $row = $st->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'हा मोबाईल नोंदलेला नाही — आधी user जोडा'];
    }

    auth_start();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    return [
        'ok' => true,
        'id' => (int) $row['id'],
        'is_admin' => ($row['role_code'] ?? '') === 'ADMIN' || $mobile === auth_admin_mobile(),
    ];
}

function auth_logout(): void
{
    auth_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'] ?? '/',
            'domain' => $p['domain'] ?? '',
            'secure' => !empty($p['secure']),
            'httponly' => true,
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

/** Can $viewer see / assign work of $targetRole? */
function can_see_role(string $viewerRole, string $targetRole): bool
{
    if ($viewerRole === 'ADMIN') {
        return true;
    }
    if ($viewerRole === $targetRole) {
        return true;
    }
    $map = role_children_map();
    $kids = $map[$viewerRole] ?? [];
    return in_array($targetRole, $kids, true);
}

function can_assign_to(string $viewerRole, string $targetRole): bool
{
    if ($viewerRole === 'ADMIN') {
        return $targetRole !== 'ADMIN';
    }
    if ($viewerRole === $targetRole) {
        return false;
    }
    return can_see_role($viewerRole, $targetRole);
}

/** Can viewer edit / activate this person row? */
function can_manage_person(array $viewer, array $target): bool
{
    if (auth_is_admin($viewer)) {
        return ($target['role_code'] ?? '') !== 'ADMIN'
            || (int) ($viewer['id'] ?? 0) === (int) ($target['id'] ?? 0);
    }
    if ((int) ($viewer['id'] ?? 0) === (int) ($target['id'] ?? 0)) {
        return true; // self basic edit (name etc.) — status change limited elsewhere
    }
    return can_see_role((string) ($viewer['role_code'] ?? ''), (string) ($target['role_code'] ?? ''))
        && (string) ($viewer['role_code'] ?? '') !== (string) ($target['role_code'] ?? '');
}

/** Parent पद code for reporting senior dropdown. */
function role_parent_code(string $roleCode): ?string
{
    $r = role_by_code($roleCode);
    if (!$r) {
        return null;
    }
    $p = $r['parent_code'] ?? null;
    return $p !== null && $p !== '' ? (string) $p : null;
}
