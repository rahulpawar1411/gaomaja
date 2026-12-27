<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

auth_require_api();
if (!auth_can('location.read') && !auth_can('import_export.read')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Access denied', 'counts' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$cfg = levels();
$counts = [];

try {
    $pdo = db();
    foreach ($cfg['tables'] as $level => $table) {
        $counts[$level] = (int) $pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn();
    }
    echo json_encode(['ok' => true, 'counts' => $counts], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => app_api_error_message($ex),
        'counts' => [],
    ], JSON_UNESCAPED_UNICODE);
}
