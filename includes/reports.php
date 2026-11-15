<?php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/tasks.php';
require_once __DIR__ . '/biz.php';

/**
 * People IDs visible to viewer (hierarchy). Admin = all non-filter.
 * @return array{0:?list<int>,1:bool} [ids or null for all, isAdmin]
 */
function reports_scope_ids(PDO $pdo, array $viewer): array
{
    if (auth_is_admin($viewer)) {
        return [null, true];
    }
    $kids = role_children_map()[$viewer['role_code']] ?? [];
    $params = [(int) $viewer['id']];
    $sql = 'SELECT id FROM people WHERE status IN (\'active\',\'inactive\') AND (id = ?';
    if ($kids) {
        $ph = implode(',', array_fill(0, count($kids), '?'));
        $sql .= " OR role_code IN ({$ph})";
        $params = array_merge($params, $kids);
    }
    $sql .= ')';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return [array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), false];
}

/**
 * @param array{
 *   date_from?:string,date_to?:string,region?:string,district?:string,
 *   taluka?:string,village?:string,role?:string,biz?:string,user_id?:int
 * } $f
 * @return array{0:string,1:list} people WHERE + params (alias p)
 */
function reports_people_where(array $f, ?array $scopeIds): array
{
    $where = ["p.role_code <> 'ADMIN'"];
    $params = [];

    if ($scopeIds !== null) {
        if (!$scopeIds) {
            return ['1=0', []];
        }
        $ph = implode(',', array_fill(0, count($scopeIds), '?'));
        $where[] = "p.id IN ({$ph})";
        $params = array_merge($params, $scopeIds);
    }

    $region = trim((string) ($f['region'] ?? ''));
    if ($region !== '') {
        $where[] = 'p.region_code = ?';
        $params[] = $region;
    }
    $district = trim((string) ($f['district'] ?? ''));
    if ($district !== '') {
        $where[] = 'p.district_code = ?';
        $params[] = $district;
    }
    $taluka = trim((string) ($f['taluka'] ?? ''));
    if ($taluka !== '') {
        $where[] = 'p.taluka_code = ?';
        $params[] = $taluka;
    }
    $village = trim((string) ($f['village'] ?? ''));
    if ($village !== '') {
        $where[] = '(p.village_lgd = ? OR p.village_name LIKE ?)';
        $params[] = $village;
        $params[] = '%' . $village . '%';
    }
    $role = trim((string) ($f['role'] ?? ''));
    if ($role !== '') {
        $where[] = 'p.role_code = ?';
        $params[] = $role;
    }
    $biz = trim((string) ($f['biz'] ?? ''));
    if ($biz !== '') {
        $where[] = 'p.biz_code = ?';
        $params[] = $biz;
    }
    $uid = (int) ($f['user_id'] ?? 0);
    if ($uid > 0) {
        $where[] = 'p.id = ?';
        $params[] = $uid;
    }

    return [implode(' AND ', $where), $params];
}

function reports_date_ok(string $d): bool
{
    return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
}

/**
 * Summary KPI for filtered people + related tasks/notes in date range.
 */
