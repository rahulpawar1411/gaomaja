<?php

require_once __DIR__ . '/db.php';

function ensure_user_types_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_user_types (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          slug VARCHAR(80) NOT NULL,
          name VARCHAR(80) NOT NULL,
          permissions TEXT NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_app_user_types_slug (slug),
          UNIQUE KEY uq_app_user_types_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $permCol = $pdo->query("SHOW COLUMNS FROM app_user_types LIKE 'permissions'")->fetch();
    if (!$permCol) {
        $pdo->exec('ALTER TABLE app_user_types ADD COLUMN permissions TEXT NULL AFTER name');
    }

    $count = (int) $pdo->query('SELECT COUNT(*) FROM app_user_types')->fetchColumn();
    if ($count === 0) {
        $seed = [
            ['manager', 'Manager'],
            ['it', 'IT'],
            ['operation', 'Operation team'],
            ['marketing', 'Marketing team'],
        ];
        $default = user_type_permissions_encode(user_type_default_permissions());
        $ins = $pdo->prepare('INSERT INTO app_user_types (slug, name, permissions) VALUES (?, ?, ?)');
        foreach ($seed as $row) {
            $ins->execute([$row[0], $row[1], $default]);
        }
    }

    $rows = $pdo->query('SELECT id, permissions FROM app_user_types')->fetchAll();
    $upd = $pdo->prepare('UPDATE app_user_types SET permissions = ? WHERE id = ?');
    foreach ($rows as $row) {
        $normalized = user_type_normalize_permissions($row['permissions'] ?? '');
        if (!$normalized) {
            $normalized = user_type_default_permissions();
        }
        $encoded = user_type_permissions_encode($normalized);
        if ($encoded !== (string) ($row['permissions'] ?? '')) {
            $upd->execute([$encoded, (int) $row['id']]);
        }
    }
}

/**
 * @return list<array{key:string,label:string,ops:array<string,string>}>
 */
function user_type_permission_groups(): array
{
    return [
        [
            'key' => 'projects',
            'label' => 'Projects / Tasks',
            'ops' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        [
            'key' => 'location',
            'label' => 'Location',
            'ops' => ['create' => 'Create', 'read' => 'Read'],
        ],
        [
            'key' => 'import_export',
            'label' => 'Import / Export',
            'ops' => ['create' => 'Create', 'read' => 'Read'],
        ],
        [
            'key' => 'roles',
            'label' => 'Role Master',
            'ops' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
        [
            'key' => 'users',
            'label' => 'Users',
            'ops' => ['create' => 'Create', 'read' => 'Read', 'update' => 'Update', 'delete' => 'Delete'],
        ],
    ];
}

/** @return array<string,string> */
function user_type_permission_defs(): array
{
    $defs = [];
    foreach (user_type_permission_groups() as $group) {
        foreach ($group['ops'] as $op => $opLabel) {
            $defs[$group['key'] . '.' . $op] = $group['label'] . ' · ' . $opLabel;
        }
    }
    return $defs;
}

/** @return list<string> */
function user_type_default_permissions(): array
{
    return ['projects.read', 'location.read'];
}

/**
 * @param mixed $raw
 * @return list<string>
 */
function user_type_normalize_permissions($raw): array
{
    $keys = array_keys(user_type_permission_defs());
    if (is_string($raw) && $raw !== '') {
        $decoded = json_decode($raw, true);
        $raw = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($raw)) {
        $raw = [];
    }

    $legacy = [
        'projects' => ['projects.read'],
        'location' => ['location.read'],
        'location_add' => ['location.create', 'location.read'],
        'import_export' => ['import_export.create', 'import_export.read'],
        'roles' => ['roles.create', 'roles.read', 'roles.update', 'roles.delete'],
        'users' => ['users.create', 'users.read', 'users.update', 'users.delete'],
    ];

    $selected = [];
    foreach ($raw as $item) {
        if (!is_string($item) && !is_int($item)) {
            continue;
        }
        $item = (string) $item;
        if (isset($legacy[$item])) {
            foreach ($legacy[$item] as $mapped) {
                $selected[$mapped] = true;
            }
            continue;
        }
        if (in_array($item, $keys, true)) {
            $selected[$item] = true;
        }
    }

    foreach (user_type_permission_groups() as $group) {
        $prefix = $group['key'] . '.';
        $hasWrite = isset($selected[$prefix . 'create']) || isset($selected[$prefix . 'update']) || isset($selected[$prefix . 'delete']);
        if ($hasWrite && isset($group['ops']['read'])) {
            $selected[$prefix . 'read'] = true;
        }
    }

    $out = [];
    foreach ($keys as $key) {
        if (isset($selected[$key])) {
            $out[] = $key;
        }
    }
    return $out;
}

/** @param list<string> $permissions */
function user_type_permissions_encode(array $permissions): string
{
    return json_encode(array_values(user_type_normalize_permissions($permissions)), JSON_UNESCAPED_UNICODE) ?: '[]';
}

/** @param list<string>|string $permissions */
function user_type_permission_labels($permissions): string
{
    $normalized = user_type_normalize_permissions($permissions);
    $parts = [];
    foreach (user_type_permission_groups() as $group) {
        $ops = [];
        foreach (array_keys($group['ops']) as $op) {
            if (in_array($group['key'] . '.' . $op, $normalized, true)) {
                $ops[] = strtoupper(substr($op, 0, 1));
            }
        }
        if ($ops) {
            $parts[] = $group['label'] . ' (' . implode('', $ops) . ')';
        }
    }
    return $parts ? implode('; ', $parts) : 'No access';
}

function user_type_slug(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'type';
    }
    return substr($slug, 0, 70);
}

function user_type_unique_slug(PDO $pdo, string $name, int $ignoreId = 0): string
{
    $base = user_type_slug($name);
    $slug = $base;
    $n = 2;
    $st = $pdo->prepare('SELECT id FROM app_user_types WHERE slug = ? AND id <> ? LIMIT 1');
    while (true) {
        $st->execute([$slug, $ignoreId]);
        if (!$st->fetchColumn()) {
            return $slug;
        }
        $slug = substr($base, 0, 70) . '-' . $n;
        $n++;
    }
}

function user_type_get(PDO $pdo, int $id): ?array
{
    ensure_user_types_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM app_user_types WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function user_type_by_slug(PDO $pdo, string $slug): ?array
{
    ensure_user_types_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM app_user_types WHERE slug = ? LIMIT 1');
    $st->execute([$slug]);
    $row = $st->fetch();
    return $row ?: null;
}

function user_types_count(PDO $pdo): int
{
    ensure_user_types_schema($pdo);
    return (int) $pdo->query('SELECT COUNT(*) FROM app_user_types')->fetchColumn();
}

/** @return list<array<string,mixed>> */
function user_types_list(PDO $pdo, int $limit = 0, int $offset = 0): array
{
    ensure_user_types_schema($pdo);
    $sql = 'SELECT t.id, t.slug, t.name, t.permissions, t.created_at,
                (SELECT COUNT(*) FROM app_users u WHERE u.user_type = t.slug) AS user_count
            FROM app_user_types t
            ORDER BY t.name';
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, $offset);
    }
    return $pdo->query($sql)->fetchAll();
}

