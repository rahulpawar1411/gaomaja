<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/location_save.php';

function ensure_tasks_schema(PDO $pdo): void
{
    ensure_users_schema($pdo);

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_projects (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          name VARCHAR(255) NOT NULL,
          note TEXT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'open',
          created_by INT UNSIGNED NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_app_projects_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_tasks (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          project_id INT UNSIGNED NULL,
          title VARCHAR(255) NOT NULL,
          note TEXT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'open',
          due_date DATE NULL,
          assigned_user_id INT UNSIGNED NULL,
          created_by INT UNSIGNED NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          KEY idx_app_tasks_project (project_id),
          KEY idx_app_tasks_status (status),
          KEY idx_app_tasks_assigned (assigned_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $cols = $pdo->query("SHOW COLUMNS FROM app_tasks LIKE 'project_id'")->fetchAll();
    if (!$cols) {
        $pdo->exec('ALTER TABLE app_tasks ADD COLUMN project_id INT UNSIGNED NULL AFTER id, ADD KEY idx_app_tasks_project (project_id)');
    }

    foreach (task_location_columns() as $column => $definition) {
        $exists = $pdo->query("SHOW COLUMNS FROM app_tasks LIKE " . $pdo->quote($column))->fetchAll();
        if (!$exists) {
            $pdo->exec("ALTER TABLE app_tasks ADD COLUMN `{$column}` {$definition}");
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_task_updates (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          task_id INT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NULL,
          work_date DATE NOT NULL,
          message TEXT NOT NULL,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          KEY idx_app_task_updates_task (task_id),
          KEY idx_app_task_updates_date (work_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_task_people (
          task_id INT UNSIGNED NOT NULL,
          user_id INT UNSIGNED NOT NULL,
          role VARCHAR(10) NOT NULL,
          PRIMARY KEY (task_id, user_id),
          KEY idx_app_task_people_user (user_id),
          KEY idx_app_task_people_role (role)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS app_task_update_files (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          update_id INT UNSIGNED NOT NULL,
          original_name VARCHAR(255) NOT NULL,
          stored_name VARCHAR(80) NOT NULL,
          mime VARCHAR(120) NOT NULL,
          file_size INT UNSIGNED NOT NULL DEFAULT 0,
          created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
          KEY idx_app_task_update_files_update (update_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "INSERT IGNORE INTO app_task_people (task_id, user_id, role)
         SELECT id, assigned_user_id, 'to'
         FROM app_tasks
         WHERE assigned_user_id IS NOT NULL AND assigned_user_id > 0"
    );

    $orphans = $pdo->query('SELECT * FROM app_tasks WHERE project_id IS NULL OR project_id = 0')->fetchAll();
    foreach ($orphans as $row) {
        $ins = $pdo->prepare(
            'INSERT INTO app_projects (name, note, status, created_by) VALUES (?, ?, ?, ?)'
        );
        $ins->execute([
            (string) $row['title'],
            $row['note'] ?? null,
            (string) ($row['status'] ?? 'open'),
            $row['created_by'] ?? null,
        ]);
        $projectId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE app_tasks SET project_id = ? WHERE id = ?')->execute([$projectId, (int) $row['id']]);
    }
}

/** @return array<string,string> */
function task_statuses(): array
{
    return [
        'open' => 'Open',
        'urgent' => 'Urgent',
        'high' => 'High',
        'completed' => 'Completed',
    ];
}

function task_status_valid(string $status): bool
{
    return isset(task_statuses()[$status]);
}

function task_status_label(string $status): string
{
    return task_statuses()[$status] ?? $status;
}

function tm_initials(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        return '?';
    }
    $parts = preg_split('/\s+/u', $name) ?: [];
    $first = mb_substr((string) ($parts[0] ?? ''), 0, 1, 'UTF-8');
    $last = count($parts) > 1 ? mb_substr((string) $parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first . $last, 'UTF-8');
}

function tm_due_label(?string $due, string $status = ''): string
{
    $due = task_due($due);
    if ($due === null) {
        return 'No due date';
    }
    $today = date('Y-m-d');
    if ($status !== 'completed' && $due < $today) {
        return 'Overdue · ' . $due;
    }
    if ($due === $today) {
        return 'Due today';
    }
    return 'Due ' . $due;
}

function tm_is_overdue(?string $due, string $status = ''): bool
{
    $due = task_due($due);
    return $due !== null && $status !== 'completed' && $due < date('Y-m-d');
}

function tm_progress(int $done, int $total): int
{
    if ($total <= 0) {
        return 0;
    }
    return (int) round(($done / $total) * 100);
}

function task_due(?string $due): ?string
{
    $due = trim((string) $due);
    if ($due === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
        return null;
    }
    return $due;
}

/** @return array<string,string> */
function task_location_columns(): array
{
    return [
        'loc_region' => 'VARCHAR(32) NULL',
        'loc_loksabha' => 'VARCHAR(32) NULL',
        'loc_district' => 'VARCHAR(32) NULL',
        'loc_vidhansabha' => 'VARCHAR(32) NULL',
        'loc_taluka' => 'VARCHAR(32) NULL',
        'loc_panchayat_samiti' => 'VARCHAR(32) NULL',
        'loc_zp_circle' => 'VARCHAR(64) NULL',
        'loc_gram_panchayat' => 'VARCHAR(32) NULL',
        'loc_village' => 'VARCHAR(32) NULL',
        'loc_level' => 'VARCHAR(32) NULL',
        'loc_path' => 'VARCHAR(500) NULL',
    ];
}

/** @return array<string,string> */
function task_location_levels(): array
{
    return [
        'region' => 'Region',
        'loksabha' => 'Lok Sabha',
        'district' => 'District',
        'vidhansabha' => 'Vidhan Sabha',
        'taluka' => 'Taluka',
        'panchayat_samiti' => 'Panchayat Samiti',
        'zp_circle' => 'ZP Circle',
        'gram_panchayat' => 'Gram Panchayat',
        'village' => 'Village',
    ];
}

/** @param array<string,mixed> $in @return array<string,string> */
function task_location_from_input(array $in): array
{
    $out = [];
    foreach (array_keys(task_location_levels()) as $level) {
        $out[$level] = trim((string) ($in['loc_' . $level] ?? $in[$level] ?? ''));
    }
    return $out;
}

/**
 * @param array<string,string> $codes
 * @return array{ok:bool,error?:string,codes?:array<string,string>,level?:?string,path?:?string}
 */
function task_location_resolve(PDO $pdo, array $codes): array
{
    $clean = [];
    $names = [];
    $level = null;
    foreach (array_keys(task_location_levels()) as $key) {
        $code = trim((string) ($codes[$key] ?? ''));
        $clean[$key] = $code;
        if ($code === '') {
            continue;
        }
        $row = location_row_by_code($pdo, $key, $code);
        if (!$row) {
            return ['ok' => false, 'error' => 'Selected location was not found in Location Master'];
        }
        $name = location_code_name($row);
        $names[] = $name !== '' ? $name : $code;
        $level = $key;
    }
    return [
        'ok' => true,
        'codes' => $clean,
        'level' => $level,
        'path' => $names ? implode(' → ', $names) : null,
    ];
}

function task_location_label(array $task): string
{
    $path = trim((string) ($task['loc_path'] ?? ''));
    return $path !== '' ? $path : 'No location';
}

/**
 * @param array<string,string> $codes
 */
function task_save_location(PDO $pdo, int $taskId, array $codes): array
{
    $resolved = task_location_resolve($pdo, $codes);
    if (empty($resolved['ok'])) {
        return $resolved;
    }
    $c = $resolved['codes'] ?? [];
    $pdo->prepare(
        'UPDATE app_tasks SET
            loc_region = ?, loc_loksabha = ?, loc_district = ?, loc_vidhansabha = ?, loc_taluka = ?,
            loc_panchayat_samiti = ?, loc_zp_circle = ?, loc_gram_panchayat = ?, loc_village = ?,
            loc_level = ?, loc_path = ?
         WHERE id = ?'
    )->execute([
        location_null((string) ($c['region'] ?? '')),
        location_null((string) ($c['loksabha'] ?? '')),
        location_null((string) ($c['district'] ?? '')),
        location_null((string) ($c['vidhansabha'] ?? '')),
        location_null((string) ($c['taluka'] ?? '')),
        location_null((string) ($c['panchayat_samiti'] ?? '')),
        location_null((string) ($c['zp_circle'] ?? '')),
        location_null((string) ($c['gram_panchayat'] ?? '')),
        location_null((string) ($c['village'] ?? '')),
        $resolved['level'] ?? null,
        $resolved['path'] ?? null,
        $taskId,
    ]);
    return ['ok' => true];
}

function task_assignee_id(PDO $pdo, int $userId): ?int
{
    if ($userId <= 0) {
        return null;
    }
    $row = app_user_get($pdo, $userId);
    if (!$row || ($row['status'] ?? '') !== 'active') {
        return null;
    }
    return $userId;
}

/** @param mixed $value @return list<int> */
function task_id_list($value): array
{
    if (!is_array($value)) {
        $value = $value === null || $value === '' ? [] : [$value];
    }
    $ids = [];
    foreach ($value as $item) {
        $id = (int) $item;
        if ($id > 0) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

/**
 * @param list<int> $ids
 * @return array{ok:bool,error?:string,ids?:list<int>}
 */
function task_active_user_ids(PDO $pdo, array $ids): array
{
    $clean = [];
    foreach (task_id_list($ids) as $id) {
        if (task_assignee_id($pdo, $id) === null) {
            return ['ok' => false, 'error' => 'One or more selected users are not active'];
        }
        $clean[] = $id;
    }
    return ['ok' => true, 'ids' => $clean];
}

function task_user_involved_sql(string $taskAlias, int $userId): string
{
    $userId = (int) $userId;
    return "EXISTS (
        SELECT 1 FROM app_task_people tp
        WHERE tp.task_id = {$taskAlias}.id AND tp.user_id = {$userId}
    )";
}

/**
 * @param list<int> $taskIds
 * @return array<int, array{to:list<array<string,mixed>>,cc:list<array<string,mixed>>}>
 */
function task_people_map(PDO $pdo, array $taskIds): array
{
    $taskIds = task_id_list($taskIds);
    $out = [];
    foreach ($taskIds as $taskId) {
        $out[$taskId] = ['to' => [], 'cc' => []];
    }
    if (!$taskIds) {
        return $out;
    }
    $in = implode(',', $taskIds);
    $rows = $pdo->query(
        "SELECT tp.task_id, tp.role, u.id, u.name, u.mobile
         FROM app_task_people tp
         INNER JOIN app_users u ON u.id = tp.user_id
         WHERE tp.task_id IN ({$in})
         ORDER BY u.name"
    )->fetchAll();
    foreach ($rows as $row) {
        $taskId = (int) $row['task_id'];
        $role = ($row['role'] ?? '') === 'cc' ? 'cc' : 'to';
        $out[$taskId][$role][] = [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'mobile' => (string) $row['mobile'],
        ];
    }
    return $out;
}

/** @param list<array<string,mixed>> $people */
function task_people_names(array $people, string $empty = 'None'): string
{
    $names = [];
    foreach ($people as $person) {
        $name = trim((string) ($person['name'] ?? ''));
        if ($name !== '') {
            $names[] = $name;
        }
    }
    return $names ? implode(', ', $names) : $empty;
}

/**
 * @param list<array<string,mixed>> $tasks
 * @return list<array<string,mixed>>
 */
function tasks_attach_people(PDO $pdo, array $tasks): array
{
    $ids = [];
    foreach ($tasks as $task) {
        $ids[] = (int) ($task['id'] ?? 0);
    }
    $map = task_people_map($pdo, $ids);
    foreach ($tasks as $i => $task) {
        $taskId = (int) ($task['id'] ?? 0);
        $to = $map[$taskId]['to'] ?? [];
        $cc = $map[$taskId]['cc'] ?? [];
        $tasks[$i]['to_people'] = $to;
        $tasks[$i]['cc_people'] = $cc;
        $tasks[$i]['to_names'] = task_people_names($to, 'Unassigned');
        $tasks[$i]['cc_names'] = task_people_names($cc, 'None');
        $tasks[$i]['assigned_name'] = $to ? (string) $to[0]['name'] : '';
        $tasks[$i]['assigned_user_id'] = $to ? (int) $to[0]['id'] : 0;
    }
    return $tasks;
}

/**
 * @param list<int> $toIds
 * @param list<int> $ccIds
 * @return array{ok:bool,error?:string}
 */
function task_save_people(PDO $pdo, int $taskId, array $toIds, array $ccIds): array
{
    $to = task_active_user_ids($pdo, $toIds);
    if (empty($to['ok'])) {
        return ['ok' => false, 'error' => $to['error'] ?? 'Unable to assign users'];
    }
    $cc = task_active_user_ids($pdo, $ccIds);
    if (empty($cc['ok'])) {
        return ['ok' => false, 'error' => $cc['error'] ?? 'Unable to assign users'];
    }
    $toIds = $to['ids'] ?? [];
    $ccIds = array_values(array_diff($cc['ids'] ?? [], $toIds));

    $pdo->prepare('DELETE FROM app_task_people WHERE task_id = ?')->execute([$taskId]);
    $ins = $pdo->prepare('INSERT INTO app_task_people (task_id, user_id, role) VALUES (?, ?, ?)');
    foreach ($toIds as $userId) {
        $ins->execute([$taskId, $userId, 'to']);
    }
    foreach ($ccIds as $userId) {
        $ins->execute([$taskId, $userId, 'cc']);
    }
    $pdo->prepare('UPDATE app_tasks SET assigned_user_id = ? WHERE id = ?')
        ->execute([$toIds[0] ?? null, $taskId]);
    return ['ok' => true];
}

/** @return list<array<string,mixed>> */
function task_assignable_users(PDO $pdo): array
{
    return $pdo->query(
        "SELECT id, name, mobile, role
         FROM app_users
         WHERE status = 'active'
         ORDER BY name"
    )->fetchAll();
}

function project_get(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM app_projects WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function project_can_access(PDO $pdo, array $project, array $me): bool
{
    if (($me['role'] ?? '') === 'admin' || (function_exists('auth_can_manage_projects') && auth_can_manage_projects())) {
        return true;
    }
    $userId = (int) ($me['id'] ?? 0);
    $st = $pdo->prepare(
        'SELECT 1 FROM app_tasks t WHERE t.project_id = ? AND ' . task_user_involved_sql('t', $userId) . ' LIMIT 1'
    );
    $st->execute([(int) $project['id']]);
    return (bool) $st->fetchColumn();
}

/**
 * @return list<array<string,mixed>>
 */
function projects_count(PDO $pdo, string $status = 'all', bool $admin = true, int $userId = 0): int
{
    $sql = 'SELECT COUNT(*) FROM app_projects p WHERE 1=1';
    $params = [];
    if (!$admin) {
        $sql .= ' AND EXISTS (SELECT 1 FROM app_tasks t WHERE t.project_id = p.id AND ' . task_user_involved_sql('t', $userId) . ')';
    }
    if ($status !== 'all' && task_status_valid($status)) {
        $sql .= ' AND p.status = ?';
        $params[] = $status;
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
}

function projects_list(PDO $pdo, string $status = 'all', bool $admin = true, int $userId = 0, int $limit = 0, int $offset = 0): array
{
    $taskScope = $admin ? '' : ' AND ' . task_user_involved_sql('t', $userId);
    $sql = "SELECT p.*,
                   (SELECT COUNT(*) FROM app_tasks t WHERE t.project_id = p.id{$taskScope}) AS task_count,
                   (SELECT COUNT(*) FROM app_tasks t WHERE t.project_id = p.id{$taskScope} AND t.status = 'completed') AS done_count,
                   (SELECT COUNT(*) FROM app_tasks t WHERE t.project_id = p.id{$taskScope} AND t.status IN ('urgent','high')) AS hot_count,
                   (SELECT COUNT(*) FROM app_tasks t WHERE t.project_id = p.id{$taskScope} AND t.status <> 'completed' AND t.due_date IS NOT NULL AND t.due_date < CURDATE()) AS overdue_count,
                   (SELECT MAX(tu.created_at)
                      FROM app_task_updates tu
                      INNER JOIN app_tasks t ON t.id = tu.task_id
                      WHERE t.project_id = p.id{$taskScope}) AS last_update
            FROM app_projects p
            WHERE 1=1";
    $params = [];
    if (!$admin) {
        $sql .= ' AND EXISTS (SELECT 1 FROM app_tasks t WHERE t.project_id = p.id AND ' . task_user_involved_sql('t', $userId) . ')';
    }
    if ($status !== 'all' && task_status_valid($status)) {
        $sql .= ' AND p.status = ?';
        $params[] = $status;
    }
    $sql .= " ORDER BY FIELD(p.status, 'urgent', 'high', 'open', 'completed'), p.id DESC";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, $offset);
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/**
 * @return array{projects:int,tasks:int,open:int,hot:int,overdue:int,done:int}
 */
function tm_dashboard_stats(PDO $pdo, bool $admin, int $userId): array
{
    $taskWhere = $admin ? '1=1' : task_user_involved_sql('app_tasks', $userId);
    $projectSql = $admin
        ? 'SELECT COUNT(*) FROM app_projects'
        : 'SELECT COUNT(DISTINCT t.project_id) FROM app_tasks t WHERE ' . task_user_involved_sql('t', $userId);
    return [
        'projects' => (int) $pdo->query($projectSql)->fetchColumn(),
        'tasks' => (int) $pdo->query("SELECT COUNT(*) FROM app_tasks WHERE {$taskWhere}")->fetchColumn(),
        'open' => (int) $pdo->query("SELECT COUNT(*) FROM app_tasks WHERE {$taskWhere} AND status = 'open'")->fetchColumn(),
        'hot' => (int) $pdo->query("SELECT COUNT(*) FROM app_tasks WHERE {$taskWhere} AND status IN ('urgent','high')")->fetchColumn(),
        'overdue' => (int) $pdo->query("SELECT COUNT(*) FROM app_tasks WHERE {$taskWhere} AND status <> 'completed' AND due_date IS NOT NULL AND due_date < CURDATE()")->fetchColumn(),
        'done' => (int) $pdo->query("SELECT COUNT(*) FROM app_tasks WHERE {$taskWhere} AND status = 'completed'")->fetchColumn(),
    ];
}

/**
 * @param list<int> $projectIds
 * @return array<int, list<array<string,mixed>>>
 */
function projects_task_previews(PDO $pdo, array $projectIds, bool $admin, int $userId): array
{
    $projectIds = array_values(array_filter(array_map('intval', $projectIds)));
    if (!$projectIds) {
        return [];
    }
    $in = implode(',', $projectIds);
    $sql = "SELECT t.id, t.project_id, t.title, t.status, t.due_date
            FROM app_tasks t
            WHERE t.project_id IN ({$in})";
    if (!$admin) {
        $sql .= ' AND ' . task_user_involved_sql('t', $userId);
    }
    $sql .= " ORDER BY FIELD(t.status, 'urgent', 'high', 'open', 'completed'), t.id DESC";
    $out = [];
    foreach ($pdo->query($sql)->fetchAll() as $row) {
        $pid = (int) $row['project_id'];
        if (!isset($out[$pid])) {
            $out[$pid] = [];
        }
        if (count($out[$pid]) < 3) {
            $out[$pid][] = $row;
        }
    }
    return $out;
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function project_create(PDO $pdo, string $name, string $note, string $status, int $createdBy): array
{
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Project name required'];
    }
    if (!task_status_valid($status)) {
        $status = 'open';
    }
    $st = $pdo->prepare('INSERT INTO app_projects (name, note, status, created_by) VALUES (?, ?, ?, ?)');
    $st->execute([$name, trim($note) !== '' ? trim($note) : null, $status, $createdBy > 0 ? $createdBy : null]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * @return array{ok:bool,error?:string}
 */
function project_update(PDO $pdo, int $id, string $name, string $note, string $status): array
{
    if (!project_get($pdo, $id)) {
        return ['ok' => false, 'error' => 'Project not found'];
    }
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Project name required'];
    }
    if (!task_status_valid($status)) {
        $status = 'open';
    }
    $pdo->prepare('UPDATE app_projects SET name = ?, note = ?, status = ? WHERE id = ?')
        ->execute([$name, trim($note) !== '' ? trim($note) : null, $status, $id]);
    return ['ok' => true];
}

function project_delete(PDO $pdo, int $id): void
{
    $st = $pdo->prepare('SELECT id FROM app_tasks WHERE project_id = ?');
    $st->execute([$id]);
    foreach ($st->fetchAll() as $row) {
        task_delete($pdo, (int) $row['id']);
    }
    $pdo->prepare('DELETE FROM app_projects WHERE id = ?')->execute([$id]);
}

function task_get(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        "SELECT t.*, p.name AS project_name
         FROM app_tasks t
         LEFT JOIN app_projects p ON p.id = t.project_id
         WHERE t.id = ?
         LIMIT 1"
    );
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $attached = tasks_attach_people($pdo, [$row]);
    return $attached[0];
}

function task_can_access(PDO $pdo, array $task, array $me): bool
{
    if (($me['role'] ?? '') === 'admin' || (function_exists('auth_can_manage_projects') && auth_can_manage_projects())) {
        return true;
    }
    $userId = (int) ($me['id'] ?? 0);
    if ($userId <= 0) {
        return false;
    }
    $st = $pdo->prepare('SELECT 1 FROM app_task_people WHERE task_id = ? AND user_id = ? LIMIT 1');
    $st->execute([(int) ($task['id'] ?? 0), $userId]);
    return (bool) $st->fetchColumn();
}

function tasks_count(PDO $pdo, int $projectId, string $status = 'all', int $assignedUserId = 0, bool $admin = true): int
{
    $sql = 'SELECT COUNT(*) FROM app_tasks t WHERE t.project_id = ?';
    $params = [$projectId];
    if (!$admin) {
        $sql .= ' AND ' . task_user_involved_sql('t', $assignedUserId);
    }
    if ($status !== 'all' && task_status_valid($status)) {
        $sql .= ' AND t.status = ?';
        $params[] = $status;
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
}

/**
 * @return list<array<string,mixed>>
 */
function tasks_list(PDO $pdo, int $projectId, string $status = 'all', int $assignedUserId = 0, bool $admin = true, int $limit = 0, int $offset = 0): array
{
    $sql = "SELECT t.*,
                   (SELECT COUNT(*) FROM app_task_updates tu WHERE tu.task_id = t.id) AS update_count,
                   (SELECT MAX(tu.created_at) FROM app_task_updates tu WHERE tu.task_id = t.id) AS last_update
            FROM app_tasks t
            WHERE t.project_id = ?";
    $params = [$projectId];
    if (!$admin) {
        $sql .= ' AND ' . task_user_involved_sql('t', $assignedUserId);
    }
    if ($status !== 'all' && task_status_valid($status)) {
        $sql .= ' AND t.status = ?';
        $params[] = $status;
    }
    $sql .= " ORDER BY FIELD(t.status, 'urgent', 'high', 'open', 'completed'), t.id DESC";
    if ($limit > 0) {
        $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, $offset);
    }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return tasks_attach_people($pdo, $st->fetchAll());
}

/**
 * @return array{ok:bool,error?:string,id?:int}
 */
function task_create(PDO $pdo, int $projectId, string $title, string $note, string $status, string $due, array $toIds, array $ccIds, int $createdBy, array $location = []): array
{
    if (!project_get($pdo, $projectId)) {
        return ['ok' => false, 'error' => 'Project not found'];
    }
    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Task title required'];
    }
    if (!task_status_valid($status)) {
        $status = 'open';
    }
    $st = $pdo->prepare(
        'INSERT INTO app_tasks (project_id, title, note, status, due_date, assigned_user_id, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $projectId,
        $title,
        trim($note) !== '' ? trim($note) : null,
        $status,
        task_due($due),
        null,
        $createdBy > 0 ? $createdBy : null,
    ]);
    $taskId = (int) $pdo->lastInsertId();
    $saved = task_save_people($pdo, $taskId, $toIds, $ccIds);
    if (empty($saved['ok'])) {
        task_delete($pdo, $taskId);
        return ['ok' => false, 'error' => $saved['error'] ?? 'Unable to assign users'];
    }
    $loc = task_save_location($pdo, $taskId, $location);
    if (empty($loc['ok'])) {
        task_delete($pdo, $taskId);
        return ['ok' => false, 'error' => $loc['error'] ?? 'Unable to save the location'];
    }
    return ['ok' => true, 'id' => $taskId];
}

/**
 * @return array{ok:bool,error?:string}
 */
function task_update(PDO $pdo, int $id, string $title, string $note, string $status, string $due, array $toIds, array $ccIds, array $location = []): array
{
    if (!task_get($pdo, $id)) {
        return ['ok' => false, 'error' => 'Task not found'];
    }
    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Task title required'];
    }
    if (!task_status_valid($status)) {
        $status = 'open';
    }
    $st = $pdo->prepare(
        'UPDATE app_tasks SET title = ?, note = ?, status = ?, due_date = ? WHERE id = ?'
    );
    $st->execute([
        $title,
        trim($note) !== '' ? trim($note) : null,
        $status,
        task_due($due),
        $id,
    ]);
    $people = task_save_people($pdo, $id, $toIds, $ccIds);
    if (empty($people['ok'])) {
        return $people;
    }
    return task_save_location($pdo, $id, $location);
}

function task_delete(PDO $pdo, int $id): void
{
    task_delete_update_files_for_task($pdo, $id);
    $pdo->prepare('DELETE FROM app_task_people WHERE task_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM app_task_updates WHERE task_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM app_tasks WHERE id = ?')->execute([$id]);
}

function task_update_upload_root(): string
{
    return dirname(__DIR__) . '/uploads/task_updates';
}

/** @return array<string,list<string>> */
function task_update_allowed_types(): array
{
    return [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/octet-stream',
        ],
    ];
}

function task_update_max_files(): int
{
    return 3;
}

function task_update_max_bytes(): int
{
    return 2 * 1024 * 1024;
}

/**
 * @param array<string,mixed> $files
 * @return list<array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function task_normalize_uploads(array $files): array
{
    if (!isset($files['name'])) {
        return [];
    }
    if (!is_array($files['name'])) {
        if ((int) ($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [];
        }
        return [[
            'name' => (string) ($files['name'] ?? ''),
            'type' => (string) ($files['type'] ?? ''),
            'tmp_name' => (string) ($files['tmp_name'] ?? ''),
            'error' => (int) ($files['error'] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($files['size'] ?? 0),
        ]];
    }

    $out = [];
    foreach ($files['name'] as $i => $name) {
        $error = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = [
            'name' => (string) $name,
            'type' => (string) ($files['type'][$i] ?? ''),
            'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
            'error' => $error,
            'size' => (int) ($files['size'][$i] ?? 0),
        ];
    }
    return $out;
}

/**
 * @param list<array{name:string,type:string,tmp_name:string,error:int,size:int}> $uploads
 * @return array{ok:bool,error?:string,files?:list<array{name:string,tmp_name:string,ext:string,mime:string,size:int}>}
 */
function task_validate_update_uploads(array $uploads): array
{
    if (count($uploads) > task_update_max_files()) {
        return ['ok' => false, 'error' => 'You can attach up to 3 files.'];
    }

    $allowed = task_update_allowed_types();
    $ready = [];
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($uploads as $file) {
        $error = (int) $file['error'];
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            return ['ok' => false, 'error' => 'Each file must be 2 MB or smaller.'];
        }
        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Unable to upload one of the selected files.'];
        }

        $original = basename(str_replace('\\', '/', (string) $file['name']));
        $ext = strtolower((string) pathinfo($original, PATHINFO_EXTENSION));
        if ($original === '' || !isset($allowed[$ext])) {
            return ['ok' => false, 'error' => 'Only image, PDF, and Excel files are allowed.'];
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > task_update_max_bytes()) {
            return ['ok' => false, 'error' => 'Each file must be 2 MB or smaller.'];
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            return ['ok' => false, 'error' => 'Unable to upload one of the selected files.'];
        }

        $mime = (string) $finfo->file((string) $file['tmp_name']);
        if (!in_array($mime, $allowed[$ext], true)) {
            return ['ok' => false, 'error' => 'Only image, PDF, and Excel files are allowed.'];
        }
        if (str_starts_with($mime, 'image/') && @getimagesize((string) $file['tmp_name']) === false) {
            return ['ok' => false, 'error' => 'One of the selected images is not valid.'];
        }

        $ready[] = [
            'name' => $original,
            'tmp_name' => (string) $file['tmp_name'],
            'ext' => $ext,
            'mime' => $mime !== '' ? $mime : (string) $file['type'],
            'size' => (int) $file['size'],
        ];
    }

    return ['ok' => true, 'files' => $ready];
}

function task_update_file_is_image(array $file): bool
{
    $mime = (string) ($file['mime'] ?? '');
    if (str_starts_with($mime, 'image/')) {
        return true;
    }
    $ext = strtolower((string) pathinfo((string) ($file['original_name'] ?? ''), PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
}

function task_update_file_path(array $file): string
{
    return task_update_upload_root()
        . '/' . (int) ($file['update_id'] ?? 0)
        . '/' . basename((string) ($file['stored_name'] ?? ''));
}

/**
 * @return array<string,mixed>|null
 */
function task_update_file_get(PDO $pdo, int $fileId): ?array
{
    $st = $pdo->prepare(
        "SELECT f.*, tu.task_id
         FROM app_task_update_files f
         INNER JOIN app_task_updates tu ON tu.id = f.update_id
         WHERE f.id = ?
         LIMIT 1"
    );
    $st->execute([$fileId]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * @param list<array<string,mixed>> $updates
 * @return list<array<string,mixed>>
 */
function task_updates_attach_files(PDO $pdo, array $updates): array
{
    if (!$updates) {
        return [];
    }
    $ids = [];
    foreach ($updates as $up) {
        $ids[] = (int) ($up['id'] ?? 0);
    }
    $ids = array_values(array_filter($ids));
    if (!$ids) {
        return $updates;
    }

    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare(
        "SELECT * FROM app_task_update_files WHERE update_id IN ($in) ORDER BY id ASC"
    );
    $st->execute($ids);
    $map = [];
    foreach ($st->fetchAll() as $row) {
        $map[(int) $row['update_id']][] = $row;
    }
    foreach ($updates as &$up) {
        $up['files'] = $map[(int) ($up['id'] ?? 0)] ?? [];
    }
    unset($up);
    return $updates;
}

/**
 * @param list<array{name:string,tmp_name:string,ext:string,mime:string,size:int}> $files
 * @return array{ok:bool,error?:string}
 */
function task_save_update_files(PDO $pdo, int $updateId, array $files): array
{
    if (!$files) {
        return ['ok' => true];
    }

    $dir = task_update_upload_root() . '/' . $updateId;
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Unable to store the uploaded files.'];
    }

    $ins = $pdo->prepare(
        'INSERT INTO app_task_update_files (update_id, original_name, stored_name, mime, file_size)
         VALUES (?, ?, ?, ?, ?)'
    );

    foreach ($files as $file) {
        $stored = bin2hex(random_bytes(16)) . '.' . $file['ext'];
        $dest = $dir . '/' . $stored;
        if (!move_uploaded_file($file['tmp_name'], $dest)) {
            task_delete_update_files($pdo, $updateId);
            return ['ok' => false, 'error' => 'Unable to store the uploaded files.'];
        }
        $ins->execute([$updateId, $file['name'], $stored, $file['mime'], $file['size']]);
    }

    return ['ok' => true];
}

function task_delete_update_files(PDO $pdo, int $updateId): void
{
    $st = $pdo->prepare('SELECT * FROM app_task_update_files WHERE update_id = ?');
    $st->execute([$updateId]);
    foreach ($st->fetchAll() as $file) {
        $path = task_update_file_path($file);
        if (is_file($path)) {
            @unlink($path);
        }
    }
    $pdo->prepare('DELETE FROM app_task_update_files WHERE update_id = ?')->execute([$updateId]);
    $dir = task_update_upload_root() . '/' . $updateId;
    if (is_dir($dir)) {
        @rmdir($dir);
    }
}

function task_delete_update_files_for_task(PDO $pdo, int $taskId): void
{
    $st = $pdo->prepare('SELECT id FROM app_task_updates WHERE task_id = ?');
    $st->execute([$taskId]);
    foreach ($st->fetchAll() as $row) {
        task_delete_update_files($pdo, (int) $row['id']);
    }
}

/**
 * @param list<array{name:string,type:string,tmp_name:string,error:int,size:int}> $uploads
 * @return array{ok:bool,error?:string,id?:int}
 */
function task_add_update(PDO $pdo, int $taskId, int $userId, string $message, string $workDate = '', array $uploads = []): array
{
    $message = trim($message);
    if ($message === '') {
        return ['ok' => false, 'error' => 'Daily update message required'];
    }

    $checked = task_validate_update_uploads($uploads);
    if (empty($checked['ok'])) {
        return ['ok' => false, 'error' => $checked['error'] ?? 'Unable to upload the selected files.'];
    }

    $date = task_due($workDate) ?? date('Y-m-d');
    $st = $pdo->prepare(
        'INSERT INTO app_task_updates (task_id, user_id, work_date, message) VALUES (?, ?, ?, ?)'
    );
    $st->execute([$taskId, $userId > 0 ? $userId : null, $date, $message]);
    $updateId = (int) $pdo->lastInsertId();

    $saved = task_save_update_files($pdo, $updateId, $checked['files'] ?? []);
    if (empty($saved['ok'])) {
        task_delete_update_files($pdo, $updateId);
        $pdo->prepare('DELETE FROM app_task_updates WHERE id = ?')->execute([$updateId]);
        return ['ok' => false, 'error' => $saved['error'] ?? 'Unable to store the uploaded files.'];
    }

    return ['ok' => true, 'id' => $updateId];
}

/** @return list<array<string,mixed>> */
function task_updates_list(PDO $pdo, int $taskId): array
{
    $st = $pdo->prepare(
        "SELECT tu.*, u.name AS user_name
         FROM app_task_updates tu
         LEFT JOIN app_users u ON u.id = tu.user_id
         WHERE tu.task_id = ?
         ORDER BY tu.work_date DESC, tu.created_at DESC, tu.id DESC"
    );
    $st->execute([$taskId]);
    return task_updates_attach_files($pdo, $st->fetchAll());
}
