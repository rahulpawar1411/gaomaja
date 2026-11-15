<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tasks.php';
require_once __DIR__ . '/../includes/uploads.php';

auth_start();
$pdo = db();
ensure_tasks_schema($pdo);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $user = auth_user();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Login आवश्यक'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if ($action === 'assignees') {
            if (auth_is_admin($user)) {
                $st = $pdo->query(
                    "SELECT id, name, mobile, role_code, village_name, village_lgd
                     FROM people
                     WHERE status = 'active' AND role_code <> 'ADMIN'
                     ORDER BY role_code, name
                     LIMIT 500"
                );
                echo json_encode(['ok' => true, 'items' => $st->fetchAll()], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $kids = role_children_map()[$user['role_code']] ?? [];
            if (!$kids) {
                echo json_encode(['ok' => true, 'items' => []], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $ph = implode(',', array_fill(0, count($kids), '?'));
            $sql = "SELECT id, name, mobile, role_code, village_name, village_lgd
                    FROM people
                    WHERE status = 'active' AND role_code IN ({$ph})
                    ORDER BY role_code, name
                    LIMIT 500";
            $st = $pdo->prepare($sql);
            $st->execute($kids);
            echo json_encode(['ok' => true, 'items' => $st->fetchAll()], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'get') {
            $id = (int) ($_GET['id'] ?? 0);
            $task = task_by_id($pdo, $id);
            if (!$task || !user_can_view_task($user, $task)) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Task सापडले नाही'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode([
                'ok' => true,
                'task' => $task,
                'updates' => task_updates($pdo, $id),
                'statuses' => task_statuses(),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $filter = $_GET['filter'] ?? 'all';
        if (!in_array($filter, ['all', 'mine', 'given', 'team'], true)) {
            $filter = 'all';
        }
        $items = tasks_for_user($pdo, $user, $filter);
        // Counts from full visible set (not just current filter)
        $allVisible = tasks_for_user($pdo, $user, 'all');
        $counts = ['new' => 0, 'in_progress' => 0, 'stuck' => 0, 'done' => 0, 'mine' => 0, 'given' => 0];
        foreach ($allVisible as $t) {
            $s = $t['status'];
            if (isset($counts[$s])) {
                $counts[$s]++;
            }
            if ((int) $t['assignee_id'] === (int) $user['id']) {
                $counts['mine']++;
            }
            if ((int) $t['assignor_id'] === (int) $user['id']) {
                $counts['given']++;
            }
        }
        echo json_encode([
            'ok' => true,
            'items' => $items,
            'counts' => $counts,
            'statuses' => task_statuses(),
            'can_assign' => auth_is_admin($user) || (role_children_map()[$user['role_code']] ?? []) !== [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST') {
        $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '');
        $isMultipart = stripos($contentType, 'multipart/form-data') !== false;

        if ($isMultipart) {
            $data = $_POST;
        } else {
            $raw = file_get_contents('php://input');
            if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
                $raw = substr($raw, 3);
            }
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                $data = $_POST;
            }
        }
        csrf_require(is_array($data) ? $data : null);
        $action = trim((string) ($data['action'] ?? 'create'));

        if ($action === 'create') {
            $assigneeId = (int) ($data['assignee_id'] ?? 0);
            $title = trim((string) ($data['title'] ?? ''));
            $detail = trim((string) ($data['detail'] ?? ($data['instructions'] ?? '')));
            $due = trim((string) ($data['due_date'] ?? ''));
            $start = trim((string) ($data['start_date'] ?? ''));
            $priority = trim((string) ($data['priority'] ?? 'normal'));
            if (!isset(task_priorities()[$priority])) {
                $priority = 'normal';
            }
            if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) {
                $due = '';
            }
            if ($start !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
                $start = '';
            }

            if ($title === '' || $assigneeId < 1) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'शीर्षक आणि user आवश्यक'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $st = $pdo->prepare("SELECT * FROM people WHERE id = ? AND status = 'active' LIMIT 1");
            $st->execute([$assigneeId]);
            $assignee = $st->fetch();
            if (!$assignee) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'User सापडला नाही'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!can_assign_to($user['role_code'], $assignee['role_code'])) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'या पदाच्या user ला काम देता येत नाही'], JSON_UNESCAPED_UNICODE);
                exit;
            }

            $ins = $pdo->prepare(
                "INSERT INTO tasks (title, detail, priority, start_date, status, assignor_id, assignee_id, due_date, village_lgd)
                 VALUES (?, ?, ?, ?, 'new', ?, ?, ?, ?)"
            );
            $ins->execute([
                $title,
                $detail !== '' ? $detail : null,
                $priority,
                $start !== '' ? $start : null,
                (int) $user['id'],
                $assigneeId,
                $due !== '' ? $due : null,
                $assignee['village_lgd'] ?? $user['village_lgd'],
            ]);
            echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'status') {
            $id = (int) ($data['id'] ?? 0);
            $status = trim((string) ($data['status'] ?? ''));
            if (!isset(task_statuses()[$status])) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Invalid status'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $task = task_by_id($pdo, $id);
            if (!$task || !user_can_view_task($user, $task)) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Task सापडले नाही'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            // assignee or assignor or parent can change
            $pdo->prepare('UPDATE tasks SET status = ? WHERE id = ?')->execute([$status, $id]);
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($action === 'update') {
            $id = (int) ($data['id'] ?? 0);
            $note = trim((string) ($data['note'] ?? ''));
            $remarks = trim((string) ($data['remarks'] ?? ''));
            $workDate = trim((string) ($data['work_date'] ?? date('Y-m-d')));
            $kind = trim((string) ($data['update_kind'] ?? 'note'));
            if (!in_array($kind, ['note', 'reply'], true)) {
                $kind = 'note';
            }
            $hasPhoto = isset($_FILES['photo']) && (int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($note === '' && !$hasPhoto) {
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'नोंद किंवा फोटो आवश्यक'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ($note === '' && $hasPhoto) {
                $note = '(फोटो नोंद)';
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
                $workDate = date('Y-m-d');
            }
            $task = task_by_id($pdo, $id);
            if (!$task || !user_can_view_task($user, $task)) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Task सापडले नाही'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            // Senior reply: assignor or parent; field note: assignee (or anyone who can view)
            if ($kind === 'reply') {
                $isSenior = (int) $task['assignor_id'] === (int) $user['id']
                    || auth_is_admin($user)
                    || can_see_role((string) $user['role_code'], (string) $task['assignee_role']);
                if (!$isSenior) {
                    http_response_code(403);
                    echo json_encode(['ok' => false, 'error' => 'Reply फक्त वरिष्ठ देऊ शकतात'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }

            $photoPath = null;
            if ($hasPhoto) {
                $saved = save_task_note_photo($_FILES['photo'], $id, (int) $user['id']);
                if (!$saved['ok']) {
                    http_response_code(400);
                    echo json_encode(['ok' => false, 'error' => $saved['error'] ?? 'Upload failed'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $photoPath = $saved['path'] ?? null;
            }

            $pdo->prepare(
                'INSERT INTO task_updates (task_id, user_id, note, update_kind, remarks, photo_path, work_date)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $id,
                (int) $user['id'],
                $note,
                $kind,
                $remarks !== '' ? $remarks : null,
                $photoPath,
                $workDate,
            ]);

            // auto move Open → In Progress on first daily note by assignee
            if ($task['status'] === 'new' && (int) $task['assignee_id'] === (int) $user['id'] && $kind === 'note') {
                $pdo->prepare("UPDATE tasks SET status = 'in_progress' WHERE id = ?")->execute([$id]);
            }

            echo json_encode(['ok' => true, 'updates' => task_updates($pdo, $id)], JSON_UNESCAPED_UNICODE);
            exit;
        }

        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unknown action'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => app_api_error_message($ex)], JSON_UNESCAPED_UNICODE);
}
