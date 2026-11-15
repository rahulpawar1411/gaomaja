<?php

/**
 * GMUF प्रकल्प — सर्कल / ग्रामसंघ / गाव लाभार्थी + बैंक/शेड स्थिती
 * (Login simple; no GPS on photos)
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/roles.php';
require_once __DIR__ . '/biz.php';

function project_bank_stages(): array
{
    return [
        'B1' => 'बँक वाटप',
        'B2' => 'प्रस्ताव तयार',
        'B3' => 'बँकेत दाखल',
        'B4' => 'अधिक कागदपत्रे',
        'B5' => 'मंजूर',
        'B6' => 'नाकारले',
        'B7' => 'वितरण',
        'B8' => 'युनिट उभारले',
        'B9' => 'परतफेड सुरू',
    ];
}

function project_shed_stages(): array
{
    return [
        'S1' => 'तपासणी बाकी',
        'S2' => 'शेड योग्य — काम सुरू',
        'S3' => 'शेड नाही — प्रस्ताव',
        'S4' => 'बांधकाम सुरू',
        'S5' => 'बांधकाम पूर्ण',
    ];
}

function project_bank_label(?string $code): string
{
    $map = project_bank_stages();
    $code = (string) $code;
    return $map[$code] ?? ($code !== '' ? $code : '—');
}

function project_shed_label(?string $code): string
{
    $map = project_shed_stages();
    $code = (string) $code;
    return $map[$code] ?? ($code !== '' ? $code : '—');
}

function ensure_project_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }

    ensure_people_schema($pdo);

    $pdo->exec("CREATE TABLE IF NOT EXISTS gmuf_circles (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      code VARCHAR(64) NOT NULL,
      name VARCHAR(191) NOT NULL,
      vidhansabha_code VARCHAR(32) DEFAULT NULL,
      vidhansabha_name VARCHAR(191) DEFAULT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'active',
      created_by INT UNSIGNED DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_gmuf_circle_code (code),
      KEY idx_gmuf_circle_vs (vidhansabha_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS gmuf_gramsanghs (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      circle_id INT UNSIGNED NOT NULL,
      code VARCHAR(64) NOT NULL,
      name VARCHAR(191) NOT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'active',
      created_by INT UNSIGNED DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_gmuf_gs_code (code),
      KEY idx_gmuf_gs_circle (circle_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS gmuf_gramsangh_villages (
      gramsangh_id INT UNSIGNED NOT NULL,
      village_lgd VARCHAR(32) NOT NULL,
      village_name VARCHAR(191) DEFAULT NULL,
      PRIMARY KEY (gramsangh_id, village_lgd),
      KEY idx_gmuf_gs_vil (village_lgd)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    foreach ([
        "ALTER TABLE people ADD COLUMN bank_stage VARCHAR(8) DEFAULT NULL AFTER address",
        "ALTER TABLE people ADD COLUMN shed_status VARCHAR(8) DEFAULT NULL AFTER bank_stage",
        "ALTER TABLE people ADD COLUMN partner_id INT UNSIGNED DEFAULT NULL AFTER shed_status",
        "ALTER TABLE people ADD COLUMN photo_path VARCHAR(255) DEFAULT NULL AFTER partner_id",
        "ALTER TABLE people ADD COLUMN approval_status VARCHAR(20) NOT NULL DEFAULT 'approved' AFTER photo_path",
        "ALTER TABLE people ADD COLUMN proposed_by INT UNSIGNED DEFAULT NULL AFTER approval_status",
        "ALTER TABLE people ADD COLUMN approved_by INT UNSIGNED DEFAULT NULL AFTER proposed_by",
        "ALTER TABLE people ADD COLUMN approved_at DATETIME DEFAULT NULL AFTER approved_by",
        "ALTER TABLE people ADD KEY idx_people_bank (bank_stage)",
        "ALTER TABLE people ADD KEY idx_people_shed (shed_status)",
        "ALTER TABLE people ADD KEY idx_people_partner (partner_id)",
        "ALTER TABLE people ADD KEY idx_people_approval (approval_status)",
    ] as $alter) {
        try {
            $pdo->exec($alter);
        } catch (Throwable $e) {
            // already exists
        }
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS gmuf_daily_reports (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      report_date DATE NOT NULL,
      person_id INT UNSIGNED NOT NULL,
      village_lgd VARCHAR(32) NOT NULL,
      village_name VARCHAR(191) DEFAULT NULL,
      biz_code VARCHAR(32) DEFAULT NULL,
      animals INT DEFAULT NULL,
      births INT DEFAULT 0,
      deaths INT DEFAULT 0,
      sick INT DEFAULT 0,
      death_reason VARCHAR(255) DEFAULT NULL,
      feed_kg DECIMAL(10,2) DEFAULT NULL,
      medicine_note VARCHAR(255) DEFAULT NULL,
      milk_liters DECIMAL(10,2) DEFAULT NULL,
      eggs_count INT DEFAULT NULL,
      photo_path VARCHAR(255) DEFAULT NULL,
      remark TEXT DEFAULT NULL,
      created_by INT UNSIGNED DEFAULT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      UNIQUE KEY uq_daily_person_date (person_id, report_date),
      KEY idx_daily_date (report_date),
      KEY idx_daily_village (village_lgd)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $pdo->exec("CREATE TABLE IF NOT EXISTS gmuf_diary_visits (
      id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
      visit_date DATE NOT NULL,
      visit_type VARCHAR(32) NOT NULL,
      title VARCHAR(191) NOT NULL,
      person_id INT UNSIGNED DEFAULT NULL,
      village_lgd VARCHAR(32) DEFAULT NULL,
      village_name VARCHAR(191) DEFAULT NULL,
      note TEXT DEFAULT NULL,
      photo_path VARCHAR(255) DEFAULT NULL,
      follow_up_date DATE DEFAULT NULL,
      status VARCHAR(20) NOT NULL DEFAULT 'open',
      created_by INT UNSIGNED NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      KEY idx_diary_date (visit_date),
      KEY idx_diary_type (visit_type),
      KEY idx_diary_by (created_by),
      KEY idx_diary_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $done = true;
}

function project_approval_labels(): array
{
    return [
        'proposed' => 'प्रस्तावित',
        'approved' => 'मंजूर',
        'rejected' => 'नाकारले',
    ];
}

function project_diary_types(): array
{
    return [
        'bank' => 'बँक भेट',
        'shed' => 'शेड पाहणी',
        'farm' => 'शेती / युनिट पाहणी',
        'call' => 'कॉल',
        'meeting' => 'मीटिंग',
        'other' => 'इतर',
    ];
}

function project_can_manage(array $user): bool
{
    if (function_exists('auth_is_admin') && auth_is_admin($user)) {
        return true;
    }
    $role = (string) ($user['role_code'] ?? '');
    return in_array($role, ['MD', 'ED', 'CC', 'PD', 'FD', 'ADMIN'], true);
}

function project_can_edit_beneficiary(array $user): bool
{
    if (project_can_manage($user)) {
        return true;
    }
    $role = (string) ($user['role_code'] ?? '');
    return in_array($role, ['UGL'], true);
}

function project_next_code(PDO $pdo, string $prefix, string $table, string $col = 'code'): string
{
    $st = $pdo->query("SELECT COUNT(*) FROM {$table}");
    $n = (int) ($st ? $st->fetchColumn() : 0) + 1;
    return $prefix . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT);
}

/** @return list<array> */
function project_circles(PDO $pdo): array
{
    ensure_project_schema($pdo);
    return $pdo->query(
        "SELECT c.*,
                (SELECT COUNT(*) FROM gmuf_gramsanghs g WHERE g.circle_id = c.id AND g.status = 'active') AS gs_cnt,
                (SELECT COUNT(*) FROM gmuf_gramsangh_villages gv
                   JOIN gmuf_gramsanghs g2 ON g2.id = gv.gramsangh_id
                  WHERE g2.circle_id = c.id AND g2.status = 'active') AS village_cnt
         FROM gmuf_circles c
         WHERE c.status = 'active'
         ORDER BY c.id DESC"
    )->fetchAll() ?: [];
}

