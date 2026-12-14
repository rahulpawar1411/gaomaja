<?php

require_once __DIR__ . '/db.php';

/** Available access permissions (Role Master + user extra access) */
function role_permission_defs(): array
{
    return [
        'location' => 'Location',
        'users' => 'Users',
        'roles' => 'Role Master',
        'import_export' => 'Import / Export',
        'my_tasks' => 'My Tasks (projects)',
        'other_tasks_manage' => 'Other Tasks (full manage)',
        'other_tasks_assigned' => 'Assigned Tasks (daily update)',
    ];
}

/** Merge role defaults + extra user checkboxes (OR). */
function role_merge_permissions(array $rolePerms, array $extraPerms): array
{
    $base = role_normalize_permissions($rolePerms);
    $extra = role_normalize_permissions($extraPerms);
    foreach ($base as $k => $on) {
        if (!empty($extra[$k])) {
            $base[$k] = true;
        }
    }
    return $base;
}

/** HTML checkbox grid for permissions. */
function role_permissions_checkboxes(
    string $inputName,
    array $current = [],
    bool $disabled = false
): string {
    $defs = role_permission_defs();
    $current = role_normalize_permissions($current);
    $html = '<div class="gm-role-perms">';
    foreach ($defs as $key => $label) {
        $checked = !empty($current[$key]);
        $html .= '<label class="gm-role-perm">';
        $html .= '<input type="checkbox" name="' . e($inputName) . '[' . e($key) . ']" value="1"';
        if ($checked) {
            $html .= ' checked';
        }
        if ($disabled) {
            $html .= ' disabled';
        }
        $html .= '>';
        $html .= '<span>' . e($label) . '</span>';
        $html .= '</label>';
    }
    $html .= '</div>';
    return $html;
}

function role_permission_keys(): array
{
    return array_keys(role_permission_defs());
}

function role_normalize_permissions($raw): array
{
    $keys = role_permission_keys();
    $out = array_fill_keys($keys, false);
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $raw = $decoded;
        }
    }
    if (!is_array($raw)) {
        return $out;
    }
    // list form: ['location','users']
    if (array_is_list($raw)) {
        foreach ($raw as $k) {
            $k = (string) $k;
            if (isset($out[$k])) {
                $out[$k] = true;
            }
        }
        return $out;
    }
    foreach ($keys as $k) {
        $out[$k] = !empty($raw[$k]);
    }
    return $out;
}

function role_permissions_encode(array $perms): string
{
    $norm = role_normalize_permissions($perms);
    $list = [];
    foreach ($norm as $k => $on) {
        if ($on) {
            $list[] = $k;
        }
    }
    return json_encode($list, JSON_UNESCAPED_UNICODE);
}

function role_all_permissions_on(): array
{
    return array_fill_keys(role_permission_keys(), true);
}

function ensure_role_schema(?PDO $pdo = null): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = $pdo ?: db();

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_roles (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(191) NOT NULL,
          slug VARCHAR(64) NOT NULL,
          permissions TEXT NOT NULL,
          is_system TINYINT(1) NOT NULL DEFAULT 0,
          status VARCHAR(20) NOT NULL DEFAULT 'active',
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_app_roles_slug (slug),
          KEY idx_app_roles_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Seed default roles
    $defaults = [
        [
            'name' => 'Admin',
            'slug' => 'admin',
            'is_system' => 1,
            'permissions' => role_all_permissions_on(),
        ],
        [
            'name' => 'Manager',
            'slug' => 'manager',
            'is_system' => 0,
            'permissions' => [
                'location' => true,
                'users' => true,
                'roles' => false,
                'import_export' => true,
                'my_tasks' => true,
                'other_tasks_manage' => true,
                'other_tasks_assigned' => true,
            ],
        ],
        [
            'name' => 'IT',
            'slug' => 'it',
            'is_system' => 0,
            'permissions' => [
                'location' => true,
                'users' => false,
                'roles' => false,
                'import_export' => true,
                'my_tasks' => true,
                'other_tasks_manage' => false,
                'other_tasks_assigned' => true,
            ],
        ],
        [
            'name' => 'Operation Team',
            'slug' => 'operation',
            'is_system' => 0,
            'permissions' => [
                'location' => false,
                'users' => false,
                'roles' => false,
                'import_export' => false,
                'my_tasks' => true,
                'other_tasks_manage' => true,
                'other_tasks_assigned' => true,
            ],
        ],
        [
            'name' => 'Marketing Team',
            'slug' => 'marketing',
            'is_system' => 0,
            'permissions' => [
                'location' => false,
                'users' => false,
                'roles' => false,
                'import_export' => false,
                'my_tasks' => true,
                'other_tasks_manage' => false,
                'other_tasks_assigned' => true,
            ],
        ],
        [
            'name' => 'User',
            'slug' => 'user',
            'is_system' => 1,
            'permissions' => [
                'location' => false,
                'users' => false,
                'roles' => false,
                'import_export' => false,
                'my_tasks' => false,
                'other_tasks_manage' => false,
                'other_tasks_assigned' => true,
            ],
        ],
    ];

    $find = $pdo->prepare('SELECT id FROM app_roles WHERE slug = ? LIMIT 1');
    $ins = $pdo->prepare(
        "INSERT INTO app_roles (name, slug, permissions, is_system, status)
         VALUES (?, ?, ?, ?, 'active')"
    );
    foreach ($defaults as $d) {
        $find->execute([$d['slug']]);
        if (!$find->fetch()) {
            $ins->execute([
                $d['name'],
                $d['slug'],
                role_permissions_encode($d['permissions']),
                (int) $d['is_system'],
            ]);
        }
    }

    // task_users.role_id
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM task_users LIKE 'role_id'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                'ALTER TABLE task_users
                 ADD COLUMN role_id INT UNSIGNED NULL AFTER role,
                 ADD KEY idx_task_users_role_id (role_id)'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Extra access checkboxes per user (on top of role)
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM task_users LIKE 'extra_permissions'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                'ALTER TABLE task_users
                 ADD COLUMN extra_permissions TEXT NULL AFTER role_id'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Migrate legacy role string → role_id
    try {
        $pdo->exec(
            "UPDATE task_users u
             INNER JOIN app_roles r ON r.slug = IF(u.role = 'admin', 'admin', 'user')
             SET u.role_id = r.id
             WHERE u.role_id IS NULL"
        );
    } catch (Throwable $e) {
        // ignore
    }

    $done = true;
}

