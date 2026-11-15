<?php

/**
 * पद — GMUF Project पदरचना (डेमो सारखे)
 * व्यवसाय (शेळी/कुक्कुट/दुग्ध/शॉपी) = category, पद नाही.
 */
function role_list(): array
{
    return [
        [
            'code' => 'MD',
            'name_mr' => 'मॅनेजिंग डायरेक्टर',
            'name_full' => 'मॅनेजिंग डायरेक्टर (MD)',
            'name_en' => 'Managing Director',
            'level' => 4,
            'unit' => 'vidhansabha',
            'parent_code' => null,
            'gender_rule' => null,
            'needs_biz' => false,
        ],
        [
            'code' => 'ED',
            'name_mr' => 'एक्झिक्युटिव्ह डायरेक्टर',
            'name_full' => 'एक्झिक्युटिव्ह डायरेक्टर (ED)',
            'name_en' => 'Executive Director',
            'level' => 4,
            'unit' => 'vidhansabha',
            'parent_code' => 'MD',
            'gender_rule' => null,
            'needs_biz' => true,
        ],
        [
            'code' => 'CC',
            'name_mr' => 'सर्कल कोऑर्डिनेटर / असिस्टंट डायरेक्टर',
            'name_full' => 'सर्कल कोऑर्डिनेटर / असिस्टंट डायरेक्टर (CC)',
            'name_en' => 'Circle Coordinator',
            'level' => 3,
            'unit' => 'circle',
            'parent_code' => 'MD',
            'gender_rule' => 'F',
            'needs_biz' => false,
        ],
        [
            'code' => 'PD',
            'name_mr' => 'पर्चेस डायरेक्टर',
            'name_full' => 'पर्चेस डायरेक्टर (PD)',
            'name_en' => 'Purchase Director',
            'level' => 3,
            'unit' => 'circle',
            'parent_code' => 'MD',
            'gender_rule' => 'M',
            'needs_biz' => false,
        ],
        [
            'code' => 'FD',
            'name_mr' => 'फिल्ड डायरेक्टर',
            'name_full' => 'फिल्ड डायरेक्टर (FD)',
            'name_en' => 'Field Director',
            'level' => 2,
            'unit' => 'gramsangh',
            'parent_code' => 'CC',
            'gender_rule' => 'F',
            'needs_biz' => false,
        ],
        [
            'code' => 'UGL',
            'name_mr' => 'उद्योग ग्रुप लीडर',
            'name_full' => 'उद्योग ग्रुप लीडर (UGL)',
            'name_en' => 'Udyog Group Leader',
            'level' => 2,
            'unit' => 'village',
            'parent_code' => 'FD',
            'gender_rule' => 'F',
            'needs_biz' => false, // shop category अलग (later)
        ],
        [
            'code' => 'FARMER',
            'name_mr' => 'शेतकरी उद्योजक / भागीदार',
            'name_full' => 'शेतकरी उद्योजक / भागीदार (FARMER)',
            'name_en' => 'Farmer Entrepreneur',
            'level' => 1,
            'unit' => 'village',
            'parent_code' => 'UGL',
            'gender_rule' => null,
            'needs_biz' => true,
        ],
        [
            'code' => 'US',
            'name_mr' => 'उद्योग सखी / लाभार्थी महिला',
            'name_full' => 'उद्योग सखी / लाभार्थी महिला (US)',
            'name_en' => 'Udyog Sakhi',
            'level' => 1,
            'unit' => 'village',
            'parent_code' => 'UGL',
            'gender_rule' => 'F',
            'needs_biz' => true,
        ],
    ];
}

function role_codes(): array
{
    return array_column(role_list(), 'code');
}

// व्यवसाय श्रेणी master → includes/biz.php (biz_list / biz_codes)

function role_by_code(string $code): ?array
{
    foreach (role_list() as $r) {
        if ($r['code'] === $code) {
            return $r;
        }
    }
    return null;
}

/** Dropdown: मराठी पूर्ण रूप */
function role_dropdown_label(array $r): string
{
    return $r['name_full'] ?? ($r['name_mr'] . ' (' . $r['code'] . ')');
}

/**
 * Parent → child (खाली दिसणारे). व्यवसाय category वेगळी.
 */
function role_children_map(): array
{
    return [
        'ADMIN' => ['MD', 'ED', 'CC', 'PD', 'FD', 'UGL', 'FARMER', 'US'],
        'MD' => ['ED', 'CC', 'PD', 'FD', 'UGL', 'FARMER', 'US'],
        'ED' => ['FARMER', 'US'],
        'CC' => ['FD', 'UGL', 'FARMER', 'US'],
        'PD' => [],
        'FD' => ['UGL', 'FARMER', 'US'],
        'UGL' => ['FARMER', 'US'],
        'FARMER' => ['US'],
        'US' => [],
    ];
}

