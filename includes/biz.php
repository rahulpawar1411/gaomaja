<?php

/**
 * व्यवसाय श्रेणी master — पद नाही (आधी गलती से ED-GOAT वगैरह पद में थे)
 */
function biz_seed_defaults(): array
{
    return [
        ['code' => 'GOAT', 'name_mr' => 'शेळीपालन', 'name_en' => 'Goat rearing', 'sort_order' => 10],
        ['code' => 'POUL', 'name_mr' => 'कुक्कुटपालन', 'name_en' => 'Poultry', 'sort_order' => 20],
        ['code' => 'DAIRY', 'name_mr' => 'दुग्ध व्यवसाय', 'name_en' => 'Dairy', 'sort_order' => 30],
        ['code' => 'SHOP', 'name_mr' => 'शॉपी व्यवसाय', 'name_en' => 'Shop business', 'sort_order' => 40],
    ];
}

function ensure_biz_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS biz_master (
      code VARCHAR(32) NOT NULL PRIMARY KEY,
      name_mr VARCHAR(191) NOT NULL,
      name_en VARCHAR(191) DEFAULT NULL,
      sort_order INT NOT NULL DEFAULT 0,
      status VARCHAR(20) NOT NULL DEFAULT 'active',
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $ins = $pdo->prepare(
        "INSERT INTO biz_master (code, name_mr, name_en, sort_order, status)
         VALUES (?, ?, ?, ?, 'active')
         ON DUPLICATE KEY UPDATE
           name_mr = VALUES(name_mr),
           name_en = VALUES(name_en),
           sort_order = VALUES(sort_order)"
    );
    foreach (biz_seed_defaults() as $b) {
        $ins->execute([$b['code'], $b['name_mr'], $b['name_en'], $b['sort_order']]);
    }
    $done = true;
}

function biz_list(?PDO $pdo = null): array
{
    try {
        $pdo = $pdo ?: db();
        ensure_biz_schema($pdo);
        $rows = $pdo->query(
            "SELECT code, name_mr, name_en, sort_order
             FROM biz_master
             WHERE status = 'active'
             ORDER BY sort_order, name_mr"
        )->fetchAll();
        if ($rows) {
            return $rows;
        }
    } catch (Throwable $e) {
        // fall through to seed list
    }
    return array_map(static function ($b) {
        return [
            'code' => $b['code'],
            'name_mr' => $b['name_mr'],
            'name_en' => $b['name_en'] ?? null,
            'sort_order' => $b['sort_order'] ?? 0,
        ];
    }, biz_seed_defaults());
}

function biz_codes(?PDO $pdo = null): array
{
    return array_column(biz_list($pdo), 'code');
}

function biz_label(string $code, ?PDO $pdo = null): string
{
    foreach (biz_list($pdo) as $b) {
        if ($b['code'] === $code) {
            return $b['name_mr'];
        }
    }
    return $code;
}
