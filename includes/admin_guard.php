<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/tasks.php';
auth_start();
ensure_people_schema(db());
ensure_tasks_schema(db());
ensure_admin_user(db());
$me = auth_user();
if (!$me || !auth_is_admin($me)) {
    $to = (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/admin/') !== false) ? '../login.php' : 'login.php';
    header('Location: ' . $to);
    exit;
}