function ensure_people_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    require_once __DIR__ . '/biz.php';
    ensure_biz_schema($pdo);

    $pdo->exec("CREATE TABLE IF NOT EXISTS roles (
      code VARCHAR(32) NOT NULL PRIMARY KEY,
      name_mr VARCHAR(191) NOT NULL,
      name_en VARCHAR(191) DEFAULT NULL,
      name_full VARCHAR(255) DEFAULT NULL,
      level_no INT DEFAULT NULL,
      unit_type VARCHAR(32) DEFAULT NULL,
      parent_code VARCHAR(32) DEFAULT NULL,
      gender_rule VARCHAR(10) DEFAULT NULL,
      sort_order INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    foreach ([
        "ALTER TABLE roles ADD COLUMN name_full VARCHAR(255) DEFAULT NULL AFTER name_en",
        "ALTER TABLE roles ADD COLUMN level_no INT DEFAULT NULL AFTER name_full",
        "ALTER TABLE roles ADD COLUMN unit_type VARCHAR(32) DEFAULT NULL AFTER level_no",
        "ALTER TABLE roles ADD COLUMN parent_code VARCHAR(32) DEFAULT NULL AFTER unit_type",
        "ALTER TABLE roles ADD COLUMN gender_rule VARCHAR(10) DEFAULT NULL AFTER parent_code",
    ] as $alter) {
        try {
            $pdo->exec($alter);
        } catch (Throwable $e) {
            // already exists
        }
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS people (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      role_code VARCHAR(32) NOT NULL,
      name VARCHAR(191) NOT NULL,
      mobile VARCHAR(15) DEFAULT NULL,
      gender VARCHAR(10) DEFAULT NULL,
      biz_code VARCHAR(32) DEFAULT NULL,
      village_lgd VARCHAR(32) NOT NULL,
      village_name VARCHAR(191) DEFAULT NULL,
      region_code VARCHAR(32) DEFAULT NULL,
      loksabha_code VARCHAR(32) DEFAULT NULL,
      district_code VARCHAR(32) DEFAULT NULL,
      vidhansabha_code VARCHAR(32) DEFAULT NULL,
      taluka_code VARCHAR(32) DEFAULT NULL,
      panchayat_samiti_code VARCHAR(32) DEFAULT NULL,
      zp_circle_id VARCHAR(32) DEFAULT NULL,
      gram_panchayat_code VARCHAR(32) DEFAULT NULL,
      status VARCHAR(32) NOT NULL DEFAULT 'active',
      remark TEXT DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      KEY idx_people_village (village_lgd),
      KEY idx_people_role (role_code),
      KEY idx_people_mobile (mobile)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    try {
        $pdo->exec("ALTER TABLE people ADD COLUMN biz_code VARCHAR(32) DEFAULT NULL AFTER gender");
    } catch (Throwable $e) {
        // exists
    }
    try {
        $pdo->exec("ALTER TABLE people ADD COLUMN reporting_senior_id INT UNSIGNED DEFAULT NULL AFTER biz_code");
    } catch (Throwable $e) {
        // exists
    }
    try {
        $pdo->exec("ALTER TABLE people ADD COLUMN address VARCHAR(255) DEFAULT NULL AFTER remark");
    } catch (Throwable $e) {
        // exists
    }
    try {
        $pdo->exec('ALTER TABLE people ADD KEY idx_people_senior (reporting_senior_id)');
    } catch (Throwable $e) {
        // exists
    }
    try {
        $pdo->exec('ALTER TABLE people ADD KEY idx_people_region (region_code)');
    } catch (Throwable $e) {
        // exists
    }
    try {
        $pdo->exec('ALTER TABLE people ADD KEY idx_people_district (district_code)');
    } catch (Throwable $e) {
        // exists
    }

    // Keep role master clean. Do NOT auto-delete people rows (data safety).
    $valid = array_merge(['ADMIN'], role_codes());
    $placeholders = implode(',', array_fill(0, count($valid), '?'));
    $pdo->prepare("DELETE FROM roles WHERE code NOT IN ({$placeholders})")->execute($valid);

    $ins = $pdo->prepare(
        "INSERT INTO roles (code, name_mr, name_en, name_full, level_no, unit_type, parent_code, gender_rule, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           name_mr = VALUES(name_mr),
           name_en = VALUES(name_en),
           name_full = VALUES(name_full),
           level_no = VALUES(level_no),
           unit_type = VALUES(unit_type),
           parent_code = VALUES(parent_code),
           gender_rule = VALUES(gender_rule),
           sort_order = VALUES(sort_order)"
    );

    $i = 10;
    foreach (role_list() as $r) {
        $ins->execute([
            $r['code'],
            $r['name_mr'],
            $r['name_en'],
            $r['name_full'] ?? null,
            $r['level'] ?? null,
            $r['unit'] ?? null,
            $r['parent_code'] ?? null,
            $r['gender_rule'] ?? null,
            $i,
        ]);
        $i += 10;
    }
    $done = true;
}