function user_type_name_taken(PDO $pdo, string $name, int $ignoreId = 0): bool
{
    $st = $pdo->prepare('SELECT id FROM app_user_types WHERE name = ? AND id <> ? LIMIT 1');
    $st->execute([$name, $ignoreId]);
    return (bool) $st->fetchColumn();
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function user_type_create(PDO $pdo, string $name, array $permissions = []): array
{
    ensure_user_types_schema($pdo);
    $name = trim($name);
    $permissions = user_type_normalize_permissions($permissions);
    if ($name === '') {
        return ['ok' => false, 'error' => 'User type name required'];
    }
    if (strlen($name) > 80) {
        return ['ok' => false, 'error' => 'User type name is too long'];
    }
    if (!$permissions) {
        return ['ok' => false, 'error' => 'Select at least one access option'];
    }
    if (user_type_name_taken($pdo, $name)) {
        return ['ok' => false, 'error' => 'This user type already exists'];
    }
    $st = $pdo->prepare('INSERT INTO app_user_types (slug, name, permissions) VALUES (?, ?, ?)');
    $st->execute([user_type_unique_slug($pdo, $name), $name, user_type_permissions_encode($permissions)]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * @return array{ok:bool,error?:string}
 */
function user_type_update(PDO $pdo, int $id, string $name, array $permissions = []): array
{
    $row = user_type_get($pdo, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'User type not found'];
    }
    $name = trim($name);
    $permissions = user_type_normalize_permissions($permissions);
    if ($name === '') {
        return ['ok' => false, 'error' => 'User type name required'];
    }
    if (strlen($name) > 80) {
        return ['ok' => false, 'error' => 'User type name is too long'];
    }
    if (!$permissions) {
        return ['ok' => false, 'error' => 'Select at least one access option'];
    }
    if (user_type_name_taken($pdo, $name, $id)) {
        return ['ok' => false, 'error' => 'This user type already exists'];
    }
    $st = $pdo->prepare('UPDATE app_user_types SET name = ?, permissions = ? WHERE id = ?');
    $st->execute([$name, user_type_permissions_encode($permissions), $id]);
    return ['ok' => true];
}

/**
 * @return array{ok:bool,error?:string}
 */
function user_type_delete(PDO $pdo, int $id): array
{
    $row = user_type_get($pdo, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'User type not found'];
    }
    if (user_types_count($pdo) <= 1) {
        return ['ok' => false, 'error' => 'At least one user type is required'];
    }
    $st = $pdo->prepare('SELECT COUNT(*) FROM app_users WHERE user_type = ?');
    $st->execute([(string) $row['slug']]);
    if ((int) $st->fetchColumn() > 0) {
        return ['ok' => false, 'error' => 'This user type is assigned to users. Update those users first.'];
    }
    $pdo->prepare('DELETE FROM app_user_types WHERE id = ?')->execute([$id]);
    return ['ok' => true];
}
