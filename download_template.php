<?php
/**
 * Download CSV template for one location level (no login).
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
auth_require_perm('import_export');

$cfg = levels();
$level = $_GET['level'] ?? '';

if (!isset($cfg['csv_map'][$level])) {
    http_response_code(400);
    echo 'Invalid level';
    exit;
}

$headers = array_keys($cfg['csv_map'][$level]);
$filename = $level . '_template.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $headers);
fclose($out);
exit;
