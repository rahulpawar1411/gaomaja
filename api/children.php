<?php
/**
 * Strict parent → child from master tables.
 * Labels include master codes so each dropdown matches Excel master.
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

auth_require_api();
if (!auth_can('location.read') && !auth_can('projects.read')) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Access denied', 'items' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$level = $_GET['level'] ?? '';
$cfg = levels();

if (!in_array($level, $cfg['order'], true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid level', 'items' => []], JSON_UNESCAPED_UNICODE);
    exit;
}

$filters = [
    'region'           => trim((string) ($_GET['region'] ?? '')),
    'loksabha'         => trim((string) ($_GET['loksabha'] ?? '')),
    'district'         => trim((string) ($_GET['district'] ?? '')),
    'vidhansabha'      => trim((string) ($_GET['vidhansabha'] ?? '')),
    'taluka'           => trim((string) ($_GET['taluka'] ?? '')),
    'panchayat_samiti' => trim((string) ($_GET['panchayat_samiti'] ?? '')),
    'zp_circle'        => trim((string) ($_GET['zp_circle'] ?? '')),
    'gram_panchayat'   => trim((string) ($_GET['gram_panchayat'] ?? '')),
];

try {
    $pdo = db();
    $items = fetch_options($pdo, $level, $filters);
    echo json_encode([
        'ok' => true,
        'level' => $level,
        'master' => $cfg['labels'][$level] ?? $level,
        'count' => count($items),
        'items' => $items,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode([
        'ok' => false,
        'error' => app_api_error_message($ex),
        'items' => [],
    ], JSON_UNESCAPED_UNICODE);
}

/**
 * @param array<string,string> $f
 * @return list<array{value:string,label:string}>
 */
function fetch_options(PDO $pdo, string $level, array $f): array
{
    switch ($level) {
        case 'region':
            // Master: regions
            return $pdo->query(
                "SELECT region_code AS value,
                        CONCAT(region_code, ' - ', name_mr) AS label
                 FROM regions
                 ORDER BY name_mr"
            )->fetchAll();

        case 'loksabha':
            // Master: loksabhas — only of selected region
            if ($f['region'] === '') {
                return [];
            }
            $sql = "SELECT DISTINCT ls.lgd_code AS value,
                           CONCAT(IFNULL(ls.eci_no,''), ' - ', ls.name_mr) AS label
                    FROM loksabhas ls
                    INNER JOIN vidhansabhas vs ON (
                        vs.loksabha_eci = ls.eci_no
                        OR vs.loksabha_name = CONCAT(ls.eci_no, '-', ls.name_mr)
                        OR vs.loksabha_name LIKE CONCAT('%', ls.name_mr)
                    )
                    INNER JOIN districts d ON d.lgd_code = vs.main_district_code
                    WHERE d.region_code = :region
                    ORDER BY ls.name_mr";
            $st = $pdo->prepare($sql);
            $st->execute(['region' => $f['region']]);
            return $st->fetchAll();

        case 'district':
            // Master: districts — of region + loksabha
            if ($f['region'] === '' || $f['loksabha'] === '') {
                return [];
            }
            $sql = "SELECT DISTINCT d.lgd_code AS value,
                           CONCAT(d.lgd_code, ' - ', d.name_mr) AS label
                    FROM districts d
                    WHERE d.region_code = :region
                      AND EXISTS (
                        SELECT 1 FROM vidhansabhas vs
                        INNER JOIN loksabhas ls ON ls.lgd_code = :ls
                        WHERE vs.main_district_code = d.lgd_code
                          AND (
                            vs.loksabha_eci = ls.eci_no
                            OR vs.loksabha_name = CONCAT(ls.eci_no, '-', ls.name_mr)
                            OR vs.loksabha_name LIKE CONCAT('%', ls.name_mr)
                            OR d.loksabha LIKE CONCAT('%', ls.eci_no, '-', ls.name_mr, '%')
                            OR d.loksabha LIKE CONCAT('%', ls.name_mr, '%')
                          )
                      )
                    ORDER BY d.name_mr";
            $st = $pdo->prepare($sql);
            $st->execute(['region' => $f['region'], 'ls' => $f['loksabha']]);
            return $st->fetchAll();

        case 'vidhansabha':
            // Master: vidhansabhas — of district + loksabha
            if ($f['district'] === '' || $f['loksabha'] === '') {
                return [];
            }
            $sql = "SELECT vs.lgd_code AS value,
                           CONCAT(IFNULL(vs.eci_no,''), ' - ', vs.name_mr) AS label
                    FROM vidhansabhas vs
                    WHERE vs.main_district_code = :dist
                      AND EXISTS (
                        SELECT 1 FROM loksabhas ls
                        WHERE ls.lgd_code = :ls
                          AND (
                            vs.loksabha_eci = ls.eci_no
                            OR vs.loksabha_name = CONCAT(ls.eci_no, '-', ls.name_mr)
                            OR vs.loksabha_name LIKE CONCAT('%', ls.name_mr)
                          )
                      )
                    ORDER BY CAST(vs.eci_no AS UNSIGNED), vs.name_mr";
            $st = $pdo->prepare($sql);
            $st->execute(['dist' => $f['district'], 'ls' => $f['loksabha']]);
            return $st->fetchAll();

        case 'taluka':
            // Master: talukas — of district + vidhansabha
            if ($f['district'] === '' || $f['vidhansabha'] === '') {
                return [];
            }
            $sql = "SELECT t.lgd_code AS value,
                           CONCAT(t.lgd_code, ' - ', t.name_mr) AS label
                    FROM talukas t
                    WHERE t.district_code = :dist
                      AND EXISTS (
                        SELECT 1 FROM vidhansabhas vs
                        WHERE vs.lgd_code = :vs
                          AND (
                            t.vidhansabha = CONCAT(vs.eci_no, '-', vs.name_mr)
                            OR t.vidhansabha LIKE CONCAT('%', vs.eci_no, '-', vs.name_mr, '%')
                            OR t.vidhansabha LIKE CONCAT('%', vs.name_mr, '%')
                          )
                      )
                    ORDER BY t.name_mr";
            $st = $pdo->prepare($sql);
            $st->execute(['dist' => $f['district'], 'vs' => $f['vidhansabha']]);
            return $st->fetchAll();

        case 'panchayat_samiti':
            // Master: panchayat_samitis — of district + taluka
            if ($f['district'] === '' || $f['taluka'] === '') {
                return [];
            }
            $sql = "SELECT ps.lgd_code AS value,
                           CONCAT(ps.lgd_code, ' - ', ps.name_mr) AS label
                    FROM panchayat_samitis ps
                    WHERE ps.district_code = :dist
                      AND (
                        ps.main_taluka_code = :tal
                        OR FIND_IN_SET(:tal2, REPLACE(IFNULL(ps.other_talukas,''), ' ', ''))
                        OR ps.main_taluka_name = (SELECT name_mr FROM talukas WHERE lgd_code = :tal3 LIMIT 1)
                      )
                    ORDER BY ps.name_mr";
            $st = $pdo->prepare($sql);
            $st->execute([
                'dist' => $f['district'],
                'tal' => $f['taluka'],
                'tal2' => $f['taluka'],
                'tal3' => $f['taluka'],
            ]);
            return $st->fetchAll();

        case 'zp_circle':
            // Master: zp_circles — of district + taluka (+ previous)
            if ($f['district'] === '' || $f['taluka'] === '') {
                return [];
            }
            return fetch_zp_circles($pdo, $f);

        case 'gram_panchayat':
            // Master: gram_panchayats — of previous chain
            if ($f['district'] === '' || $f['taluka'] === '') {
                return [];
            }
            return fetch_gram_panchayats($pdo, $f);

        case 'village':
            // Master: villages — of GP (or taluka/circle if GP empty)
            return fetch_villages($pdo, $f);
    }

    return [];
}

