<?php

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/roles.php';
require_once __DIR__ . '/auth.php';

function ensure_tasks_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    ensure_people_schema($pdo);

    try {
        $pdo->exec("ALTER TABLE people ADD COLUMN pin_hash VARCHAR(255) DEFAULT NULL AFTER mobile");
    } catch (Throwable $e) {
        // exists
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS tasks (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      title VARCHAR(255) NOT NULL,
      detail TEXT DEFAULT NULL,
      status VARCHAR(32) NOT NULL DEFAULT 'new',
      assignor_id INT UNSIGNED NOT NULL,
      assignee_id INT UNSIGNED NOT NULL,
      due_date DATE DEFAULT NULL,
      village_lgd VARCHAR(32) DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      KEY idx_tasks_assignee (assignee_id),
      KEY idx_tasks_assignor (assignor_id),
      KEY idx_tasks_status (status),
      KEY idx_tasks_due (due_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS task_updates (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      task_id INT UNSIGNED NOT NULL,
      user_id INT UNSIGNED NOT NULL,
      note TEXT NOT NULL,
      work_date DATE NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      KEY idx_tu_task (task_id),
      KEY idx_tu_date (work_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    foreach ([
        "ALTER TABLE tasks ADD COLUMN priority VARCHAR(16) NOT NULL DEFAULT 'normal' AFTER detail",
        "ALTER TABLE tasks ADD COLUMN start_date DATE DEFAULT NULL AFTER priority",
        "ALTER TABLE task_updates ADD COLUMN update_kind VARCHAR(16) NOT NULL DEFAULT 'note' AFTER note",
        "ALTER TABLE task_updates ADD COLUMN remarks TEXT DEFAULT NULL AFTER update_kind",
        "ALTER TABLE task_updates ADD COLUMN photo_path VARCHAR(255) DEFAULT NULL AFTER remarks",
    ] as $alter) {
        try {
            $pdo->exec($alter);
        } catch (Throwable $e) {
            // exists
        }
    }
    try {
        $pdo->exec('ALTER TABLE tasks ADD KEY idx_tasks_priority (priority)');
    } catch (Throwable $e) {
        // exists
    }

    $done = true;
}

/**
 * Status codes kept stable for existing rows.
 * Labels match product language: Open / In Progress / Pending / Completed / Rejected
 */
function task_statuses(): array
{
    return [
        'new' => 'Open (खुले)',
        'in_progress' => 'In Progress (सुरू)',
        'stuck' => 'Pending (प्रलंबित)',
        'done' => 'Completed (पूर्ण)',
        'rejected' => 'Rejected (नाकारले)',
    ];
}

function task_status_label(string $code): string
{
    return task_statuses()[$code] ?? $code;
}

function task_priorities(): array
{
    return [
        'low' => 'Low (कमी)',
        'normal' => 'Normal (सामान्य)',
        'high' => 'High (उच्च)',
        'urgent' => 'Urgent (तातडीचे)',
    ];
}

function task_priority_label(string $code): string
{
    return task_priorities()[$code] ?? $code;
}

function task_status_sort_sql(string $alias = 't'): string
{
    return "FIELD({$alias}.status, 'stuck', 'urgent', 'new', 'in_progress', 'done', 'rejected')";
}

/** Profile / user-list stats for one person (as assignee). */
function person_task_stats(PDO $pdo, int $personId): array
{
    $st = $pdo->prepare(
        "SELECT
           COUNT(*) AS total,
           SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) AS done,
           SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) AS pending,
           SUM(CASE WHEN status = 'done' AND DATE(updated_at) = CURDATE() THEN 1 ELSE 0 END) AS today_done
         FROM tasks
         WHERE assignee_id = ?"
    );
    $st->execute([$personId]);
    $row = $st->fetch() ?: [];

    $ust = $pdo->prepare(
        "SELECT COUNT(DISTINCT task_id) FROM task_updates
         WHERE user_id = ? AND work_date = CURDATE()"
    );
    $ust->execute([$personId]);
    $todayWork = (int) $ust->fetchColumn();

    return [
        'total' => (int) ($row['total'] ?? 0),
        'done' => (int) ($row['done'] ?? 0),
        'pending' => (int) ($row['pending'] ?? 0),
        'today_done' => (int) ($row['today_done'] ?? 0),
        'today_work' => $todayWork,
    ];
}

/**
 * Visibility scope for task lists.
 * @return array{0:string,1:array} [whereSql, params]
 */
function tasks_visibility_where(array $user, string $scope = 'all'): array
{
    $uid = (int) $user['id'];
    $role = (string) $user['role_code'];
    $childRoles = role_children_map()[$role] ?? [];
    $isAdmin = function_exists('auth_is_admin') && auth_is_admin($user);

    if ($isAdmin && $scope === 'all') {
        return ['1=1', []];
    }

    if ($scope === 'mine') {
        return ['t.assignee_id = ?', [$uid]];
    }
    if ($scope === 'given') {
        return ['t.assignor_id = ?', [$uid]];
    }
    if ($scope === 'team') {
        if (!$childRoles) {
            return ['0=1', []];
        }
        $ph = implode(',', array_fill(0, count($childRoles), '?'));
        return ['t.assignee_id <> ? AND a.role_code IN (' . $ph . ')', array_merge([$uid], $childRoles)];
    }

    // default all (non-admin): own + given + child roles
    if ($childRoles) {
        $ph = implode(',', array_fill(0, count($childRoles), '?'));
        return [
            '(t.assignee_id = ? OR t.assignor_id = ? OR a.role_code IN (' . $ph . '))',
            array_merge([$uid, $uid], $childRoles),
        ];
    }
    return ['(t.assignee_id = ? OR t.assignor_id = ?)', [$uid, $uid]];
}

/**
 * Build WHERE + params for task filters (shared by count + page query).
 * @return array{0:string,1:list}
 */
function tasks_filter_where(array $user, array $filters): array
{
    $scope = $filters['scope'] ?? 'all';
    if (!in_array($scope, ['all', 'mine', 'given', 'team'], true)) {
        $scope = 'all';
    }
    [$visWhere, $params] = tasks_visibility_where($user, $scope);
    $where = [$visWhere];

    $status = trim((string) ($filters['status'] ?? ''));
    if ($status !== '' && isset(task_statuses()[$status])) {
        $where[] = 't.status = ?';
        $params[] = $status;
    }

    $biz = trim((string) ($filters['biz'] ?? ''));
    if ($biz !== '') {
        $where[] = 'a.biz_code = ?';
        $params[] = $biz;
    }

    $role = trim((string) ($filters['role'] ?? ''));
    if ($role !== '') {
        $where[] = 'a.role_code = ?';
        $params[] = $role;
    }

    $assigneeId = (int) ($filters['assignee_id'] ?? 0);
    if ($assigneeId > 0) {
        $where[] = 't.assignee_id = ?';
        $params[] = $assigneeId;
    }

    $assignorId = (int) ($filters['assignor_id'] ?? 0);
    if ($assignorId > 0) {
        $where[] = 't.assignor_id = ?';
        $params[] = $assignorId;
    }

    $village = trim((string) ($filters['village'] ?? ''));
    if ($village !== '') {
        $where[] = '(t.village_lgd = ? OR a.village_lgd = ? OR a.village_name LIKE ?)';
        $params[] = $village;
        $params[] = $village;
        $params[] = '%' . $village . '%';
    }

    $dueFrom = trim((string) ($filters['due_from'] ?? ''));
    if ($dueFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueFrom)) {
        $where[] = 't.due_date >= ?';
        $params[] = $dueFrom;
    }
    $dueTo = trim((string) ($filters['due_to'] ?? ''));
    if ($dueTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueTo)) {
        $where[] = 't.due_date <= ?';
        $params[] = $dueTo;
    }

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(t.title LIKE ? OR t.detail LIKE ? OR a.name LIKE ? OR o.name LIKE ? OR a.mobile LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }

    return [implode(' AND ', $where), $params];
}

