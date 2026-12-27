<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';

auth_require_login();

$pdo = auth_boot();
ensure_tasks_schema($pdo);

$me = auth_user();
$fileId = (int) ($_GET['id'] ?? 0);
$file = $fileId > 0 ? task_update_file_get($pdo, $fileId) : null;
$task = $file ? task_get($pdo, (int) ($file['task_id'] ?? 0)) : null;

if (!$file || !$task || !task_can_access($pdo, $task, $me ?? [])) {
    http_response_code(404);
    echo 'File not found.';
    exit;
}

$path = task_update_file_path($file);
$root = realpath(task_update_upload_root());
$real = realpath($path);
if ($root === false || $real === false || !str_starts_with($real, $root) || !is_file($real)) {
    http_response_code(404);
    echo 'File not found.';
    exit;
}

$mime = (string) ($file['mime'] ?: 'application/octet-stream');
$name = (string) ($file['original_name'] ?: 'download');
$inline = isset($_GET['view']) && task_update_file_is_image($file);
$disposition = $inline ? 'inline' : 'attachment';
$safeName = str_replace(['"', "\r", "\n"], '', $name);

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($real));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
readfile($real);
exit;
