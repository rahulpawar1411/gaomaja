<?php
require_once __DIR__ . '/../includes/admin_guard.php';

$cfg = levels();
$level = $_GET['level'] ?? '';

if (!isset($cfg['csv_map'][$level])) {
    http_response_code(400);
    echo 'Invalid level';
    exit;
}

$headers = array_keys($cfg['csv_map'][$level]);
$label = $cfg['labels'][$level];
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