function project_circle_by_id(PDO $pdo, int $id): ?array
{
    ensure_project_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM gmuf_circles WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return list<array> */
function project_gramsanghs(PDO $pdo, ?int $circleId = null): array
{
    ensure_project_schema($pdo);
    if ($circleId) {
        $st = $pdo->prepare(
            "SELECT g.*, c.name AS circle_name, c.code AS circle_code,
                    (SELECT COUNT(*) FROM gmuf_gramsangh_villages gv WHERE gv.gramsangh_id = g.id) AS village_cnt
             FROM gmuf_gramsanghs g
             JOIN gmuf_circles c ON c.id = g.circle_id
             WHERE g.circle_id = ? AND g.status = 'active'
             ORDER BY g.id DESC"
        );
        $st->execute([$circleId]);
        return $st->fetchAll() ?: [];
    }
    return $pdo->query(
        "SELECT g.*, c.name AS circle_name, c.code AS circle_code,
                (SELECT COUNT(*) FROM gmuf_gramsangh_villages gv WHERE gv.gramsangh_id = g.id) AS village_cnt
         FROM gmuf_gramsanghs g
         JOIN gmuf_circles c ON c.id = g.circle_id
         WHERE g.status = 'active'
         ORDER BY g.id DESC"
    )->fetchAll() ?: [];
}

function project_gs_by_id(PDO $pdo, int $id): ?array
{
    ensure_project_schema($pdo);
    $st = $pdo->prepare(
        "SELECT g.*, c.name AS circle_name, c.code AS circle_code
         FROM gmuf_gramsanghs g
         JOIN gmuf_circles c ON c.id = g.circle_id
         WHERE g.id = ? LIMIT 1"
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

/** @return list<array{village_lgd:string,village_name:?string}> */
function project_gs_villages(PDO $pdo, int $gsId): array
{
    ensure_project_schema($pdo);
    $st = $pdo->prepare(
        'SELECT village_lgd, village_name FROM gmuf_gramsangh_villages WHERE gramsangh_id = ? ORDER BY village_name, village_lgd'
    );
    $st->execute([$gsId]);
    return $st->fetchAll() ?: [];
}

function project_gs_for_village(PDO $pdo, string $lgd): ?array
{
    ensure_project_schema($pdo);
    $st = $pdo->prepare(
        "SELECT g.*, c.name AS circle_name, c.id AS circle_id
         FROM gmuf_gramsangh_villages gv
         JOIN gmuf_gramsanghs g ON g.id = gv.gramsangh_id
         JOIN gmuf_circles c ON c.id = g.circle_id
         WHERE gv.village_lgd = ? AND g.status = 'active'
         LIMIT 1"
    );
    $st->execute([$lgd]);
    $row = $st->fetch();
    return $row ?: null;
}

/**
 * Village list for picker (search).
 * @return list<array>
 */
function project_search_villages(PDO $pdo, string $q, int $limit = 40): array
{
    $q = trim($q);
    $limit = max(5, min(80, $limit));
    if ($q === '') {
        return $pdo->query(
            "SELECT lgd_code, name_mr, taluka_name, vidhansabha
             FROM villages ORDER BY name_mr LIMIT {$limit}"
        )->fetchAll() ?: [];
    }
    $like = '%' . $q . '%';
    $st = $pdo->prepare(
        "SELECT lgd_code, name_mr, taluka_name, vidhansabha
         FROM villages
         WHERE name_mr LIKE ? OR lgd_code LIKE ? OR name_en LIKE ?
         ORDER BY name_mr
         LIMIT {$limit}"
    );
    $st->execute([$like, $like, $like]);
    return $st->fetchAll() ?: [];
}

function project_village_name(PDO $pdo, string $lgd): string
{
    $st = $pdo->prepare('SELECT name_mr FROM villages WHERE lgd_code = ? LIMIT 1');
    $st->execute([$lgd]);
    $n = $st->fetchColumn();
    return $n ? (string) $n : $lgd;
}

/** @return list<array> */
function project_people_in_village(PDO $pdo, string $lgd): array
{
    ensure_project_schema($pdo);
    $st = $pdo->prepare(
        "SELECT p.*, r.name_full AS role_full,
                partner.name AS partner_name
         FROM people p
         LEFT JOIN roles r ON r.code = p.role_code
         LEFT JOIN people partner ON partner.id = p.partner_id
         WHERE p.village_lgd = ? AND p.role_code <> 'ADMIN'
         ORDER BY
           FIELD(p.role_code, 'UGL','FARMER','US','FD','CC','PD','MD','ED'),
           p.name"
    );
    $st->execute([$lgd]);
    return $st->fetchAll() ?: [];
}

/** Summary counts for project home */
function project_summary(PDO $pdo): array
{
    ensure_project_schema($pdo);
    $circles = (int) $pdo->query("SELECT COUNT(*) FROM gmuf_circles WHERE status='active'")->fetchColumn();
    $gs = (int) $pdo->query("SELECT COUNT(*) FROM gmuf_gramsanghs WHERE status='active'")->fetchColumn();
    $villages = (int) $pdo->query('SELECT COUNT(*) FROM gmuf_gramsangh_villages')->fetchColumn();
    $ben = (int) $pdo->query(
        "SELECT COUNT(*) FROM people WHERE status='active' AND role_code IN ('US','FARMER','UGL')"
    )->fetchColumn();
    $bankPending = (int) $pdo->query(
        "SELECT COUNT(*) FROM people
         WHERE status='active' AND role_code IN ('US','FARMER','UGL')
           AND (bank_stage IS NULL OR bank_stage IN ('B1','B2','B3','B4'))"
    )->fetchColumn();
    return compact('circles', 'gs', 'villages', 'ben', 'bankPending');
}

function project_create_circle(PDO $pdo, array $user, string $name, ?string $vsCode, ?string $vsName): array
{
    ensure_project_schema($pdo);
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'सर्कल नाव आवश्यक'];
    }
    $code = project_next_code($pdo, 'CIR', 'gmuf_circles');
    $st = $pdo->prepare(
        'INSERT INTO gmuf_circles (code, name, vidhansabha_code, vidhansabha_name, created_by)
         VALUES (?,?,?,?,?)'
    );
    $st->execute([
        $code,
        $name,
        $vsCode !== null && $vsCode !== '' ? $vsCode : null,
        $vsName !== null && $vsName !== '' ? $vsName : null,
        (int) ($user['id'] ?? 0) ?: null,
    ]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'code' => $code];
}

/**
 * @param list<array{lgd:string,name?:string}> $villages max 5
 */
function project_create_gs(PDO $pdo, array $user, int $circleId, string $name, array $villages): array
{
    ensure_project_schema($pdo);
    $name = trim($name);
    if ($name === '') {
        return ['ok' => false, 'error' => 'ग्रामसंघ नाव आवश्यक'];
    }
    $circle = project_circle_by_id($pdo, $circleId);
    if (!$circle) {
        return ['ok' => false, 'error' => 'सर्कल सापडला नाही'];
    }
    $villages = array_values(array_filter($villages, static function ($v) {
        return is_array($v) && trim((string) ($v['lgd'] ?? '')) !== '';
    }));
    if (count($villages) < 1) {
        return ['ok' => false, 'error' => 'किमान 1 गाव निवडा'];
    }
    if (count($villages) > 5) {
        return ['ok' => false, 'error' => 'एका ग्रामसंघात जास्तीत जास्त 5 गावे'];
    }

    foreach ($villages as $v) {
        $lgd = trim((string) $v['lgd']);
        $exist = project_gs_for_village($pdo, $lgd);
        if ($exist) {
            return [
                'ok' => false,
                'error' => 'गाव आधीच ग्रामसंघात आहे: ' . ($exist['name'] ?? '') . ' (' . $lgd . ')',
            ];
        }
    }

    $code = project_next_code($pdo, 'GS', 'gmuf_gramsanghs');
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'INSERT INTO gmuf_gramsanghs (circle_id, code, name, created_by) VALUES (?,?,?,?)'
        );
        $st->execute([$circleId, $code, $name, (int) ($user['id'] ?? 0) ?: null]);
        $gsId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare(
            'INSERT INTO gmuf_gramsangh_villages (gramsangh_id, village_lgd, village_name) VALUES (?,?,?)'
        );
        foreach ($villages as $v) {
            $lgd = trim((string) $v['lgd']);
            $vname = trim((string) ($v['name'] ?? ''));
            if ($vname === '') {
                $vname = project_village_name($pdo, $lgd);
            }
            $ins->execute([$gsId, $lgd, $vname]);
        }
        $pdo->commit();
        return ['ok' => true, 'id' => $gsId, 'code' => $code];
    } catch (Throwable $e) {
        $pdo->rollBack();
        return ['ok' => false, 'error' => 'सेव्ह अयशस्वी: ' . $e->getMessage()];
    }
}

