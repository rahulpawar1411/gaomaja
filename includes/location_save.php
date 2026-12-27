<?php

require_once __DIR__ . '/db.php';

function location_row_by_code(PDO $pdo, string $level, string $code): ?array
{
    if ($code === '') {
        return null;
    }
    $cfg = levels();
    $table = $cfg['tables'][$level] ?? '';
    $col = $cfg['keys'][$level]['value'] ?? '';
    if ($table === '' || $col === '') {
        return null;
    }
    $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$col}` = ? LIMIT 1");
    $st->execute([$code]);
    $row = $st->fetch();
    return $row ?: null;
}

function location_code_name(?array $row, string $nameKey = 'name_mr'): string
{
    if (!$row) {
        return '';
    }
    $name = trim((string) ($row[$nameKey] ?? ''));
    if ($name === '') {
        $name = trim((string) ($row['name_en'] ?? ''));
    }
    return $name;
}

function location_eci_name(?array $row): string
{
    if (!$row) {
        return '';
    }
    $eci = trim((string) ($row['eci_no'] ?? ''));
    $name = location_code_name($row);
    return $eci !== '' ? ($eci . '-' . $name) : $name;
}

function location_null(string $v): ?string
{
    $v = trim($v);
    return $v === '' ? null : $v;
}

function location_code_taken(PDO $pdo, string $level, string $code): bool
{
    $cfg = levels();
    $table = $cfg['tables'][$level] ?? '';
    $col = $cfg['unique'][$level] ?? '';
    if ($table === '' || $col === '' || $code === '') {
        return false;
    }
    $st = $pdo->prepare("SELECT 1 FROM `{$table}` WHERE `{$col}` = ? LIMIT 1");
    $st->execute([$code]);
    return (bool) $st->fetchColumn();
}

/**
 * Next unused code for a manual add. Official LGD / region / ZP formats stay intact.
 *
 * @param array<string,string> $in
 */
function location_next_code(PDO $pdo, string $level, array $in = []): string
{
    $cfg = levels();
    $table = $cfg['tables'][$level] ?? '';
    $col = $cfg['unique'][$level] ?? '';
    if ($table === '' || $col === '') {
        return '';
    }

    if ($level === 'region') {
        $max = 0;
        foreach ($pdo->query("SELECT `{$col}` FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN) as $existing) {
            if (preg_match('/^R0*(\d+)$/i', (string) $existing, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        for ($i = $max + 1; $i <= $max + 1000; $i++) {
            $code = 'R' . $i;
            if (!location_code_taken($pdo, $level, $code)) {
                return $code;
            }
        }
        return 'R' . time();
    }

    if ($level === 'zp_circle') {
        $district = trim((string) ($in['district'] ?? ''));
        $prefix = $district !== '' ? ('ZP-' . $district . '-') : 'ZP-GM-';
        $max = 0;
        $st = $pdo->prepare("SELECT `{$col}` FROM `{$table}` WHERE `{$col}` LIKE ?");
        $st->execute([$prefix . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $existing) {
            $tail = substr((string) $existing, strlen($prefix));
            if (preg_match('/^\d+$/', $tail)) {
                $max = max($max, (int) $tail);
            }
        }
        for ($n = $max + 1; $n <= $max + 10000; $n++) {
            $code = $prefix . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
            if (strlen($code) > 32) {
                $code = $prefix . $n;
            }
            if (strlen($code) <= 32 && !location_code_taken($pdo, $level, $code)) {
                return $code;
            }
        }
        return substr('ZP-GM-' . time(), 0, 32);
    }

    $max = (int) $pdo->query(
        "SELECT MAX(CAST(`{$col}` AS UNSIGNED)) FROM `{$table}` WHERE `{$col}` REGEXP '^[0-9]+$'"
    )->fetchColumn();
    $n = max($max + 1, 1);
    while (location_code_taken($pdo, $level, (string) $n)) {
        $n++;
    }
    return (string) $n;
}

/**
 * @param array<string,string> $in
 * @return array{ok:bool,error?:string,level?:string,code?:string}
 */
function location_manual_add(PDO $pdo, array $in): array
{
    $cfg = levels();
    $level = trim((string) ($in['level'] ?? ''));
    if (!in_array($level, $cfg['order'], true)) {
        return ['ok' => false, 'error' => 'Select what to add'];
    }

    $code = location_next_code($pdo, $level, $in);
    $nameMr = trim((string) ($in['name_mr'] ?? ''));
    $nameEn = trim((string) ($in['name_en'] ?? ''));
    $eci = trim((string) ($in['eci_no'] ?? ''));

    if ($code === '') {
        return ['ok' => false, 'error' => 'Unable to generate a code'];
    }
    if ($nameMr === '') {
        return ['ok' => false, 'error' => 'Marathi name required'];
    }

    $region = location_row_by_code($pdo, 'region', trim((string) ($in['region'] ?? '')));
    $loksabha = location_row_by_code($pdo, 'loksabha', trim((string) ($in['loksabha'] ?? '')));
    $district = location_row_by_code($pdo, 'district', trim((string) ($in['district'] ?? '')));
    $vidhansabha = location_row_by_code($pdo, 'vidhansabha', trim((string) ($in['vidhansabha'] ?? '')));
    $taluka = location_row_by_code($pdo, 'taluka', trim((string) ($in['taluka'] ?? '')));
    $ps = location_row_by_code($pdo, 'panchayat_samiti', trim((string) ($in['panchayat_samiti'] ?? '')));
    $circle = location_row_by_code($pdo, 'zp_circle', trim((string) ($in['zp_circle'] ?? '')));
    $gp = location_row_by_code($pdo, 'gram_panchayat', trim((string) ($in['gram_panchayat'] ?? '')));

    $need = static function (?array $row, string $label) {
        return $row ? null : ('Select ' . $label);
    };

    $table = $cfg['tables'][$level];
    $unique = $cfg['unique'][$level];
    if (location_code_taken($pdo, $level, $code)) {
        $code = location_next_code($pdo, $level, $in);
        if ($code === '' || location_code_taken($pdo, $level, $code)) {
            return ['ok' => false, 'error' => 'Unable to generate a code'];
        }
    }

    $row = [];

    switch ($level) {
        case 'region':
            $row = [
                'region_code' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'headquarters' => location_null((string) ($in['headquarters'] ?? '')),
            ];
            break;

        case 'loksabha':
            if ($eci === '') {
                return ['ok' => false, 'error' => 'Loksabha ECI number required'];
            }
            $row = [
                'lgd_code' => $code,
                'eci_no' => $eci,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
            ];
            break;

        case 'district':
            if ($err = $need($region, 'Region')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($loksabha, 'Loksabha')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'lgd_code' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'region_code' => $region['region_code'],
                'region_name' => location_code_name($region),
                'loksabha' => location_eci_name($loksabha),
            ];
            break;

        case 'vidhansabha':
            if ($eci === '') {
                return ['ok' => false, 'error' => 'Vidhansabha ECI number required'];
            }
            if ($err = $need($district, 'District')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($loksabha, 'Loksabha')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'lgd_code' => $code,
                'eci_no' => location_null($eci),
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'loksabha_eci' => location_null((string) ($loksabha['eci_no'] ?? '')),
                'loksabha_name' => location_eci_name($loksabha),
                'main_district_code' => $district['lgd_code'],
                'main_district_name' => location_code_name($district),
                'region_name' => location_null((string) ($district['region_name'] ?? '')),
            ];
            break;

        case 'taluka':
            if ($err = $need($district, 'District')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($vidhansabha, 'Vidhansabha')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'lgd_code' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'district_code' => $district['lgd_code'],
                'district_name' => location_code_name($district),
                'region_name' => location_null((string) ($district['region_name'] ?? '')),
                'vidhansabha' => location_eci_name($vidhansabha),
            ];
            break;

        case 'panchayat_samiti':
            if ($err = $need($district, 'District')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($taluka, 'Taluka')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'lgd_code' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'district_code' => $district['lgd_code'],
                'district_name' => location_code_name($district),
                'main_taluka_code' => $taluka['lgd_code'],
                'main_taluka_name' => location_code_name($taluka),
            ];
            break;

        case 'zp_circle':
            if ($err = $need($district, 'District')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($taluka, 'Taluka')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'zp_circle_id' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'district_code' => $district['lgd_code'],
                'district_name' => location_code_name($district),
                'taluka_code' => $taluka['lgd_code'],
                'taluka_name' => location_code_name($taluka),
                'vidhansabha' => $vidhansabha ? location_eci_name($vidhansabha) : location_null((string) ($taluka['vidhansabha'] ?? '')),
                'ps_group' => $ps ? location_code_name($ps) : null,
            ];
            break;

        case 'gram_panchayat':
            if ($err = $need($district, 'District')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($taluka, 'Taluka')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'lgd_code' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'district_code' => $district['lgd_code'],
                'district_name' => location_code_name($district),
                'taluka_code' => $taluka['lgd_code'],
                'taluka_name' => location_code_name($taluka),
                'ps_code' => $ps['lgd_code'] ?? null,
                'ps_name' => $ps ? location_code_name($ps) : null,
                'zp_circle_id' => $circle['zp_circle_id'] ?? null,
                'zp_circle_name' => $circle ? location_code_name($circle) : null,
                'vs_eci' => $vidhansabha['eci_no'] ?? null,
                'vidhansabha' => $vidhansabha ? location_eci_name($vidhansabha) : location_null((string) ($taluka['vidhansabha'] ?? '')),
                'loksabha' => $loksabha ? location_eci_name($loksabha) : null,
            ];
            break;

        case 'village':
            if ($err = $need($district, 'District')) {
                return ['ok' => false, 'error' => $err];
            }
            if ($err = $need($taluka, 'Taluka')) {
                return ['ok' => false, 'error' => $err];
            }
            $row = [
                'lgd_code' => $code,
                'name_mr' => $nameMr,
                'name_en' => location_null($nameEn),
                'district_code' => $district['lgd_code'],
                'district_name' => location_code_name($district),
                'taluka_code' => $taluka['lgd_code'],
                'taluka_name' => location_code_name($taluka),
                'ps_code' => $ps['lgd_code'] ?? null,
                'ps_name' => $ps ? location_code_name($ps) : null,
                'gp_code' => $gp['lgd_code'] ?? null,
                'gp_name' => $gp ? location_code_name($gp) : null,
                'zp_circle_id' => $circle['zp_circle_id'] ?? null,
                'zp_circle_name' => $circle ? location_code_name($circle) : null,
                'vs_eci' => $vidhansabha['eci_no'] ?? null,
                'vidhansabha' => $vidhansabha ? location_eci_name($vidhansabha) : location_null((string) ($taluka['vidhansabha'] ?? '')),
                'loksabha' => $loksabha ? location_eci_name($loksabha) : location_null((string) ($district['loksabha'] ?? '')),
                'region_name' => location_null((string) ($district['region_name'] ?? '')),
            ];
            break;
    }

    $cols = array_keys($row);
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', $cols) . '`) VALUES ('
        . implode(', ', array_fill(0, count($cols), '?')) . ')';
    try {
        $pdo->prepare($sql)->execute(array_values($row));
    } catch (PDOException $ex) {
        if ((int) $ex->errorInfo[1] === 1062) {
            $code = location_next_code($pdo, $level, $in);
            $uniqueKey = $cfg['keys'][$level]['value'] ?? '';
            if ($code !== '' && $uniqueKey !== '') {
                $row[$uniqueKey] = $code;
                try {
                    $pdo->prepare($sql)->execute(array_values($row));
                    return ['ok' => true, 'level' => $level, 'code' => $code];
                } catch (PDOException $retryEx) {
                    return ['ok' => false, 'error' => 'Unable to save the location'];
                }
            }
            return ['ok' => false, 'error' => 'Unable to save the location'];
        }
        return ['ok' => false, 'error' => 'Unable to save the location'];
    }

    return ['ok' => true, 'level' => $level, 'code' => $code];
}
