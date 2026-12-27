<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/user_types.php';

function ensure_users_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_users (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(191) NOT NULL,
          mobile VARCHAR(20) NOT NULL,
          password_hash VARCHAR(255) NOT NULL,
          role VARCHAR(20) NOT NULL DEFAULT 'user',
          user_type VARCHAR(40) NOT NULL DEFAULT '',
          status VARCHAR(20) NOT NULL DEFAULT 'active',
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY uq_app_users_mobile (mobile),
          KEY idx_app_users_status (status),
          KEY idx_app_users_role (role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $typeCol = $pdo->query("SHOW COLUMNS FROM app_users LIKE 'user_type'")->fetch();
    if (!$typeCol) {
        $pdo->exec("ALTER TABLE app_users ADD COLUMN user_type VARCHAR(40) NOT NULL DEFAULT '' AFTER role");
    }

    $st = $pdo->prepare('SELECT id FROM app_users WHERE mobile = ? LIMIT 1');
    $st->execute(['9999999999']);
    if (!$st->fetchColumn()) {
        $ins = $pdo->prepare(
            'INSERT INTO app_users (name, mobile, password_hash, role, status) VALUES (?, ?, ?, ?, ?)'
        );
        $ins->execute([
            'Admin',
            '9999999999',
            password_hash('admin123', PASSWORD_DEFAULT),
            'admin',
            'active',
        ]);
    }
}

/** @return array<string,string> */
function app_user_types(PDO $pdo): array
{
    $out = [];
    foreach (user_types_list($pdo) as $row) {
        $out[(string) $row['slug']] = (string) $row['name'];
    }
    return $out;
}

function app_user_type_valid(PDO $pdo, string $type): bool
{
    return $type !== '' && user_type_by_slug($pdo, $type) !== null;
}

function app_user_type_label(PDO $pdo, string $type): string
{
    if ($type === '') {
        return '—';
    }
    $row = user_type_by_slug($pdo, $type);
    return $row ? (string) $row['name'] : $type;
}

function app_user_get(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM app_users WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function app_user_by_mobile(PDO $pdo, string $mobile): ?array
{
    $st = $pdo->prepare('SELECT * FROM app_users WHERE mobile = ? LIMIT 1');
    $st->execute([$mobile]);
    $row = $st->fetch();
    return $row ?: null;
}

function app_users_count(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM app_users')->fetchColumn();
}

/** @return list<array<string,mixed>> */
function app_users_list(PDO $pdo, int $limit = 0, int $offset = 0): array
{
    $sql = "SELECT id, name, mobile, role, user_type, status, created_at
         FROM app_users
         ORDER BY FIELD(role, 'admin', 'user'), FIELD(status, 'active', 'archived'), name";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, $offset);
    }
    return $pdo->query($sql)->fetchAll();
}

function app_user_valid_mobile(string $mobile): bool
{
    return (bool) preg_match('/^[0-9]{10}$/', $mobile);
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function app_user_create(PDO $pdo, string $name, string $mobile, string $password, string $userType = ''): array
{
    $name = trim($name);
    $mobile = normalize_mobile($mobile);
    $userType = trim($userType);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Name required'];
    }
    if (!app_user_valid_mobile($mobile)) {
        return ['ok' => false, 'error' => '10 digit mobile required'];
    }
    if (!app_user_type_valid($pdo, $userType)) {
        return ['ok' => false, 'error' => 'User type required'];
    }
    if (strlen($password) < 4) {
        return ['ok' => false, 'error' => 'Password must be at least 4 characters'];
    }
    if (app_user_by_mobile($pdo, $mobile)) {
        return ['ok' => false, 'error' => 'This mobile number is already registered'];
    }

    $st = $pdo->prepare(
        'INSERT INTO app_users (name, mobile, password_hash, role, user_type, status) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->execute([$name, $mobile, password_hash($password, PASSWORD_DEFAULT), 'user', $userType, 'active']);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * @return array{ok:bool,error?:string}
 */
function app_user_update(PDO $pdo, int $id, string $name, string $mobile, string $password, string $status, string $userType = ''): array
{
    $row = app_user_get($pdo, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'User not found'];
    }
    $name = trim($name);
    $mobile = normalize_mobile($mobile);
    $userType = trim($userType);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Name required'];
    }
    if (!app_user_valid_mobile($mobile)) {
        return ['ok' => false, 'error' => '10 digit mobile required'];
    }
    if ($userType === '' && ($row['role'] ?? '') === 'admin') {
        $userType = (string) ($row['user_type'] ?? '');
    } elseif (!app_user_type_valid($pdo, $userType)) {
        return ['ok' => false, 'error' => 'User type required'];
    }
    $other = app_user_by_mobile($pdo, $mobile);
    if ($other && (int) $other['id'] !== $id) {
        return ['ok' => false, 'error' => 'This mobile number is already registered'];
    }
    if (!in_array($status, ['active', 'archived'], true)) {
        $status = 'active';
    }
    if (($row['role'] ?? '') === 'admin') {
        $status = 'active';
    }

    if ($password !== '') {
        if (strlen($password) < 4) {
            return ['ok' => false, 'error' => 'Password must be at least 4 characters'];
        }
        $st = $pdo->prepare(
            'UPDATE app_users SET name = ?, mobile = ?, password_hash = ?, status = ?, user_type = ? WHERE id = ?'
        );
        $st->execute([$name, $mobile, password_hash($password, PASSWORD_DEFAULT), $status, $userType, $id]);
    } else {
        $st = $pdo->prepare('UPDATE app_users SET name = ?, mobile = ?, status = ?, user_type = ? WHERE id = ?');
        $st->execute([$name, $mobile, $status, $userType, $id]);
    }
    return ['ok' => true];
}

/**
 * @return array{ok:bool,error?:string}
 */
function app_user_archive(PDO $pdo, int $id): array
{
    $row = app_user_get($pdo, $id);
    if (!$row) {
        return ['ok' => false, 'error' => 'User not found'];
    }
    if (($row['role'] ?? '') === 'admin') {
        return ['ok' => false, 'error' => 'The admin account cannot be archived'];
    }
    $pdo->prepare("UPDATE app_users SET status = 'archived' WHERE id = ?")->execute([$id]);
    return ['ok' => true];
}