function project_add_beneficiary(PDO $pdo, array $user, array $data): array
{
    ensure_project_schema($pdo);
    if (!project_can_edit_beneficiary($user)) {
        return ['ok' => false, 'error' => 'परवानगी नाही'];
    }

    $name = trim((string) ($data['name'] ?? ''));
    $mobile = preg_replace('/\D+/', '', (string) ($data['mobile'] ?? ''));
    $role = strtoupper(trim((string) ($data['role_code'] ?? 'US')));
    $lgd = trim((string) ($data['village_lgd'] ?? ''));
    $vname = trim((string) ($data['village_name'] ?? ''));
    $biz = trim((string) ($data['biz_code'] ?? ''));
    $gender = trim((string) ($data['gender'] ?? ''));
    $bank = trim((string) ($data['bank_stage'] ?? 'B1'));
    $shed = trim((string) ($data['shed_status'] ?? ''));
    $partnerId = (int) ($data['partner_id'] ?? 0);

    if ($name === '' || $lgd === '') {
        return ['ok' => false, 'error' => 'नाव व गाव आवश्यक'];
    }
    if (!in_array($role, ['US', 'FARMER', 'UGL'], true)) {
        return ['ok' => false, 'error' => 'पद: US / FARMER / UGL'];
    }
    if ($mobile !== '' && (strlen($mobile) < 10 || strlen($mobile) > 12)) {
        return ['ok' => false, 'error' => 'मोबाइल 10 अंक'];
    }
    if ($bank !== '' && !isset(project_bank_stages()[$bank])) {
        $bank = 'B1';
    }
    if ($shed !== '' && !isset(project_shed_stages()[$shed])) {
        $shed = '';
    }
    if ($vname === '') {
        $vname = project_village_name($pdo, $lgd);
    }
    if ($biz !== '' && !in_array($biz, biz_codes($pdo), true)) {
        $biz = '';
    }

    if ($mobile !== '') {
        $dup = $pdo->prepare("SELECT id FROM people WHERE mobile = ? AND status = 'active' LIMIT 1");
        $dup->execute([$mobile]);
        if ($dup->fetch()) {
            return ['ok' => false, 'error' => 'हा मोबाइल आधी नोंद आहे'];
        }
    }

    $uid = (int) ($user['id'] ?? 0);
    $isManager = project_can_manage($user);
    $approval = $isManager ? 'approved' : 'proposed';
    $approvedBy = $isManager ? $uid : null;
    $approvedAt = $isManager ? date('Y-m-d H:i:s') : null;

    $st = $pdo->prepare(
        "INSERT INTO people
          (role_code, name, mobile, gender, biz_code, village_lgd, village_name,
           status, bank_stage, shed_status, partner_id,
           approval_status, proposed_by, approved_by, approved_at)
         VALUES (?,?,?,?,?,?,?,'active',?,?,?,?,?,?,?)"
    );
    $st->execute([
        $role,
        $name,
        $mobile !== '' ? $mobile : null,
        $gender !== '' ? $gender : null,
        $biz !== '' ? $biz : null,
        $lgd,
        $vname,
        $bank !== '' ? $bank : null,
        $shed !== '' ? $shed : null,
        $partnerId > 0 ? $partnerId : null,
        $approval,
        $uid ?: null,
        $approvedBy,
        $approvedAt,
    ]);

    return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'approval_status' => $approval];
}

