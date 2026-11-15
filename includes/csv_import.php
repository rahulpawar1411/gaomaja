<?php

require_once __DIR__ . '/db.php';

/**
 * @param list<string> $header
 * @param list<list<string|null>> $rows
 * @return array{ok:bool,inserted:int,updated:int,skipped:int,errors:list<string>,matched_headers:int,expected_headers:int}
 */
function import_rows_for_level(string $level, array $header, array $rows): array
{
    $cfg = levels();
    if (!isset($cfg['csv_map'][$level])) {
        return result_fail(['Invalid level']);
    }

    $header = array_map(static function ($h) {
        return trim((string) $h);
    }, $header);

    $map = $cfg['csv_map'][$level];
    $expected = count($map);
    $colIndex = [];
    foreach ($header as $i => $h) {
        if ($h !== '' && isset($map[$h])) {
            $colIndex[$map[$h]] = $i;
        }
    }
    $matched = count($colIndex);

    $uniqueCol = $cfg['unique'][$level];
    if (!isset($colIndex[$uniqueCol])) {
        return [
            'ok' => false,
            'inserted' => 0,
            'updated' => 0,
            'skipped' => 0,
            'matched_headers' => $matched,
            'expected_headers' => $expected,
            'errors' => ["Missing unique column for {$level}: need header mapped to {$uniqueCol}"],
        ];
    }

    $table = $cfg['tables'][$level];
    $pdo = db();
    $inserted = 0;
    $updated = 0;
    $skipped = 0;
    $errors = [];
    $rowNum = 1;

    $dbCols = array_keys($colIndex);
    $colSql = '`' . implode('`, `', $dbCols) . '`';
    $placeholders = '(' . implode(', ', array_fill(0, count($dbCols), '?')) . ')';
    $updates = [];
    foreach ($dbCols as $col) {
        if ($col === $uniqueCol) {
            continue;
        }
        $updates[] = "`{$col}` = VALUES(`{$col}`)";
    }
    $updateSql = $updates ? (' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates)) : '';

    $pdo->beginTransaction();
    try {
        $batch = [];
        $batchSize = 200;

        $flush = static function () use (
            &$batch,
            $pdo,
            $table,
            $colSql,
            $placeholders,
            $updateSql,
            $dbCols,
            &$inserted,
            &$updated
        ) {
            if (!$batch) {
                return;
            }
            $n = count($batch);
            $valuesSql = implode(', ', array_fill(0, $n, $placeholders));
            $sql = "INSERT INTO `{$table}` ({$colSql}) VALUES {$valuesSql}{$updateSql}";
            $params = [];
            foreach ($batch as $rowVals) {
                foreach ($rowVals as $v) {
                    $params[] = $v;
                }
            }
            // Approximate insert/update: MySQL rowCount is not reliable for upsert.
            // Count before/after outside; here count attempted rows as inserted if no prior existence check.
            $pdo->prepare($sql)->execute($params);
            $inserted += $n;
            $batch = [];
        };

        foreach ($rows as $row) {
            $rowNum++;
            if (!is_array($row)) {
                continue;
            }
            if (count(array_filter($row, static fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $vals = [];
            $uk = null;
            foreach ($colIndex as $dbCol => $i) {
                $v = isset($row[$i]) ? trim((string) $row[$i]) : null;
                if ($v === '') {
                    $v = null;
                }
                if ($dbCol === $uniqueCol) {
                    $uk = $v;
                }
                $vals[] = $v;
            }

            if ($uk === null || $uk === '') {
                $skipped++;
                if (count($errors) < 30) {
                    $errors[] = "Row {$rowNum}: empty unique key {$uniqueCol}";
                }
                continue;
            }

            $batch[] = $vals;
            if (count($batch) >= $batchSize) {
                $flush();
            }
        }
        $flush();
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        return [
            'ok' => false,
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
            'matched_headers' => $matched,
            'expected_headers' => $expected,
            'errors' => array_merge($errors, [$ex->getMessage()]),
        ];
    }

    return [
        'ok' => true,
        'inserted' => $inserted,
        'updated' => $updated,
        'skipped' => $skipped,
        'matched_headers' => $matched,
        'expected_headers' => $expected,
        'errors' => $errors,
    ];
}

/**
 * Stream CSV from disk in chunks (better for large village/GP files).
 *
 * @return array{ok:bool,inserted:int,updated:int,skipped:int,errors:list<string>,matched_headers:int,expected_headers:int}
 */
function import_csv_for_level(string $level, string $tmpPath): array
{
    $fh = fopen($tmpPath, 'rb');
    if (!$fh) {
        return result_fail(['Cannot open file']);
    }

    $bom = fread($fh, 3);
    if ($bom !== "\xEF\xBB\xBF") {
        rewind($fh);
    }

    $header = fgetcsv($fh);
    if (!$header) {
        fclose($fh);
        return result_fail(['Empty CSV']);
    }

    // Stream in chunks to limit memory
    $chunk = [];
    $chunkSize = 2000;
    $agg = [
        'ok' => true,
        'inserted' => 0,
        'updated' => 0,
        'skipped' => 0,
        'matched_headers' => 0,
        'expected_headers' => 0,
        'errors' => [],
    ];

    $first = true;
    while (($row = fgetcsv($fh)) !== false) {
        $chunk[] = $row;
        if (count($chunk) >= $chunkSize) {
            $res = import_rows_for_level($level, $header, $chunk);
            $agg = merge_import_result($agg, $res, $first);
            $first = false;
            $chunk = [];
            if (empty($res['ok'])) {
                fclose($fh);
                return $agg;
            }
        }
    }
    if ($chunk) {
        $res = import_rows_for_level($level, $header, $chunk);
        $agg = merge_import_result($agg, $res, $first);
    } elseif ($first) {
        // header only
        $res = import_rows_for_level($level, $header, []);
        $agg = merge_import_result($agg, $res, true);
    }

    fclose($fh);
    return $agg;
}

/**
 * @param array<string,mixed> $agg
 * @param array<string,mixed> $res
 * @return array<string,mixed>
 */
function merge_import_result(array $agg, array $res, bool $first): array
{
    $agg['ok'] = $agg['ok'] && !empty($res['ok']);
    $agg['inserted'] += (int) ($res['inserted'] ?? 0);
    $agg['updated'] += (int) ($res['updated'] ?? 0);
    $agg['skipped'] += (int) ($res['skipped'] ?? 0);
    if ($first) {
        $agg['matched_headers'] = (int) ($res['matched_headers'] ?? 0);
        $agg['expected_headers'] = (int) ($res['expected_headers'] ?? 0);
    }
    if (!empty($res['errors'])) {
        $agg['errors'] = array_merge($agg['errors'], $res['errors']);
        $agg['errors'] = array_slice($agg['errors'], 0, 50);
    }
    return $agg;
}

/**
 * Import all recognizable sheets from one hub .xlsx
 *
 * @return array{ok:bool,sheets:list<array<string,mixed>>,errors:list<string>}
 */
function import_hub_xlsx(string $tmpPath): array
{
    require_once __DIR__ . '/xlsx_reader.php';

    $cfg = levels();
    $errors = [];
    $sheetResults = [];

    try {
        $book = xlsx_read($tmpPath);
    } catch (Throwable $ex) {
        return ['ok' => false, 'sheets' => [], 'errors' => [$ex->getMessage()]];
    }

    $byLevel = [];
    foreach ($book['sheets'] as $sheetName => $payload) {
        $level = xlsx_guess_level($sheetName, $cfg);
        $entry = [
            'sheet' => $sheetName,
            'level' => $level,
            'excel_headers' => count($payload['headers'] ?? []),
            'excel_rows' => count($payload['rows'] ?? []),
            'status' => 'skipped',
        ];
        if ($level === null) {
            $entry['status'] = 'unmapped';
            $entry['errors'] = ['Sheet name not mapped to a level'];
            $sheetResults[] = $entry;
            continue;
        }
        // Prefer M0x_ sheets if multiple match
        if (!isset($byLevel[$level]) || preg_match('/^M0[1-9]_/u', $sheetName)) {
            $byLevel[$level] = ['sheet' => $sheetName, 'payload' => $payload, 'entry' => $entry];
        }
    }

    foreach ($cfg['order'] as $level) {
        if (!isset($byLevel[$level])) {
            continue;
        }
        $item = $byLevel[$level];
        $payload = $item['payload'];
        $entry = $item['entry'];

        if (empty($payload['headers'])) {
            $entry['status'] = 'empty';
            $entry['errors'] = ['No header row'];
            $sheetResults[] = $entry;
            continue;
        }

        $res = import_rows_for_level($level, $payload['headers'], $payload['rows']);
        $entry['status'] = !empty($res['ok']) ? 'imported' : 'failed';
        $entry['inserted'] = $res['inserted'];
        $entry['updated'] = $res['updated'];
        $entry['skipped'] = $res['skipped'];
        $entry['matched_headers'] = $res['matched_headers'] ?? 0;
        $entry['expected_headers'] = $res['expected_headers'] ?? 0;
        $entry['errors'] = $res['errors'] ?? [];
        $sheetResults[] = $entry;
        if (empty($res['ok'])) {
            $errors = array_merge($errors, $res['errors'] ?? []);
        }
    }

    $anyOk = false;
    foreach ($sheetResults as $s) {
        if (($s['status'] ?? '') === 'imported') {
            $anyOk = true;
            break;
        }
    }

    return ['ok' => $anyOk, 'sheets' => $sheetResults, 'errors' => $errors];
}

/**
 * @param list<string> $errors
 * @return array{ok:bool,inserted:int,updated:int,skipped:int,errors:list<string>,matched_headers:int,expected_headers:int}
 */
function result_fail(array $errors): array
{
    return [
        'ok' => false,
        'inserted' => 0,
        'updated' => 0,
        'skipped' => 0,
        'matched_headers' => 0,
        'expected_headers' => 0,
        'errors' => $errors,
    ];
}