/**
 * Paginated task search.
 * @return array{items:list,total:int,page:int,per_page:int,pages:int,counts:array}
 */
function tasks_search_page(PDO $pdo, array $user, array $filters = [], int $page = 1, int $perPage = 20): array
{
    $perPage = max(5, min(100, $perPage));
    $page = max(1, $page);
    [$whereSql, $params] = tasks_filter_where($user, $filters);

    $from = ' FROM tasks t
            JOIN people a ON a.id = t.assignee_id
            JOIN people o ON o.id = t.assignor_id
            LEFT JOIN roles ra ON ra.code = a.role_code
            WHERE ' . $whereSql;

    $cst = $pdo->prepare('SELECT COUNT(*)' . $from);
    $cst->execute($params);
    $total = (int) $cst->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $perPage;

    // status counts for current filter (all matching rows, not just page)
    $counts = ['new' => 0, 'in_progress' => 0, 'stuck' => 0, 'done' => 0, 'rejected' => 0];
    $cst2 = $pdo->prepare('SELECT t.status, COUNT(*) AS c' . $from . ' GROUP BY t.status');
    $cst2->execute($params);
    foreach ($cst2->fetchAll() as $row) {
        $s = $row['status'];
        if (isset($counts[$s])) {
            $counts[$s] = (int) $row['c'];
        } else {
            $counts[$s] = (int) $row['c'];
        }
    }

    $sql = 'SELECT t.*,
              a.name AS assignee_name, a.mobile AS assignee_mobile, a.role_code AS assignee_role,
              a.biz_code AS assignee_biz, a.village_name AS assignee_village,
              o.name AS assignor_name, o.role_code AS assignor_role,
              ra.name_full AS assignee_role_full
            ' . $from . '
            ORDER BY FIELD(t.status, \'stuck\', \'new\', \'in_progress\', \'done\', \'rejected\'),
                     FIELD(COALESCE(t.priority, \'normal\'), \'urgent\', \'high\', \'normal\', \'low\'),
                     (t.due_date IS NULL), t.due_date ASC, t.id DESC
            LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset;
    $st = $pdo->prepare($sql);
    $st->execute($params);

    return [
        'items' => $st->fetchAll(),
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'pages' => $pages,
        'counts' => $counts,
    ];
}

/**
 * @param array{
 *   scope?:string,status?:string,biz?:string,role?:string,
 *   assignee_id?:int,assignor_id?:int,q?:string,
 *   due_from?:string,due_to?:string,village?:string
 * } $filters
 */
function tasks_search(PDO $pdo, array $user, array $filters = []): array
{
    $res = tasks_search_page($pdo, $user, $filters, 1, 500);
    return $res['items'];
}

/** Tasks visible: own + given-by-me + child-pad team. */
function tasks_for_user(PDO $pdo, array $user, string $filter = 'all'): array
{
    return tasks_search($pdo, $user, ['scope' => $filter]);
}

function task_by_id(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        "SELECT t.*,
           a.name AS assignee_name, a.mobile AS assignee_mobile, a.role_code AS assignee_role,
           o.name AS assignor_name, o.role_code AS assignor_role,
           ra.name_full AS assignee_role_full
         FROM tasks t
         JOIN people a ON a.id = t.assignee_id
         JOIN people o ON o.id = t.assignor_id
         LEFT JOIN roles ra ON ra.code = a.role_code
         WHERE t.id = ? LIMIT 1"
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

function user_can_view_task(array $user, array $task): bool
{
    $uid = (int) $user['id'];
    if ((int) $task['assignee_id'] === $uid || (int) $task['assignor_id'] === $uid) {
        return true;
    }
    return can_see_role((string) $user['role_code'], (string) $task['assignee_role']);
}

/**
 * Message side for thread UI.
 * @return array{side:string,label:string,label_mr:string}
 *   side: assignee|admin|assignor|leader
 */
function task_update_side(array $update, array $task): array
{
    $uid = (int) ($update['user_id'] ?? 0);
    $role = strtoupper((string) ($update['role_code'] ?? ''));
    $assigneeId = (int) ($task['assignee_id'] ?? 0);
    $assignorId = (int) ($task['assignor_id'] ?? 0);

    if ($uid > 0 && $uid === $assigneeId) {
        return ['side' => 'assignee', 'label' => 'User', 'label_mr' => 'User / कार्यकर्ता'];
    }
    if ($role === 'ADMIN') {
        return ['side' => 'admin', 'label' => 'Admin', 'label_mr' => 'Admin'];
    }
    if ($uid > 0 && $uid === $assignorId) {
        return ['side' => 'assignor', 'label' => 'Leader', 'label_mr' => 'Leader / देणारे'];
    }
    return ['side' => 'leader', 'label' => 'Leader', 'label_mr' => 'Leader / वरिष्ठ'];
}

/**
 * Chronological thread: oldest first (compose box stays below in UI).
 * Each row includes side / side_label from task_update_side().
 */
function task_updates(PDO $pdo, int $taskId, ?array $task = null): array
{
    if ($task === null) {
        $task = task_by_id($pdo, $taskId) ?: [];
    }
    $st = $pdo->prepare(
        "SELECT u.*, p.name AS user_name, p.role_code
         FROM task_updates u
         JOIN people p ON p.id = u.user_id
         WHERE u.task_id = ?
         ORDER BY u.work_date ASC, u.id ASC"
    );
    $st->execute([$taskId]);
    $rows = $st->fetchAll() ?: [];
    foreach ($rows as &$u) {
        $meta = task_update_side($u, $task);
        $u['side'] = $meta['side'];
        $u['side_label'] = $meta['label'];
        $u['side_label_mr'] = $meta['label_mr'];
    }
    unset($u);
    return $rows;
}

/**
 * Build grouped user→tasks→updates from task rows.
 */
function group_tasks_by_assignee(PDO $pdo, array $rows): array
{
    $byUser = [];
    $taskIds = [];
    foreach ($rows as $t) {
        $aid = (int) $t['assignee_id'];
        if (!isset($byUser[$aid])) {
            $byUser[$aid] = [
                'user' => [
                    'id' => $aid,
                    'name' => $t['assignee_name'],
                    'mobile' => $t['assignee_mobile'],
                    'role_code' => $t['assignee_role'],
                    'role_full' => $t['assignee_role_full'],
                    'village_name' => $t['assignee_village'],
                ],
                'tasks' => [],
                'open_count' => 0,
                'done_count' => 0,
            ];
        }
        $tid = (int) $t['id'];
        $taskIds[] = $tid;
        $byUser[$aid]['tasks'][$tid] = [
            'id' => $tid,
            'title' => $t['title'],
            'detail' => $t['detail'],
            'status' => $t['status'],
            'due_date' => $t['due_date'],
            'created_at' => $t['created_at'],
            'updated_at' => $t['updated_at'] ?? null,
            'assignor_name' => $t['assignor_name'] ?? null,
            'updates' => [],
            'update_count' => 0,
            'last_update' => null,
        ];
        if ($t['status'] === 'done') {
            $byUser[$aid]['done_count']++;
        } else {
            $byUser[$aid]['open_count']++;
        }
    }

    if ($taskIds) {
        $taskIds = array_values(array_unique($taskIds));
        $ph = implode(',', array_fill(0, count($taskIds), '?'));
        $ust = $pdo->prepare(
            "SELECT u.task_id, u.note, u.work_date, u.created_at, u.user_id,
                    p.name AS user_name, p.role_code
             FROM task_updates u
             JOIN people p ON p.id = u.user_id
             WHERE u.task_id IN ({$ph})
             ORDER BY u.work_date DESC, u.id DESC"
        );
        $ust->execute($taskIds);
        foreach ($ust->fetchAll() as $up) {
            $tid = (int) $up['task_id'];
            foreach ($byUser as &$g) {
                if (!isset($g['tasks'][$tid])) {
                    continue;
                }
                $g['tasks'][$tid]['update_count']++;
                if ($g['tasks'][$tid]['last_update'] === null) {
                    $g['tasks'][$tid]['last_update'] = [
                        'note' => $up['note'],
                        'work_date' => $up['work_date'],
                        'user_name' => $up['user_name'],
                        'role_code' => $up['role_code'],
                    ];
                }
                if (count($g['tasks'][$tid]['updates']) < 5) {
                    $g['tasks'][$tid]['updates'][] = [
                        'note' => $up['note'],
                        'work_date' => $up['work_date'],
                        'user_name' => $up['user_name'],
                        'role_code' => $up['role_code'],
                        'created_at' => $up['created_at'],
                    ];
                }
            }
            unset($g);
        }
    }

    foreach ($byUser as &$g) {
        $g['tasks'] = array_values($g['tasks']);
    }
    unset($g);

    return array_values($byUser);
}

/**
 * Users I gave tasks to — with status + latest updates (for Open).
 * Super Admin: सर्व assignees ज्यांना कोणीही काम दिले.
 */
function given_task_users(PDO $pdo, array $user, ?int $focusAssigneeId = null): array
{
    $uid = (int) $user['id'];
    $isAdmin = function_exists('auth_is_admin') && auth_is_admin($user);

    $sql = "SELECT t.*,
              a.id AS assignee_id, a.name AS assignee_name, a.mobile AS assignee_mobile,
              a.role_code AS assignee_role, a.village_name AS assignee_village,
              ra.name_full AS assignee_role_full,
              o.name AS assignor_name
            FROM tasks t
            JOIN people a ON a.id = t.assignee_id
            JOIN people o ON o.id = t.assignor_id
            LEFT JOIN roles ra ON ra.code = a.role_code
            WHERE ";
    $params = [];
    if ($isAdmin) {
        $sql .= '1=1';
    } else {
        $sql .= 't.assignor_id = ?';
        $params[] = $uid;
    }
    if ($focusAssigneeId) {
        $sql .= ' AND t.assignee_id = ?';
        $params[] = $focusAssigneeId;
    }
    $sql .= " ORDER BY
              CASE WHEN a.role_code = 'ADMIN' THEN 0 ELSE 1 END,
              a.name,
              FIELD(t.status, 'new', 'in_progress', 'stuck', 'done'),
              t.id DESC";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();
    return group_tasks_by_assignee($pdo, $rows);
}