/** @return list<array<string,mixed>> */
function roles_list(PDO $pdo, bool $activeOnly = true): array
{
    ensure_role_schema($pdo);
    $sql = 'SELECT * FROM app_roles';
    if ($activeOnly) {
        $sql .= " WHERE status = 'active'";
    }
    $sql .= ' ORDER BY is_system DESC, name ASC, id ASC';
    $rows = $pdo->query($sql)->fetchAll();
    foreach ($rows as &$r) {
        $r['perms'] = role_normalize_permissions($r['permissions'] ?? '[]');
    }
    unset($r);
    return $rows;
}

function role_get(PDO $pdo, int $id): ?array
{
    ensure_role_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM app_roles WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $row['perms'] = role_normalize_permissions($row['permissions'] ?? '[]');
    return $row;
}

function role_get_by_slug(PDO $pdo, string $slug): ?array
{
    ensure_role_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM app_roles WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $row['perms'] = role_normalize_permissions($row['permissions'] ?? '[]');
    return $row;
}

function role_slugify(string $name): string
{
    $s = strtolower(trim($name));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    if ($s === '') {
        $s = 'role';
    }
    return substr($s, 0, 60);
}

function role_create(PDO $pdo, string $name, array $permissions): array
{
    ensure_role_schema($pdo);
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Role name required'];
    }
    $slug = role_slugify($name);
    $base = $slug;
    $n = 1;
    while (role_get_by_slug($pdo, $slug)) {
        $slug = substr($base, 0, 50) . '-' . $n;
        $n++;
        if ($n > 50) {
            return ['ok' => false, 'error' => 'Could not create unique role'];
        }
    }
    $st = $pdo->prepare(
        "INSERT INTO app_roles (name, slug, permissions, is_system, status)
         VALUES (?, ?, ?, 0, 'active')"
    );
    $st->execute([$name, $slug, role_permissions_encode($permissions)]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function role_update(PDO $pdo, int $id, string $name, array $permissions): array
{
    ensure_role_schema($pdo);
    $role = role_get($pdo, $id);
    if (!$role) {
        return ['ok' => false, 'error' => 'Role not found'];
    }
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Role name required'];
    }
    // Admin always keeps full access
    if (($role['slug'] ?? '') === 'admin') {
        $permissions = role_all_permissions_on();
    }
    $st = $pdo->prepare(
        'UPDATE app_roles SET name = ?, permissions = ? WHERE id = ?'
    );
    $st->execute([$name, role_permissions_encode($permissions), $id]);
    return ['ok' => true];
}

function role_archive(PDO $pdo, int $id): array
{
    ensure_role_schema($pdo);
    $role = role_get($pdo, $id);
    if (!$role) {
        return ['ok' => false, 'error' => 'Role not found'];
    }
    if (!empty($role['is_system'])) {
        return ['ok' => false, 'error' => 'System role archive nahi ho sakti'];
    }
    $used = $pdo->prepare(
        "SELECT COUNT(*) FROM task_users WHERE role_id = ? AND status = 'active'"
    );
    $used->execute([$id]);
    if ((int) $used->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'Role users pe assigned hai — pehle users change karo'];
    }
    $st = $pdo->prepare("UPDATE app_roles SET status = 'archived' WHERE id = ?");
    $st->execute([$id]);
    return ['ok' => true];
}