function project_update_person_stages(PDO $pdo, array $user, int $personId, ?string $bank, ?string $shed): array
{
    ensure_project_schema($pdo);
    if (!project_can_edit_beneficiary($user)) {
        return ['ok' => false, 'error' => 'परवानगी नाही'];
    }
    $st = $pdo->prepare('SELECT id FROM people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    if (!$st->fetch()) {
        return ['ok' => false, 'error' => 'व्यक्ती सापडली नाही'];
    }
    if ($bank !== null && $bank !== '' && !isset(project_bank_stages()[$bank])) {
        return ['ok' => false, 'error' => 'अवैध बैंक स्थिती'];
    }
    if ($shed !== null && $shed !== '' && !isset(project_shed_stages()[$shed])) {
        return ['ok' => false, 'error' => 'अवैध शेड स्थिती'];
    }
    $pdo->prepare('UPDATE people SET bank_stage = ?, shed_status = ? WHERE id = ?')->execute([
        $bank !== null && $bank !== '' ? $bank : null,
        $shed !== null && $shed !== '' ? $shed : null,
        $personId,
    ]);
    return ['ok' => true];
}

function project_set_approval(PDO $pdo, array $user, int $personId, string $decision): array
{
    ensure_project_schema($pdo);
    if (!project_can_manage($user)) {
        return ['ok' => false, 'error' => 'मंजुरी फक्त वरिष्ठ / Admin'];
    }
    if (!in_array($decision, ['approved', 'rejected', 'proposed'], true)) {
        return ['ok' => false, 'error' => 'अवैध निर्णय'];
    }
    $st = $pdo->prepare('SELECT id FROM people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    if (!$st->fetch()) {
        return ['ok' => false, 'error' => 'व्यक्ती सापडली नाही'];
    }
    $uid = (int) ($user['id'] ?? 0);
    if ($decision === 'approved') {
        $pdo->prepare(
            "UPDATE people SET approval_status='approved', approved_by=?, approved_at=NOW() WHERE id=?"
        )->execute([$uid ?: null, $personId]);
    } elseif ($decision === 'rejected') {
        $pdo->prepare(
            "UPDATE people SET approval_status='rejected', approved_by=?, approved_at=NOW() WHERE id=?"
        )->execute([$uid ?: null, $personId]);
    } else {
        $pdo->prepare(
            "UPDATE people SET approval_status='proposed', approved_by=NULL, approved_at=NULL WHERE id=?"
        )->execute([$personId]);
    }
    return ['ok' => true];
}

