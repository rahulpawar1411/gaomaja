<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tasks.php';

auth_start();
ensure_tasks_schema(db());
ensure_admin_user(db());

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $u = auth_user();
        if (!$u) {
            echo json_encode(['ok' => true, 'logged_in' => false], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo json_encode([
            'ok' => true,
            'logged_in' => true,
            'user' => [
                'id' => (int) $u['id'],
                'name' => $u['name'],
                'mobile' => $u['mobile'],
                'role_code' => $u['role_code'],
                'role_name' => $u['role_full'] ?? $u['role_name'],
                'village_lgd' => $u['village_lgd'],
                'village_name' => $u['village_name'],
                'is_admin' => auth_is_admin($u),
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = $_POST;
        }
        $action = trim((string) ($data['action'] ?? 'login'));

        if ($action === 'logout') {
            auth_logout();
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $mobile = trim((string) ($data['mobile'] ?? ''));
        $res = auth_login_by_mobile($mobile);
        if (!$res['ok']) {
            http_response_code(400);
        }
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => app_api_error_message($ex)], JSON_UNESCAPED_UNICODE);
}