function reports_summary(PDO $pdo, array $f, ?array $scopeIds): array
{
    [$pw, $pp] = reports_people_where($f, $scopeIds);
    $st = $pdo->prepare(
        "SELECT
           COUNT(*) AS total_users,
           SUM(CASE WHEN p.status = 'active' THEN 1 ELSE 0 END) AS active_users,
           SUM(CASE WHEN p.status <> 'active' THEN 1 ELSE 0 END) AS inactive_users
         FROM people p
         WHERE {$pw}"
    );
    $st->execute($pp);
    $users = $st->fetch() ?: [];

    $dateFrom = trim((string) ($f['date_from'] ?? ''));
    $dateTo = trim((string) ($f['date_to'] ?? ''));
    if (!reports_date_ok($dateFrom)) {
        $dateFrom = '';
    }
    if (!reports_date_ok($dateTo)) {
        $dateTo = '';
    }

    $taskWhere = ["EXISTS (SELECT 1 FROM people p WHERE p.id = t.assignee_id AND {$pw})"];
    $taskParams = $pp;
    if ($dateFrom !== '') {
        $taskWhere[] = 'DATE(t.created_at) >= ?';
        $taskParams[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $taskWhere[] = 'DATE(t.created_at) <= ?';
        $taskParams[] = $dateTo;
    }
    $tw = implode(' AND ', $taskWhere);
    $tst = $pdo->prepare(
        "SELECT
           COUNT(*) AS total_tasks,
           SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_tasks,
           SUM(CASE WHEN t.status <> 'done' THEN 1 ELSE 0 END) AS pending_tasks
         FROM tasks t
         WHERE {$tw}"
    );
    $tst->execute($taskParams);
    $tasks = $tst->fetch() ?: [];

    $noteWhere = [
        "EXISTS (
           SELECT 1 FROM people p
           WHERE p.id = u.user_id AND {$pw}
         )",
    ];
    $noteParams = $pp;
    if ($dateFrom !== '') {
        $noteWhere[] = 'u.work_date >= ?';
        $noteParams[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $noteWhere[] = 'u.work_date <= ?';
        $noteParams[] = $dateTo;
    }
    $nw = implode(' AND ', $noteWhere);
    $nst = $pdo->prepare("SELECT COUNT(*) FROM task_updates u WHERE {$nw}");
    $nst->execute($noteParams);
    $notes = (int) $nst->fetchColumn();

    return [
        'total_users' => (int) ($users['total_users'] ?? 0),
        'active_users' => (int) ($users['active_users'] ?? 0),
        'inactive_users' => (int) ($users['inactive_users'] ?? 0),
        'total_tasks' => (int) ($tasks['total_tasks'] ?? 0),
        'done_tasks' => (int) ($tasks['done_tasks'] ?? 0),
        'pending_tasks' => (int) ($tasks['pending_tasks'] ?? 0),
        'daily_notes' => $notes,
    ];
}

function reports_user_performance(PDO $pdo, array $f, ?array $scopeIds): array
{
    [$pw, $pp] = reports_people_where($f, $scopeIds);
    $dateFrom = trim((string) ($f['date_from'] ?? ''));
    $dateTo = trim((string) ($f['date_to'] ?? ''));
    $taskDate = '';
    $noteDate = '';
    $dateParams = [];
    if (reports_date_ok($dateFrom)) {
        $taskDate .= ' AND DATE(t.created_at) >= ?';
        $noteDate .= ' AND u.work_date >= ?';
        $dateParams[] = $dateFrom;
    }
    if (reports_date_ok($dateTo)) {
        $taskDate .= ' AND DATE(t.created_at) <= ?';
        $noteDate .= ' AND u.work_date <= ?';
        $dateParams[] = $dateTo;
    }

    $sql = "SELECT p.id, p.name, p.mobile, p.role_code, p.biz_code, p.village_name, p.status,
              COALESCE(r.name_full, p.role_code) AS role_full,
              (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id{$taskDate}) AS total_tasks,
              (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id AND t.status = 'done'{$taskDate}) AS done_tasks,
              (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id AND t.status <> 'done'{$taskDate}) AS pending_tasks,
              (SELECT COUNT(*) FROM task_updates u WHERE u.user_id = p.id{$noteDate}) AS notes_cnt
            FROM people p
            LEFT JOIN roles r ON r.code = p.role_code
            WHERE {$pw}
            ORDER BY pending_tasks DESC, done_tasks DESC, p.name
            LIMIT 500";

    // Parameter order follows appearance in SQL: 4 subqueries then WHERE
    $params = array_merge($dateParams, $dateParams, $dateParams, $dateParams, $pp);

    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function reports_village_performance(PDO $pdo, array $f, ?array $scopeIds): array
{
    [$pw, $pp] = reports_people_where($f, $scopeIds);
    $dateFrom = trim((string) ($f['date_from'] ?? ''));
    $dateTo = trim((string) ($f['date_to'] ?? ''));
    $taskExtra = '';
    $taskParamsExtra = [];
    if (reports_date_ok($dateFrom)) {
        $taskExtra .= ' AND DATE(t.created_at) >= ?';
        $taskParamsExtra[] = $dateFrom;
    }
    if (reports_date_ok($dateTo)) {
        $taskExtra .= ' AND DATE(t.created_at) <= ?';
        $taskParamsExtra[] = $dateTo;
    }

    $sql = "SELECT
              COALESCE(NULLIF(p.village_name,''), p.village_lgd, '—') AS village,
              COUNT(DISTINCT p.id) AS users_cnt,
              COUNT(t.id) AS tasks_cnt,
              SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_cnt,
              SUM(CASE WHEN t.id IS NOT NULL AND t.status <> 'done' THEN 1 ELSE 0 END) AS pending_cnt
            FROM people p
            LEFT JOIN tasks t ON t.assignee_id = p.id {$taskExtra}
            WHERE {$pw}
            GROUP BY COALESCE(NULLIF(p.village_name,''), p.village_lgd, '—')
            ORDER BY pending_cnt DESC, tasks_cnt DESC
            LIMIT 200";

    // LEFT JOIN ON with params first, then WHERE params — PDO positional order is left-to-right
    $params = array_merge($taskParamsExtra, $pp);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function reports_region_performance(PDO $pdo, array $f, ?array $scopeIds): array
{
    [$pw, $pp] = reports_people_where($f, $scopeIds);
    $dateFrom = trim((string) ($f['date_from'] ?? ''));
    $dateTo = trim((string) ($f['date_to'] ?? ''));
    $taskExtra = '';
    $taskParamsExtra = [];
    if (reports_date_ok($dateFrom)) {
        $taskExtra .= ' AND DATE(t.created_at) >= ?';
        $taskParamsExtra[] = $dateFrom;
    }
    if (reports_date_ok($dateTo)) {
        $taskExtra .= ' AND DATE(t.created_at) <= ?';
        $taskParamsExtra[] = $dateTo;
    }

    $sql = "SELECT
              COALESCE(NULLIF(p.region_code,''), '—') AS region_code,
              COALESCE(reg.name_mr, p.region_code, '—') AS region_name,
              COUNT(DISTINCT p.id) AS users_cnt,
              COUNT(t.id) AS tasks_cnt,
              SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_cnt,
              SUM(CASE WHEN t.id IS NOT NULL AND t.status <> 'done' THEN 1 ELSE 0 END) AS pending_cnt
            FROM people p
            LEFT JOIN regions reg ON CAST(reg.region_code AS CHAR) = CAST(p.region_code AS CHAR)
            LEFT JOIN tasks t ON t.assignee_id = p.id {$taskExtra}
            WHERE {$pw}
            GROUP BY COALESCE(NULLIF(p.region_code,''), '—'), COALESCE(reg.name_mr, p.region_code, '—')
            ORDER BY users_cnt DESC
            LIMIT 100";

    $params = array_merge($taskParamsExtra, $pp);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function reports_csv_download(string $filename, array $headers, array $rows): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}