/**
 * @param array<string,string> $f
 * @return list<array{value:string,label:string}>
 */
function fetch_zp_circles(PDO $pdo, array $f): array
{
    $base = "SELECT z.zp_circle_id AS value,
                    CONCAT(z.zp_circle_id, ' - ', COALESCE(NULLIF(z.name_mr,''), NULLIF(z.name_en,''), z.zp_circle_id)) AS label
             FROM zp_circles z
             WHERE z.district_code = :dist
               AND (
                    z.taluka_code = :tal
                    OR z.taluka_name = (SELECT name_mr FROM talukas WHERE lgd_code = :tal2 LIMIT 1)
                    OR (
                        (z.taluka_code IS NULL OR z.taluka_code = '')
                        AND z.taluka_name LIKE CONCAT('%', (SELECT name_mr FROM talukas WHERE lgd_code = :tal3 LIMIT 1), '%')
                    )
               )";
    $params = [
        'dist' => $f['district'],
        'tal' => $f['taluka'],
        'tal2' => $f['taluka'],
        'tal3' => $f['taluka'],
    ];

    $sql = $base;
    if ($f['panchayat_samiti'] !== '') {
        $sql .= " AND (
            z.ps_group IS NULL OR z.ps_group = ''
            OR z.ps_group LIKE CONCAT('%', (SELECT name_mr FROM panchayat_samitis WHERE lgd_code = :ps LIMIT 1), '%')
        )";
        $params['ps'] = $f['panchayat_samiti'];
    }
    if ($f['vidhansabha'] !== '') {
        $sql .= " AND (
            z.vidhansabha IS NULL OR z.vidhansabha = ''
            OR EXISTS (
                SELECT 1 FROM vidhansabhas vs
                WHERE vs.lgd_code = :vs
                  AND (
                    z.vidhansabha = CONCAT(vs.eci_no, '-', vs.name_mr)
                    OR z.vidhansabha LIKE CONCAT('%', vs.eci_no, '-', vs.name_mr, '%')
                    OR z.vidhansabha LIKE CONCAT('%', vs.name_mr, '%')
                  )
            )
        )";
        $params['vs'] = $f['vidhansabha'];
    }
    $sql .= " ORDER BY label";

    $rows = run_query($pdo, $sql, $params);
    if ($rows) {
        return $rows;
    }

    // Still previous-dependent: district + taluka only
    return run_query($pdo, $base . " ORDER BY label", [
        'dist' => $f['district'],
        'tal' => $f['taluka'],
        'tal2' => $f['taluka'],
        'tal3' => $f['taluka'],
    ]);
}