/**
 * @return array{rows:list<array>,total:int}
 */
function project_approvals_list(PDO $pdo, string $filter = 'proposed', int $limit = 20, int $offset = 0): array
{
    ensure_project_schema($pdo);
    $limit = max(1, min(5000, $limit));
    $offset = max(0, $offset);
    $where = "p.role_code IN ('US','FARMER','UGL','FD','CC','PD','ED','MD') AND p.status='active'";
    $params = [];
    if ($filter !== '' && $filter !== 'all') {
        $where .= ' AND p.approval_status = ?';
        $params[] = $filter;
    }
    $cst = $pdo->prepare("SELECT COUNT(*) FROM people p WHERE {$where}");
    $cst->execute($params);
    $total = (int) $cst->fetchColumn();

    $sql = "SELECT p.*, r.name_full AS role_full,
                   prop.name AS proposer_name
            FROM people p
            LEFT JOIN roles r ON r.code = p.role_code
            LEFT JOIN people prop ON prop.id = p.proposed_by
            WHERE {$where}
            ORDER BY
              FIELD(p.approval_status,'proposed','approved','rejected'),
              p.id DESC
            LIMIT {$limit} OFFSET {$offset}";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return ['rows' => $st->fetchAll() ?: [], 'total' => $total];
}

function project_approval_counts(PDO $pdo): array
{
    ensure_project_schema($pdo);
    $rows = $pdo->query(
        "SELECT approval_status, COUNT(*) AS cnt
         FROM people
         WHERE status='active' AND role_code <> 'ADMIN'
         GROUP BY approval_status"
    )->fetchAll() ?: [];
    $out = ['proposed' => 0, 'approved' => 0, 'rejected' => 0];
    foreach ($rows as $r) {
        $k = (string) ($r['approval_status'] ?? 'approved');
        if (!isset($out[$k])) {
            $out[$k] = 0;
        }
        $out[$k] += (int) $r['cnt'];
    }
    return $out;
}

