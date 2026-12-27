<?php
/**
 * Export existing master rows for one level as CSV (UTF-8).
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
auth_require_access('import_export.read');

$cfg = levels();
$level = $_GET['level'] ?? '';

if (!isset($cfg['csv_map'][$level], $cfg['tables'][$level])) {
    http_response_code(400);
    echo 'Invalid level';
    exit;
}

$map = $cfg['csv_map'][$level];
$headers = array_keys($map);
$dbCols = array_values($map);
$table = $cfg['tables'][$level];
$unique = $cfg['unique'][$level] ?? $dbCols[0];
$filename = $level . '_export_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $headers);

try {
    $pdo = db();
    $colSql = '`' . implode('`, `', $dbCols) . '`';
    $st = $pdo->query("SELECT {$colSql} FROM `{$table}` ORDER BY `{$unique}`");
    while ($row = $st->fetch(PDO::FETCH_ASSOC)) {
        $line = [];
        foreach ($dbCols as $col) {
            $line[] = $row[$col] ?? '';
        }
        fputcsv($out, $line);
    }
} catch (Throwable $e) {
    fputcsv($out, ['ERROR', $e->getMessage()]);
}

fclose($out);
exit;