/**
 * @param array<string,string> $f
 * @return list<array{value:string,label:string}>
 */
function fetch_gram_panchayats(PDO $pdo, array $f): array
{
    $attempts = [];

    // 1) district + taluka + circle + ps
    $sql = "SELECT gp.lgd_code AS value,
                   CONCAT(gp.lgd_code, ' - ', gp.name_mr) AS label
            FROM gram_panchayats gp
            WHERE gp.district_code = :dist AND gp.taluka_code = :tal";
    $p = ['dist' => $f['district'], 'tal' => $f['taluka']];
    if ($f['zp_circle'] !== '') {
        $sql .= " AND gp.zp_circle_id = :cir";
        $p['cir'] = $f['zp_circle'];
    }
    if ($f['panchayat_samiti'] !== '') {
        $sql .= " AND gp.ps_code = :ps";
        $p['ps'] = $f['panchayat_samiti'];
    }
    $attempts[] = [$sql . " ORDER BY gp.name_mr", $p];

    // 2) district + taluka + circle
    if ($f['zp_circle'] !== '') {
        $attempts[] = [
            "SELECT gp.lgd_code AS value, CONCAT(gp.lgd_code, ' - ', gp.name_mr) AS label
             FROM gram_panchayats gp
             WHERE gp.district_code = :dist AND gp.taluka_code = :tal AND gp.zp_circle_id = :cir
             ORDER BY gp.name_mr",
            ['dist' => $f['district'], 'tal' => $f['taluka'], 'cir' => $f['zp_circle']],
        ];
    }

    // 3) district + taluka + ps
    if ($f['panchayat_samiti'] !== '') {
        $attempts[] = [
            "SELECT gp.lgd_code AS value, CONCAT(gp.lgd_code, ' - ', gp.name_mr) AS label
             FROM gram_panchayats gp
             WHERE gp.district_code = :dist AND gp.taluka_code = :tal AND gp.ps_code = :ps
             ORDER BY gp.name_mr",
            ['dist' => $f['district'], 'tal' => $f['taluka'], 'ps' => $f['panchayat_samiti']],
        ];
    }

    // 4) district + taluka
    $attempts[] = [
        "SELECT gp.lgd_code AS value, CONCAT(gp.lgd_code, ' - ', gp.name_mr) AS label
         FROM gram_panchayats gp
         WHERE gp.district_code = :dist AND gp.taluka_code = :tal
         ORDER BY gp.name_mr",
        ['dist' => $f['district'], 'tal' => $f['taluka']],
    ];

    foreach ($attempts as [$q, $params]) {
        $rows = run_query($pdo, $q, $params);
        if ($rows) {
            return $rows;
        }
    }
    return [];
}

/**
 * @param array<string,string> $f
 * @return list<array{value:string,label:string}>
 */
function fetch_villages(PDO $pdo, array $f): array
{
    if ($f['gram_panchayat'] !== '') {
        $sql = "SELECT v.lgd_code AS value,
                       CONCAT(v.lgd_code, ' - ', v.name_mr) AS label
                FROM villages v
                WHERE v.gp_code = :gp
                ORDER BY v.name_mr";
        return run_query($pdo, $sql, ['gp' => $f['gram_panchayat']]);
    }

    if ($f['district'] === '' || $f['taluka'] === '') {
        return [];
    }

    $sql = "SELECT v.lgd_code AS value,
                   CONCAT(v.lgd_code, ' - ', v.name_mr) AS label
            FROM villages v
            WHERE v.district_code = :dist AND v.taluka_code = :tal";
    $params = ['dist' => $f['district'], 'tal' => $f['taluka']];

    if ($f['zp_circle'] !== '') {
        $sql .= " AND (v.zp_circle_id = :cir OR v.zp_circle_id IS NULL OR v.zp_circle_id = '')";
        $params['cir'] = $f['zp_circle'];
    }
    if ($f['panchayat_samiti'] !== '') {
        $sql .= " AND (v.ps_code = :ps OR v.ps_code IS NULL OR v.ps_code = '')";
        $params['ps'] = $f['panchayat_samiti'];
    }

    $sql .= " ORDER BY v.name_mr";
    $rows = run_query($pdo, $sql, $params);
    if ($rows) {
        return $rows;
    }

    // Fallback still within taluka master
    return run_query(
        $pdo,
        "SELECT v.lgd_code AS value, CONCAT(v.lgd_code, ' - ', v.name_mr) AS label
         FROM villages v
         WHERE v.district_code = :dist AND v.taluka_code = :tal
         ORDER BY v.name_mr",
        ['dist' => $f['district'], 'tal' => $f['taluka']]
    );
}

/**
 * @param array<string,string> $params
 * @return list<array{value:string,label:string}>
 */
function run_query(PDO $pdo, string $sql, array $params): array
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}
