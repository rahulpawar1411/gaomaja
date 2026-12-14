<?php

require_once __DIR__ . '/db.php';

/** Simple TODO statuses */
function todo_statuses(): array
{
    return [
        'open' => 'Open',
        'urgent' => 'Urgent',
        'high' => 'High priority',
        'completed' => 'Completed',
    ];
}

function todo_status_valid(string $status): bool
{
    return isset(todo_statuses()[$status]);
}

function todo_status_label(string $status): string
{
    $all = todo_statuses();
    return $all[$status] ?? $status;
}

/** Open work = not completed */
function todo_status_is_open_work(string $status): bool
{
    return $status !== 'completed';
}

function ensure_todo_schema(?PDO $pdo = null): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo = $pdo ?: db();

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS todo_projects (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(191) NOT NULL,
          note TEXT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'active',
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_todo_projects_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS todo_items (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          project_id INT UNSIGNED NOT NULL,
          title VARCHAR(255) NOT NULL,
          note TEXT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'open',
          due_date DATE NULL,
          sort_order INT NOT NULL DEFAULT 0,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_todo_items_project (project_id),
          KEY idx_todo_items_status (status),
          CONSTRAINT fk_todo_items_project
            FOREIGN KEY (project_id) REFERENCES todo_projects(id)
            ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS todo_item_chats (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          item_id INT UNSIGNED NOT NULL,
          work_date DATE NOT NULL,
          message TEXT NOT NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          KEY idx_todo_chats_item (item_id),
          KEY idx_todo_chats_date (work_date),
          CONSTRAINT fk_todo_chats_item
            FOREIGN KEY (item_id) REFERENCES todo_items(id)
            ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Older installs: add work_date if missing
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM todo_item_chats LIKE \'work_date\'')->fetchAll();
        if (!$cols) {
            $pdo->exec('ALTER TABLE todo_item_chats ADD COLUMN work_date DATE NULL AFTER item_id');
            $pdo->exec('UPDATE todo_item_chats SET work_date = DATE(created_at) WHERE work_date IS NULL');
            $pdo->exec('ALTER TABLE todo_item_chats MODIFY work_date DATE NOT NULL');
            $pdo->exec('ALTER TABLE todo_item_chats ADD KEY idx_todo_chats_date (work_date)');
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS task_users (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(191) NOT NULL,
          mobile VARCHAR(20) NULL,
          password_hash VARCHAR(255) NULL,
          role VARCHAR(20) NOT NULL DEFAULT 'user',
          status VARCHAR(20) NOT NULL DEFAULT 'active',
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_task_users_status (status),
          KEY idx_task_users_mobile (mobile),
          KEY idx_task_users_role (role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM task_users LIKE 'password_hash'")->fetchAll();
        if (!$cols) {
            $pdo->exec('ALTER TABLE task_users ADD COLUMN password_hash VARCHAR(255) NULL AFTER mobile');
        }
    } catch (Throwable $e) {
        // ignore
    }

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM task_users LIKE 'role'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                "ALTER TABLE task_users
                 ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'user' AFTER password_hash,
                 ADD KEY idx_task_users_role (role)"
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    require_once __DIR__ . '/roles.php';
    ensure_role_schema($pdo);

    // Seed default admin (mobile + password from config)
    try {
        $cfg = app_config();
        $adminMobile = normalize_mobile((string) ($cfg['admin_mobile'] ?? '9999999999'));
        $adminPass = (string) ($cfg['admin_pass'] ?? 'admin123');
        $adminName = trim((string) ($cfg['admin_name'] ?? 'Admin'));
        if ($adminName === '') {
            $adminName = 'Admin';
        }
        $adminRole = role_get_by_slug($pdo, 'admin');
        $adminRoleId = $adminRole ? (int) $adminRole['id'] : null;
        if ($adminMobile !== '' && strlen($adminMobile) === 10 && $adminPass !== '') {
            $chk = $pdo->prepare(
                "SELECT id FROM task_users
                 WHERE status = 'active'
                   AND (role = 'admin' OR role_id = ?)
                 LIMIT 1"
            );
            $chk->execute([$adminRoleId ?: 0]);
            if (!$chk->fetch()) {
                $byMobile = $pdo->prepare(
                    "SELECT id FROM task_users WHERE mobile = ? LIMIT 1"
                );
                $byMobile->execute([$adminMobile]);
                $existing = $byMobile->fetch();
                $hash = password_hash($adminPass, PASSWORD_DEFAULT);
                if ($existing) {
                    $pdo->prepare(
                        "UPDATE task_users
                         SET role = 'admin', role_id = ?, status = 'active',
                             password_hash = ?, name = ?
                         WHERE id = ?"
                    )->execute([$adminRoleId, $hash, $adminName, (int) $existing['id']]);
                } else {
                    $pdo->prepare(
                        "INSERT INTO task_users (name, mobile, password_hash, role, role_id, status)
                         VALUES (?, ?, ?, 'admin', ?, 'active')"
                    )->execute([$adminName, $adminMobile, $hash, $adminRoleId]);
                }
            }
        }
    } catch (Throwable $e) {
        // ignore seed errors
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS other_tasks (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          title VARCHAR(255) NOT NULL,
          note TEXT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'open',
          due_date DATE NULL,
          assigned_user_id INT UNSIGNED NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_other_tasks_status (status),
          KEY idx_other_tasks_user (assigned_user_id),
          CONSTRAINT fk_other_tasks_user
            FOREIGN KEY (assigned_user_id) REFERENCES task_users(id)
            ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Older installs: add assigned_user_id if missing
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM other_tasks LIKE 'assigned_user_id'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                'ALTER TABLE other_tasks
                 ADD COLUMN assigned_user_id INT UNSIGNED NULL AFTER due_date,
                 ADD KEY idx_other_tasks_user (assigned_user_id)'
            );
            try {
                $pdo->exec(
                    'ALTER TABLE other_tasks
                     ADD CONSTRAINT fk_other_tasks_user
                       FOREIGN KEY (assigned_user_id) REFERENCES task_users(id)
                       ON DELETE SET NULL'
                );
            } catch (Throwable $e) {
                // ignore if FK already exists / engine limits
            }
        }
    } catch (Throwable $e) {
        // ignore
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS other_task_dailies (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          task_id INT UNSIGNED NOT NULL,
          work_date DATE NOT NULL,
          message TEXT NOT NULL,
          submitted_by_user_id INT UNSIGNED NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          KEY idx_other_dailies_task (task_id),
          KEY idx_other_dailies_date (work_date),
          KEY idx_other_dailies_by (submitted_by_user_id),
          CONSTRAINT fk_other_dailies_task
            FOREIGN KEY (task_id) REFERENCES other_tasks(id)
            ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM other_task_dailies LIKE 'submitted_by_user_id'")->fetchAll();
        if (!$cols) {
            $pdo->exec(
                'ALTER TABLE other_task_dailies
                 ADD COLUMN submitted_by_user_id INT UNSIGNED NULL AFTER message,
                 ADD KEY idx_other_dailies_by (submitted_by_user_id)'
            );
        }
    } catch (Throwable $e) {
        // ignore
    }

    // Old "done" → "completed"
    try {
        $pdo->exec("UPDATE todo_items SET status = 'completed' WHERE status = 'done'");
    } catch (Throwable $e) {
        // ignore
    }

    $done = true;
}

/** @return list<array<string,mixed>> */
function todo_projects_list(PDO $pdo, bool $activeOnly = true): array
{
    ensure_todo_schema($pdo);
    $sql = "SELECT p.*,
              (SELECT COUNT(*) FROM todo_items t
                WHERE t.project_id = p.id AND t.status <> 'completed') AS open_cnt,
              (SELECT COUNT(*) FROM todo_items t WHERE t.project_id = p.id) AS total_cnt
            FROM todo_projects p";
    if ($activeOnly) {
        $sql .= " WHERE p.status = 'active'";
    }
    $sql .= " ORDER BY p.updated_at DESC, p.id DESC";
    return $pdo->query($sql)->fetchAll();
}

function todo_project_get(PDO $pdo, int $id): ?array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM todo_projects WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function todo_project_create(PDO $pdo, string $name, string $note = ''): array
{
    ensure_todo_schema($pdo);
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Project name required'];
    }
    $st = $pdo->prepare(
        "INSERT INTO todo_projects (name, note, status) VALUES (?, ?, 'active')"
    );
    $st->execute([$name, $note !== '' ? $note : null]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function todo_project_archive(PDO $pdo, int $id): array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare("UPDATE todo_projects SET status = 'archived' WHERE id = ?");
    $st->execute([$id]);
    return ['ok' => true];
}

/** @return list<array<string,mixed>> */
function todo_items_list(PDO $pdo, int $projectId, ?string $status = null): array
{
    ensure_todo_schema($pdo);
    $order = "FIELD(status,'urgent','high','open','completed'), sort_order ASC, id DESC";
    if ($status !== null && todo_status_valid($status)) {
        $st = $pdo->prepare(
            "SELECT * FROM todo_items
             WHERE project_id = ? AND status = ?
             ORDER BY {$order}"
        );
        $st->execute([$projectId, $status]);
    } else {
        $st = $pdo->prepare(
            "SELECT * FROM todo_items
             WHERE project_id = ?
             ORDER BY {$order}"
        );
        $st->execute([$projectId]);
    }
    return $st->fetchAll();
}

/** @return array<string,int> */
function todo_status_counts(PDO $pdo, int $projectId): array
{
    ensure_todo_schema($pdo);
    $counts = ['open' => 0, 'urgent' => 0, 'high' => 0, 'completed' => 0];
    $st = $pdo->prepare(
        "SELECT status, COUNT(*) AS cnt FROM todo_items WHERE project_id = ? GROUP BY status"
    );
    $st->execute([$projectId]);
    foreach ($st->fetchAll() as $row) {
        $s = (string) ($row['status'] ?? '');
        if (isset($counts[$s])) {
            $counts[$s] = (int) $row['cnt'];
        }
    }
    return $counts;
}

function todo_item_add(
    PDO $pdo,
    int $projectId,
    string $title,
    string $note = '',
    ?string $due = null,
    string $status = 'open'
): array {
    ensure_todo_schema($pdo);
    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Task title required'];
    }
    if (!todo_project_get($pdo, $projectId)) {
        return ['ok' => false, 'error' => 'Project not found'];
    }
    if (!todo_status_valid($status)) {
        $status = 'open';
    }
    if ($due !== null && $due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        $due = null;
    }
    $st = $pdo->prepare(
        "INSERT INTO todo_items (project_id, title, note, due_date, status)
         VALUES (?, ?, ?, ?, ?)"
    );
    $st->execute([
        $projectId,
        $title,
        $note !== '' ? $note : null,
        ($due !== null && $due !== '') ? $due : null,
        $status,
    ]);
    $pdo->prepare('UPDATE todo_projects SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$projectId]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function todo_item_get(PDO $pdo, int $id): ?array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM todo_items WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function todo_item_update(
    PDO $pdo,
    int $id,
    string $title,
    string $note = '',
    ?string $due = null,
    string $status = 'open'
): array {
    ensure_todo_schema($pdo);
    $item = todo_item_get($pdo, $id);
    if (!$item) {
        return ['ok' => false, 'error' => 'Task not found'];
    }
    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Task title required'];
    }
    if (!todo_status_valid($status)) {
        $status = 'open';
    }
    if ($due !== null && $due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        $due = null;
    }
    $st = $pdo->prepare(
        "UPDATE todo_items
         SET title = ?, note = ?, due_date = ?, status = ?
         WHERE id = ?"
    );
    $st->execute([
        $title,
        $note !== '' ? $note : null,
        ($due !== null && $due !== '') ? $due : null,
        $status,
        $id,
    ]);
    $pdo->prepare('UPDATE todo_projects SET updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([(int) $item['project_id']]);
    return ['ok' => true];
}

function todo_item_set_status(PDO $pdo, int $id, string $status): array
{
    ensure_todo_schema($pdo);
    if (!todo_status_valid($status)) {
        return ['ok' => false, 'error' => 'Invalid status'];
    }
    $st = $pdo->prepare('UPDATE todo_items SET status = ? WHERE id = ?');
    $st->execute([$status, $id]);
    return ['ok' => true];
}

function todo_item_delete(PDO $pdo, int $id): array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare('DELETE FROM todo_items WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true];
}

/** @return list<array<string,mixed>> Daily submissions, newest day first */
function todo_item_daily_list(PDO $pdo, int $itemId): array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare(
        'SELECT * FROM todo_item_chats
         WHERE item_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $st->execute([$itemId]);
    return $st->fetchAll();
}

function todo_item_daily_for_date(PDO $pdo, int $itemId, string $workDate): ?array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare(
        'SELECT * FROM todo_item_chats
         WHERE item_id = ? AND work_date = ?
         ORDER BY id DESC
         LIMIT 1'
    );
    $st->execute([$itemId, $workDate]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Submit / replace today's (or chosen day's) task update.
 */
function todo_item_daily_submit(
    PDO $pdo,
    int $itemId,
    string $message,
    ?string $workDate = null
): array {
    ensure_todo_schema($pdo);
    if (!todo_item_get($pdo, $itemId)) {
        return ['ok' => false, 'error' => 'Task not found'];
    }
    $message = trim($message);
    if ($message === '') {
        return ['ok' => false, 'error' => 'Today\'s update required'];
    }
    if (mb_strlen($message) > 2000) {
        return ['ok' => false, 'error' => 'Update too long'];
    }
    if ($workDate === null || $workDate === '') {
        $workDate = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
        return ['ok' => false, 'error' => 'Invalid date'];
    }

    $existing = todo_item_daily_for_date($pdo, $itemId, $workDate);
    if ($existing) {
        $st = $pdo->prepare(
            'UPDATE todo_item_chats
             SET message = ?, created_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        );
        $st->execute([$message, (int) $existing['id']]);
        return ['ok' => true, 'id' => (int) $existing['id'], 'updated' => true];
    }

    $st = $pdo->prepare(
        'INSERT INTO todo_item_chats (item_id, work_date, message) VALUES (?, ?, ?)'
    );
    $st->execute([$itemId, $workDate, $message]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'updated' => false];
}

/** ——— Task users (assignees) ——— */

/**
 * @param bool $activeOnly
 * @param bool $assigneesOnly role=user only (for task assign dropdowns)
 * @return list<array<string,mixed>>
 */
function task_users_list(PDO $pdo, bool $activeOnly = true, bool $assigneesOnly = false): array
{
    ensure_todo_schema($pdo);
    require_once __DIR__ . '/roles.php';
    ensure_role_schema($pdo);

    $sql = 'SELECT u.*, r.name AS role_label, r.slug AS role_slug
            FROM task_users u
            LEFT JOIN app_roles r ON r.id = u.role_id
            WHERE 1=1';
    if ($activeOnly) {
        $sql .= " AND u.status = 'active'";
    }
    if ($assigneesOnly) {
        $sql .= " AND (r.slug IS NULL OR r.slug <> 'admin') AND u.role <> 'admin'";
    }
    $sql .= ' ORDER BY r.name ASC, u.name ASC, u.id ASC';
    return $pdo->query($sql)->fetchAll();
}

function task_user_get(PDO $pdo, int $id): ?array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM task_users WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function task_user_create(
    PDO $pdo,
    string $name,
    string $mobile = '',
    string $password = '',
    ?int $roleId = null,
    array $extraPermissions = []
): array {
    ensure_todo_schema($pdo);
    require_once __DIR__ . '/roles.php';
    ensure_role_schema($pdo);

    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'User name required'];
    }
    $mobile = normalize_mobile($mobile);
    if ($mobile === '' || strlen($mobile) !== 10) {
        return ['ok' => false, 'error' => 'Mobile (10 digits) required for login'];
    }
    if (strlen($password) < 4) {
        return ['ok' => false, 'error' => 'Password min 4 characters'];
    }
    $dup = $pdo->prepare(
        "SELECT id FROM task_users WHERE mobile = ? AND status = 'active' LIMIT 1"
    );
    $dup->execute([$mobile]);
    if ($dup->fetch()) {
        return ['ok' => false, 'error' => 'Mobile already used'];
    }

    $role = null;
    if ($roleId !== null && $roleId > 0) {
        $role = role_get($pdo, $roleId);
    }
    if (!$role) {
        $role = role_get_by_slug($pdo, 'user');
    }
    if (!$role) {
        return ['ok' => false, 'error' => 'Role not found'];
    }
    $slug = (string) ($role['slug'] ?? 'user');
    $legacy = $slug === 'admin' ? 'admin' : 'user';
    $extraJson = role_permissions_encode($extraPermissions);

    $st = $pdo->prepare(
        "INSERT INTO task_users (name, mobile, password_hash, role, role_id, extra_permissions, status)
         VALUES (?, ?, ?, ?, ?, ?, 'active')"
    );
    $st->execute([
        $name,
        $mobile,
        password_hash($password, PASSWORD_DEFAULT),
        $legacy,
        (int) $role['id'],
        $extraJson,
    ]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function task_user_set_role(PDO $pdo, int $id, int $roleId): array
{
    ensure_todo_schema($pdo);
    require_once __DIR__ . '/roles.php';
    $role = role_get($pdo, $roleId);
    if (!$role) {
        return ['ok' => false, 'error' => 'Role not found'];
    }
    if (!task_user_get($pdo, $id)) {
        return ['ok' => false, 'error' => 'User not found'];
    }
    $slug = (string) ($role['slug'] ?? 'user');
    $legacy = $slug === 'admin' ? 'admin' : 'user';
    $st = $pdo->prepare('UPDATE task_users SET role_id = ?, role = ? WHERE id = ?');
    $st->execute([(int) $role['id'], $legacy, $id]);
    return ['ok' => true];
}

function task_user_set_extra_permissions(PDO $pdo, int $id, array $extraPermissions): array
{
    ensure_todo_schema($pdo);
    require_once __DIR__ . '/roles.php';
    ensure_role_schema($pdo);
    if (!task_user_get($pdo, $id)) {
        return ['ok' => false, 'error' => 'User not found'];
    }
    $st = $pdo->prepare('UPDATE task_users SET extra_permissions = ? WHERE id = ?');
    $st->execute([role_permissions_encode($extraPermissions), $id]);
    return ['ok' => true];
}

function task_user_set_password(PDO $pdo, int $id, string $password): array
{
    ensure_todo_schema($pdo);
    if (strlen($password) < 4) {
        return ['ok' => false, 'error' => 'Password min 4 characters'];
    }
    if (!task_user_get($pdo, $id)) {
        return ['ok' => false, 'error' => 'User not found'];
    }
    $st = $pdo->prepare('UPDATE task_users SET password_hash = ? WHERE id = ?');
    $st->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    return ['ok' => true];
}

function task_user_archive(PDO $pdo, int $id): array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare("UPDATE task_users SET status = 'archived' WHERE id = ?");
    $st->execute([$id]);
    return ['ok' => true];
}

/** ——— Other Tasks (no project) ——— */

/** @return list<array<string,mixed>> */
function other_tasks_list(PDO $pdo, ?string $status = null, ?int $assignedUserId = null): array
{
    ensure_todo_schema($pdo);
    $order = "FIELD(t.status,'urgent','high','open','completed'), t.id DESC";
    $sql = "SELECT t.*, u.name AS assigned_user_name
            FROM other_tasks t
            LEFT JOIN task_users u ON u.id = t.assigned_user_id
            WHERE 1=1";
    $params = [];
    if ($status !== null && todo_status_valid($status)) {
        $sql .= ' AND t.status = ?';
        $params[] = $status;
    }
    if ($assignedUserId !== null && $assignedUserId > 0) {
        $sql .= ' AND t.assigned_user_id = ?';
        $params[] = $assignedUserId;
    }
    $sql .= " ORDER BY {$order}";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** @return array<string,int> */
function other_tasks_status_counts(PDO $pdo): array
{
    ensure_todo_schema($pdo);
    $counts = ['open' => 0, 'urgent' => 0, 'high' => 0, 'completed' => 0];
    foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM other_tasks GROUP BY status') as $row) {
        $s = (string) ($row['status'] ?? '');
        if (isset($counts[$s])) {
            $counts[$s] = (int) $row['cnt'];
        }
    }
    return $counts;
}

function other_task_get(PDO $pdo, int $id): ?array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare(
        'SELECT t.*, u.name AS assigned_user_name
         FROM other_tasks t
         LEFT JOIN task_users u ON u.id = t.assigned_user_id
         WHERE t.id = ?
         LIMIT 1'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function other_task_add(
    PDO $pdo,
    string $title,
    string $note = '',
    ?string $due = null,
    string $status = 'open',
    ?int $assignedUserId = null
): array {
    ensure_todo_schema($pdo);
    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Task title required'];
    }
    if (!todo_status_valid($status)) {
        $status = 'open';
    }
    if ($due !== null && $due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        $due = null;
    }
    if ($assignedUserId !== null && $assignedUserId > 0) {
        if (!task_user_get($pdo, $assignedUserId)) {
            return ['ok' => false, 'error' => 'Assigned user not found'];
        }
    } else {
        $assignedUserId = null;
    }
    $st = $pdo->prepare(
        'INSERT INTO other_tasks (title, note, due_date, status, assigned_user_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $st->execute([
        $title,
        $note !== '' ? $note : null,
        ($due !== null && $due !== '') ? $due : null,
        $status,
        $assignedUserId,
    ]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function other_task_set_assignee(PDO $pdo, int $id, ?int $assignedUserId): array
{
    ensure_todo_schema($pdo);
    if ($assignedUserId !== null && $assignedUserId > 0) {
        if (!task_user_get($pdo, $assignedUserId)) {
            return ['ok' => false, 'error' => 'Assigned user not found'];
        }
    } else {
        $assignedUserId = null;
    }
    $st = $pdo->prepare('UPDATE other_tasks SET assigned_user_id = ? WHERE id = ?');
    $st->execute([$assignedUserId, $id]);
    return ['ok' => true];
}

function other_task_set_status(PDO $pdo, int $id, string $status): array
{
    ensure_todo_schema($pdo);
    if (!todo_status_valid($status)) {
        return ['ok' => false, 'error' => 'Invalid status'];
    }
    $st = $pdo->prepare('UPDATE other_tasks SET status = ? WHERE id = ?');
    $st->execute([$status, $id]);
    return ['ok' => true];
}

function other_task_delete(PDO $pdo, int $id): array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare('DELETE FROM other_tasks WHERE id = ?');
    $st->execute([$id]);
    return ['ok' => true];
}

/** @return list<array<string,mixed>> */
function other_task_daily_list(PDO $pdo, int $taskId): array
{
    ensure_todo_schema($pdo);
    $st = $pdo->prepare(
        'SELECT d.*, u.name AS submitted_by_name
         FROM other_task_dailies d
         LEFT JOIN task_users u ON u.id = d.submitted_by_user_id
         WHERE d.task_id = ?
         ORDER BY d.created_at DESC, d.id DESC'
    );
    $st->execute([$taskId]);
    return $st->fetchAll();
}

function other_task_daily_for_date(
    PDO $pdo,
    int $taskId,
    string $workDate,
    ?int $submittedByUserId = null
): ?array {
    ensure_todo_schema($pdo);
    if ($submittedByUserId !== null && $submittedByUserId > 0) {
        $st = $pdo->prepare(
            'SELECT * FROM other_task_dailies
             WHERE task_id = ? AND work_date = ? AND submitted_by_user_id = ?
             ORDER BY id DESC
             LIMIT 1'
        );
        $st->execute([$taskId, $workDate, $submittedByUserId]);
    } else {
        $st = $pdo->prepare(
            'SELECT * FROM other_task_dailies
             WHERE task_id = ? AND work_date = ? AND submitted_by_user_id IS NULL
             ORDER BY id DESC
             LIMIT 1'
        );
        $st->execute([$taskId, $workDate]);
    }
    $row = $st->fetch();
    return $row ?: null;
}

function other_task_daily_submit(
    PDO $pdo,
    int $taskId,
    string $message,
    ?string $workDate = null,
    ?int $submittedByUserId = null
): array {
    ensure_todo_schema($pdo);
    if (!other_task_get($pdo, $taskId)) {
        return ['ok' => false, 'error' => 'Task not found'];
    }
    $message = trim($message);
    if ($message === '') {
        return ['ok' => false, 'error' => 'Today\'s update required'];
    }
    if (mb_strlen($message) > 2000) {
        return ['ok' => false, 'error' => 'Update too long'];
    }
    if ($workDate === null || $workDate === '') {
        $workDate = date('Y-m-d');
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
        return ['ok' => false, 'error' => 'Invalid date'];
    }
    if ($submittedByUserId !== null && $submittedByUserId > 0) {
        if (!task_user_get($pdo, $submittedByUserId)) {
            return ['ok' => false, 'error' => 'Submitter not found'];
        }
    } else {
        $submittedByUserId = null;
    }

    $existing = other_task_daily_for_date($pdo, $taskId, $workDate, $submittedByUserId);
    if ($existing) {
        $st = $pdo->prepare(
            'UPDATE other_task_dailies
             SET message = ?, created_at = CURRENT_TIMESTAMP
             WHERE id = ?'
        );
        $st->execute([$message, (int) $existing['id']]);
        return ['ok' => true, 'id' => (int) $existing['id'], 'updated' => true];
    }

    $st = $pdo->prepare(
        'INSERT INTO other_task_dailies (task_id, work_date, message, submitted_by_user_id)
         VALUES (?, ?, ?, ?)'
    );
    $st->execute([$taskId, $workDate, $message, $submittedByUserId]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'updated' => false];
}
