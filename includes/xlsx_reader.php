<?php
/**
 * Minimal .xlsx reader (ZipArchive + SimpleXML). No Composer.
 * Returns: ['sheets' => [ sheetName => [ 'headers' => [], 'rows' => [ [] ] ] ]]
 */

function xlsx_read(string $path): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('PHP ZipArchive extension required for Excel import');
    }
    if (!is_readable($path)) {
        throw new RuntimeException('Excel file not readable');
    }

    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        throw new RuntimeException('Cannot open xlsx (is it a real .xlsx file?)');
    }

    $shared = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $shared = xlsx_parse_shared_strings($ss);
    }

    $workbook = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($workbook === false || $rels === false) {
        $zip->close();
        throw new RuntimeException('Invalid xlsx workbook');
    }

    $sheetMap = xlsx_sheet_targets($workbook, $rels);
    $out = ['sheets' => []];

    foreach ($sheetMap as $name => $target) {
        $target = ltrim($target, '/');
        if (strpos($target, 'xl/') !== 0) {
            $target = 'xl/' . $target;
        }
        $xml = $zip->getFromName($target);
        if ($xml === false) {
            continue;
        }
        $grid = xlsx_parse_sheet($xml, $shared);
        if (!$grid) {
            $out['sheets'][$name] = ['headers' => [], 'rows' => []];
            continue;
        }
        $headers = array_shift($grid);
        $headers = array_map(static fn($h) => trim((string) $h), $headers);
        $rows = [];
        foreach ($grid as $row) {
            if (count(array_filter($row, static fn($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = $row;
        }
        $out['sheets'][$name] = ['headers' => $headers, 'rows' => $rows];
    }

    $zip->close();
    return $out;
}

function xlsx_parse_shared_strings(string $xml): array
{
    $out = [];
    $sx = @simplexml_load_string($xml);
    if (!$sx) {
        return $out;
    }
    $sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $sis = $sx->xpath('//m:si') ?: [];
    foreach ($sis as $si) {
        $texts = $si->xpath('.//m:t');
        $buf = '';
        if ($texts) {
            foreach ($texts as $t) {
                $buf .= (string) $t;
            }
        }
        $out[] = $buf;
    }
    return $out;
}

function xlsx_sheet_targets(string $workbookXml, string $relsXml): array
{
    $wb = @simplexml_load_string($workbookXml);
    $rl = @simplexml_load_string($relsXml);
    if (!$wb || !$rl) {
        return [];
    }

    $wb->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
    $rl->registerXPathNamespace('pr', 'http://schemas.openxmlformats.org/package/2006/relationships');

    $ridToTarget = [];
    foreach ($rl->xpath('//pr:Relationship') ?: [] as $rel) {
        $ridToTarget[(string) $rel['Id']] = (string) $rel['Target'];
    }

    $map = [];
    foreach ($wb->xpath('//m:sheets/m:sheet') ?: [] as $sheet) {
        $name = (string) $sheet['name'];
        $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        if ($rid === '') {
            $rid = (string) $sheet['id'];
        }
        if ($name !== '' && isset($ridToTarget[$rid])) {
            $map[$name] = $ridToTarget[$rid];
        }
    }
    return $map;
}

function xlsx_parse_sheet(string $xml, array $shared): array
{
    $sx = @simplexml_load_string($xml);
    if (!$sx) {
        return [];
    }
    $sx->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

    $rows = $sx->xpath('//m:sheetData/m:row') ?: [];
    $grid = [];
    $maxCol = 0;

    foreach ($rows as $row) {
        $rIndex = ((int) $row['r']) - 1;
        if ($rIndex < 0) {
            $rIndex = count($grid);
        }
        while (count($grid) <= $rIndex) {
            $grid[] = [];
        }
        foreach ($row->xpath('./m:c') ?: [] as $c) {
            $ref = (string) $c['r'];
            $col = xlsx_col_index($ref);
            $maxCol = max($maxCol, $col);
            $type = (string) $c['t'];
            $v = isset($c->v) ? (string) $c->v : '';
            if ($type === 's') {
                $v = $shared[(int) $v] ?? '';
            } elseif ($type === 'inlineStr') {
                $tNodes = $c->xpath('.//m:t');
                $v = '';
                if ($tNodes) {
                    foreach ($tNodes as $t) {
                        $v .= (string) $t;
                    }
                }
            }
            $grid[$rIndex][$col] = $v;
        }
    }

    // Normalize to rectangular rows
    $norm = [];
    foreach ($grid as $row) {
        $line = [];
        for ($i = 0; $i <= $maxCol; $i++) {
            $line[] = isset($row[$i]) ? (string) $row[$i] : '';
        }
        $norm[] = $line;
    }
    return $norm;
}

function xlsx_col_index(string $cellRef): int
{
    if (!preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
        return 0;
    }
    $letters = strtoupper($m[1]);
    $n = 0;
    $len = strlen($letters);
    for ($i = 0; $i < $len; $i++) {
        $n = $n * 26 + (ord($letters[$i]) - 64);
    }
    return $n - 1;
}

/**
 * Map Excel sheet name → level key
 */
function xlsx_guess_level(string $sheetName, array $cfg): ?string
{
    $n = mb_strtolower(trim($sheetName), 'UTF-8');
    $n = preg_replace('/\s+/u', ' ', $n);

    $aliases = [
        'region' => ['region', 'regions', 'रिजन', 'rajan', 'rijan'],
        'loksabha' => ['loksabha', 'lok sabha', 'लोकसभा', 'ls'],
        'district' => ['district', 'districts', 'जिला', 'जिल्हा', 'zilha', 'zila'],
        'vidhansabha' => ['vidhansabha', 'vidhan sabha', 'विधानसभा', 'assembly', 'vs'],
        'taluka' => ['taluka', 'talukas', 'तालुका', 'tehsil'],
        'panchayat_samiti' => ['panchayat_samiti', 'panchayat samiti', 'पंचायत_समिति', 'पंचायत समिती', 'block', 'ps'],
        'zp_circle' => ['zp_circle', 'zp circle', 'circle', 'circles', 'सर्कल', 'zp सर्कल'],
        'gram_panchayat' => ['gram_panchayat', 'gram panchayat', 'ग्रामपंचायत', 'gp'],
        'village' => ['village', 'villages', 'गाव', 'गाँव', 'gaon', 'gao'],
    ];

    foreach ($cfg['order'] as $level) {
        $label = mb_strtolower($cfg['labels'][$level], 'UTF-8');
        if ($n === $level || $n === $label) {
            return $level;
        }
        foreach ($aliases[$level] as $a) {
            if ($n === $a || mb_strpos($n, $a) !== false) {
                return $level;
            }
        }
    }
    return null;
}
