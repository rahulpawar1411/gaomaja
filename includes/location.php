<?php

/**
 * Resolve people.* location codes → मराठी नाव (master tables).
 */
function location_lookup(PDO $pdo, string $level, string $code): ?array
{
    $code = trim($code);
    if ($code === '') {
        return null;
    }
    $cfg = levels();
    if (!isset($cfg['tables'][$level], $cfg['keys'][$level])) {
        return null;
    }
    $table = $cfg['tables'][$level];
    $key = $cfg['keys'][$level]['value'];
    $labelCol = $cfg['keys'][$level]['label'];

    static $cache = [];
    $ck = $level . ':' . $code;
    if (array_key_exists($ck, $cache)) {
        return $cache[$ck];
    }

    try {
        $st = $pdo->prepare(
            "SELECT `{$key}` AS code, `{$labelCol}` AS name_mr, name_en
             FROM `{$table}`
             WHERE CAST(`{$key}` AS CHAR) = ? OR `{$key}` = ?
             LIMIT 1"
        );
        $st->execute([$code, $code]);
        $row = $st->fetch();
        $cache[$ck] = $row ?: null;
    } catch (Throwable $e) {
        $cache[$ck] = null;
    }
    return $cache[$ck];
}

/**
 * People row → display list: label, name, code
 * @return list<array{label:string,name:string,code:string}>
 */
function person_location_display(PDO $pdo, array $person): array
{
    $map = [
        ['level' => 'region', 'col' => 'region_code', 'label' => 'रिजन'],
        ['level' => 'loksabha', 'col' => 'loksabha_code', 'label' => 'लोकसभा'],
        ['level' => 'district', 'col' => 'district_code', 'label' => 'जिल्हा'],
        ['level' => 'vidhansabha', 'col' => 'vidhansabha_code', 'label' => 'विधानसभा'],
        ['level' => 'taluka', 'col' => 'taluka_code', 'label' => 'तालुका'],
        ['level' => 'panchayat_samiti', 'col' => 'panchayat_samiti_code', 'label' => 'पंचायत समिती'],
        ['level' => 'zp_circle', 'col' => 'zp_circle_id', 'label' => 'सर्कल'],
        ['level' => 'gram_panchayat', 'col' => 'gram_panchayat_code', 'label' => 'ग्रामपंचायत'],
        ['level' => 'village', 'col' => 'village_lgd', 'label' => 'गाव'],
    ];

    $out = [];
    foreach ($map as $m) {
        $code = trim((string) ($person[$m['col']] ?? ''));
        if ($code === '') {
            $out[] = ['label' => $m['label'], 'name' => '—', 'code' => ''];
            continue;
        }
        $hit = location_lookup($pdo, $m['level'], $code);
        $name = $hit['name_mr'] ?? '';
        // Village often has village_name on people row
        if ($name === '' && $m['level'] === 'village' && !empty($person['village_name'])) {
            $name = (string) $person['village_name'];
        }
        if ($name === '') {
            $name = $code; // fallback if master missing
        }
        $out[] = [
            'label' => $m['label'],
            'name' => $name,
            'code' => $code,
        ];
    }
    return $out;
}