/**
 * Bank board rows + stage counts.
 * @return array{counts:array<string,int>,rows:list<array>,total:int}
 */
function project_bank_board(PDO $pdo, ?string $stage = null, string $q = '', int $limit = 20, int $offset = 0): array
{
    ensure_project_schema($pdo);
    $limit = max(1, min(5000, $limit));
    $offset = max(0, $offset);
    $counts = [];
    foreach (array_keys(project_bank_stages()) as $code) {
        $counts[$code] = 0;
    }
    $counts[''] = 0;
    $agg = $pdo->query(
        "SELECT COALESCE(bank_stage,'') AS bank_stage, COUNT(*) AS cnt
         FROM people
         WHERE status='active' AND role_code IN ('US','FARMER','UGL','FD')
           AND COALESCE(approval_status,'approved') = 'approved'
         GROUP BY COALESCE(bank_stage,'')"
    )->fetchAll() ?: [];
    foreach ($agg as $a) {
        $k = (string) $a['bank_stage'];
        $counts[$k] = (int) $a['cnt'];
    }

    $where = [
        "p.status='active'",
        "p.role_code IN ('US','FARMER','UGL','FD')",
        "COALESCE(p.approval_status,'approved') = 'approved'",
    ];
    $params = [];
    if ($stage !== null && $stage !== '' && $stage !== 'all') {
        if ($stage === 'none') {
            $where[] = '(p.bank_stage IS NULL OR p.bank_stage = \'\')';
        } else {
            $where[] = 'p.bank_stage = ?';
            $params[] = $stage;
        }
    }
    $q = trim($q);
    if ($q !== '') {
        $where[] = '(p.name LIKE ? OR p.mobile LIKE ? OR p.village_name LIKE ? OR p.village_lgd LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }
    $whereSql = implode(' AND ', $where);
    $cst = $pdo->prepare("SELECT COUNT(*) FROM people p WHERE {$whereSql}");
    $cst->execute($params);
    $total = (int) $cst->fetchColumn();

    $sql = 'SELECT p.id, p.name, p.mobile, p.role_code, p.biz_code, p.village_lgd, p.village_name,
                   p.bank_stage, p.shed_status, r.name_full AS role_full
            FROM people p
            LEFT JOIN roles r ON r.code = p.role_code
            WHERE ' . $whereSql . '
            ORDER BY FIELD(p.bank_stage,\'B1\',\'B2\',\'B3\',\'B4\',\'B5\',\'B6\',\'B7\',\'B8\',\'B9\'), p.name
            LIMIT ' . $limit . ' OFFSET ' . $offset;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return ['counts' => $counts, 'rows' => $st->fetchAll() ?: [], 'total' => $total];
}

function project_save_daily_report(PDO $pdo, array $user, array $data): array
{
    ensure_project_schema($pdo);
    $personId = (int) ($data['person_id'] ?? 0);
    $date = trim((string) ($data['report_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'error' => 'तारीख चुकीची'];
    }
    if ($personId < 1) {
        return ['ok' => false, 'error' => 'व्यक्ती निवडा'];
    }

    $st = $pdo->prepare('SELECT * FROM people WHERE id = ? LIMIT 1');
    $st->execute([$personId]);
    $person = $st->fetch();
    if (!$person) {
        return ['ok' => false, 'error' => 'व्यक्ती सापडली नाही'];
    }

    $role = (string) ($user['role_code'] ?? '');
    $uid = (int) ($user['id'] ?? 0);
    $allowed = project_can_manage($user)
        || $uid === $personId
        || in_array($role, ['UGL', 'FARMER', 'US', 'FD'], true);
    if (!$allowed) {
        return ['ok' => false, 'error' => 'परवानगी नाही'];
    }

    $animals = (int) ($data['animals'] ?? 0);
    $births = (int) ($data['births'] ?? 0);
    $deaths = (int) ($data['deaths'] ?? 0);
    $sick = (int) ($data['sick'] ?? 0);
    $feed = $data['feed_kg'] !== '' && $data['feed_kg'] !== null ? (float) $data['feed_kg'] : null;
    $milk = $data['milk_liters'] !== '' && $data['milk_liters'] !== null ? (float) $data['milk_liters'] : null;
    $eggs = $data['eggs_count'] !== '' && $data['eggs_count'] !== null ? (int) $data['eggs_count'] : null;
    $biz = trim((string) ($data['biz_code'] ?? ($person['biz_code'] ?? '')));
    $photo = trim((string) ($data['photo_path'] ?? ''));

    $sql = "INSERT INTO gmuf_daily_reports
              (report_date, person_id, village_lgd, village_name, biz_code,
               animals, births, deaths, sick, death_reason, feed_kg, medicine_note,
               milk_liters, eggs_count, photo_path, remark, created_by)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
              village_lgd=VALUES(village_lgd),
              village_name=VALUES(village_name),
              biz_code=VALUES(biz_code),
              animals=VALUES(animals),
              births=VALUES(births),
              deaths=VALUES(deaths),
              sick=VALUES(sick),
              death_reason=VALUES(death_reason),
              feed_kg=VALUES(feed_kg),
              medicine_note=VALUES(medicine_note),
              milk_liters=VALUES(milk_liters),
              eggs_count=VALUES(eggs_count),
              photo_path=IF(VALUES(photo_path)='', photo_path, VALUES(photo_path)),
              remark=VALUES(remark),
              created_by=VALUES(created_by)";
    $pdo->prepare($sql)->execute([
        $date,
        $personId,
        (string) ($person['village_lgd'] ?? ''),
        (string) ($person['village_name'] ?? ''),
        $biz !== '' ? $biz : null,
        $animals,
        $births,
        $deaths,
        $sick,
        trim((string) ($data['death_reason'] ?? '')) ?: null,
        $feed,
        trim((string) ($data['medicine_note'] ?? '')) ?: null,
        $milk,
        $eggs,
        $photo !== '' ? $photo : '',
        trim((string) ($data['remark'] ?? '')) ?: null,
        $uid ?: null,
    ]);

    $idSt = $pdo->prepare('SELECT id FROM gmuf_daily_reports WHERE person_id=? AND report_date=? LIMIT 1');
    $idSt->execute([$personId, $date]);
    return ['ok' => true, 'id' => (int) $idSt->fetchColumn()];
}

/**
 * @return array{rows:list<array>,total:int}
 */
function project_daily_list(PDO $pdo, string $from, string $to, ?string $villageLgd = null, int $limit = 20, int $offset = 0): array
{
    ensure_project_schema($pdo);
    $limit = max(1, min(5000, $limit));
    $offset = max(0, $offset);
    $where = ['d.report_date BETWEEN ? AND ?'];
    $params = [$from, $to];
    if ($villageLgd) {
        $where[] = 'd.village_lgd = ?';
        $params[] = $villageLgd;
    }
    $whereSql = implode(' AND ', $where);
    $cst = $pdo->prepare('SELECT COUNT(*) FROM gmuf_daily_reports d WHERE ' . $whereSql);
    $cst->execute($params);
    $total = (int) $cst->fetchColumn();

    $sql = 'SELECT d.*, p.name AS person_name, p.role_code
            FROM gmuf_daily_reports d
            JOIN people p ON p.id = d.person_id
            WHERE ' . $whereSql . '
            ORDER BY d.report_date DESC, d.id DESC
            LIMIT ' . $limit . ' OFFSET ' . $offset;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return ['rows' => $st->fetchAll() ?: [], 'total' => $total];
}

function project_save_diary(PDO $pdo, array $user, array $data): array
{
    ensure_project_schema($pdo);
    $uid = (int) ($user['id'] ?? 0);
    if ($uid < 1) {
        return ['ok' => false, 'error' => 'लॉगिन आवश्यक'];
    }
    $type = trim((string) ($data['visit_type'] ?? 'other'));
    if (!isset(project_diary_types()[$type])) {
        $type = 'other';
    }
    $title = trim((string) ($data['title'] ?? ''));
    $date = trim((string) ($data['visit_date'] ?? date('Y-m-d')));
    if ($title === '') {
        $title = project_diary_types()[$type];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return ['ok' => false, 'error' => 'तारीख चुकीची'];
    }
    $lgd = trim((string) ($data['village_lgd'] ?? ''));
    $vname = trim((string) ($data['village_name'] ?? ''));
    if ($lgd !== '' && $vname === '') {
        $vname = project_village_name($pdo, $lgd);
    }
    $follow = trim((string) ($data['follow_up_date'] ?? ''));
    if ($follow !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $follow)) {
        $follow = '';
    }
    $personId = (int) ($data['person_id'] ?? 0);
    $photo = trim((string) ($data['photo_path'] ?? ''));

    $pdo->prepare(
        "INSERT INTO gmuf_diary_visits
          (visit_date, visit_type, title, person_id, village_lgd, village_name,
           note, photo_path, follow_up_date, status, created_by)
         VALUES (?,?,?,?,?,?,?,?,?,'open',?)"
    )->execute([
        $date,
        $type,
        $title,
        $personId > 0 ? $personId : null,
        $lgd !== '' ? $lgd : null,
        $vname !== '' ? $vname : null,
        trim((string) ($data['note'] ?? '')) ?: null,
        $photo !== '' ? $photo : null,
        $follow !== '' ? $follow : null,
        $uid,
    ]);
    return ['ok' => true, 'id' => (int) $pdo->lastInsertId()];
}

function project_diary_set_status(PDO $pdo, array $user, int $id, string $status): array
{
    ensure_project_schema($pdo);
    if (!in_array($status, ['open', 'done'], true)) {
        return ['ok' => false, 'error' => 'अवैध स्थिती'];
    }
    $st = $pdo->prepare('SELECT * FROM gmuf_diary_visits WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'नोंद सापडली नाही'];
    }
    $uid = (int) ($user['id'] ?? 0);
    if ((int) $row['created_by'] !== $uid && !project_can_manage($user)) {
        return ['ok' => false, 'error' => 'परवानगी नाही'];
    }
    $pdo->prepare('UPDATE gmuf_diary_visits SET status = ? WHERE id = ?')->execute([$status, $id]);
    return ['ok' => true];
}

/**
 * @return array{rows:list<array>,total:int}
 */
function project_diary_list(PDO $pdo, array $user, string $filter = 'mine', int $limit = 20, int $offset = 0): array
{
    ensure_project_schema($pdo);
    $limit = max(1, min(5000, $limit));
    $offset = max(0, $offset);
    $uid = (int) ($user['id'] ?? 0);
    if ($filter === 'all' && project_can_manage($user)) {
        $total = (int) $pdo->query('SELECT COUNT(*) FROM gmuf_diary_visits')->fetchColumn();
        $sql = "SELECT d.*, p.name AS creator_name
                FROM gmuf_diary_visits d
                LEFT JOIN people p ON p.id = d.created_by
                ORDER BY d.visit_date DESC, d.id DESC
                LIMIT {$limit} OFFSET {$offset}";
        return ['rows' => $pdo->query($sql)->fetchAll() ?: [], 'total' => $total];
    }
    $cst = $pdo->prepare('SELECT COUNT(*) FROM gmuf_diary_visits WHERE created_by = ?');
    $cst->execute([$uid]);
    $total = (int) $cst->fetchColumn();
    $st = $pdo->prepare(
        "SELECT d.*, p.name AS creator_name
         FROM gmuf_diary_visits d
         LEFT JOIN people p ON p.id = d.created_by
         WHERE d.created_by = ?
         ORDER BY d.visit_date DESC, d.id DESC
         LIMIT {$limit} OFFSET {$offset}"
    );
    $st->execute([$uid]);
    return ['rows' => $st->fetchAll() ?: [], 'total' => $total];
}

/** People options for daily report (self + village farmers/US/UGL in scope) */
function project_daily_person_options(PDO $pdo, array $user): array
{
    ensure_project_schema($pdo);
    $uid = (int) ($user['id'] ?? 0);
    if (project_can_manage($user) || auth_is_admin($user)) {
        return $pdo->query(
            "SELECT id, name, role_code, village_name, village_lgd, biz_code
             FROM people
             WHERE status='active' AND role_code IN ('FARMER','US','UGL')
               AND COALESCE(approval_status,'approved')='approved'
             ORDER BY name LIMIT 400"
        )->fetchAll() ?: [];
    }
    $lgd = (string) ($user['village_lgd'] ?? '');
    $st = $pdo->prepare(
        "SELECT id, name, role_code, village_name, village_lgd, biz_code
         FROM people
         WHERE status='active' AND role_code IN ('FARMER','US','UGL')
           AND COALESCE(approval_status,'approved')='approved'
           AND (id = ? OR village_lgd = ?)
         ORDER BY name LIMIT 200"
    );
    $st->execute([$uid, $lgd]);
    return $st->fetchAll() ?: [];
}

