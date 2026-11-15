<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/roles.php';
require_once __DIR__ . '/../includes/biz.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $user = auth_require_api();
    $pdo = db();
    ensure_people_schema($pdo);
    $viewerRole = (string) ($user['role_code'] ?? '');
    $isAdmin = auth_is_admin($user);

    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';
        if ($action === 'roles') {
            $roles = array_values(array_filter(array_map(static function ($r) use ($viewerRole, $isAdmin) {
                $code = (string) ($r['code'] ?? '');
                if ($code === 'ADMIN') {
                    return null;
                }
                if (!$isAdmin && !can_assign_to($viewerRole, $code) && $code !== $viewerRole) {
                    return null;
                }
                $r['label'] = role_dropdown_label($r);
                return $r;
            }, role_list())));
            echo json_encode([
                'ok' => true,
                'roles' => $roles,
                'biz' => biz_list(),
                'children_map' => role_children_map(),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $village = trim((string) ($_GET['village'] ?? ''));
        $role = trim((string) ($_GET['role'] ?? ''));
        if ($village === '') {
            echo json_encode(['ok' => true, 'items' => [], 'count' => 0], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $sql = "SELECT p.id, p.role_code, r.name_mr AS role_name, r.name_full AS role_full,
                       p.name, p.mobile, p.gender, p.biz_code,
                       p.village_lgd, p.village_name, p.status, p.created_at
                FROM people p
                LEFT JOIN roles r ON r.code = p.role_code
                WHERE p.village_lgd = :v AND p.status = 'active'";
        $params = ['v' => $village];
        if ($role !== '') {
            $sql .= " AND p.role_code = :role";
            $params['role'] = $role;
        }
        $sql .= " ORDER BY r.sort_order, p.name";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $items = $st->fetchAll();

        // Scope: non-admin only sees self + assignable / visible roles
        if (!$isAdmin) {
            $items = array_values(array_filter($items, static function ($row) use ($viewerRole, $user) {
                $code = (string) ($row['role_code'] ?? '');
                if ((int) ($row['id'] ?? 0) === (int) ($user['id'] ?? 0)) {
                    return true;
                }
                return can_see_role($viewerRole, $code);
            }));
        }

        // Always also return all village users (names) for “already created” list
        $all = $items;
        if ($role !== '') {
            $stAll = $pdo->prepare(
                "SELECT p.id, p.role_code, r.name_full AS role_full, p.name, p.mobile, p.biz_code
                 FROM people p
                 LEFT JOIN roles r ON r.code = p.role_code
                 WHERE p.village_lgd = :v AND p.status = 'active'
                 ORDER BY r.sort_order, p.name"
            );
            $stAll->execute(['v' => $village]);
            $all = $stAll->fetchAll();
            if (!$isAdmin) {
                $all = array_values(array_filter($all, static function ($row) use ($viewerRole, $user) {
                    $code = (string) ($row['role_code'] ?? '');
                    if ((int) ($row['id'] ?? 0) === (int) ($user['id'] ?? 0)) {
                        return true;
                    }
                    return can_see_role($viewerRole, $code);
                }));
            }
        }

        echo json_encode([
            'ok' => true,
            'items' => $items,
            'all_village' => $all,
            'count' => count($items),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = $_POST;
        }
        csrf_require(is_array($data) ? $data : null);

        $role = trim((string) ($data['role_code'] ?? ''));
        if ($role === 'ADMIN') {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'ADMIN user येथे जोडता येत नाही'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $name = trim((string) ($data['name'] ?? ''));
        $mobile = preg_replace('/\D+/', '', (string) ($data['mobile'] ?? ''));
        $gender = trim((string) ($data['gender'] ?? ''));
        $biz = trim((string) ($data['biz_code'] ?? ''));
        $village = trim((string) ($data['village_lgd'] ?? ''));
        $villageName = trim((string) ($data['village_name'] ?? ''));

        if (!in_array($role, role_codes(), true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Invalid role'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!$isAdmin && !can_assign_to($viewerRole, $role)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'या पदाचा user तुम्ही जोडू शकत नाही'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // व्यवसाय श्रेणी — स्वतंत्र master, पद dependency नाही (optional)
        if ($biz !== '' && !in_array($biz, biz_codes(), true)) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'अवैध व्यवसाय श्रेणी'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($name === '' || $village === '') {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'नाव आणि गाव आवश्यक'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (strlen($mobile) !== 10) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'मोबाईल ठीक 10 अंकी असावा'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $dup = $pdo->prepare("SELECT id FROM people WHERE mobile = ? AND status = 'active' LIMIT 1");
        $dup->execute([$mobile]);
        if ($dup->fetch()) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'हा मोबाईल आधीच नोंदलेला आहे'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        require_once __DIR__ . '/../includes/tasks.php';
        ensure_tasks_schema($pdo);

        $st = $pdo->prepare(
            "INSERT INTO people
              (role_code, name, mobile, gender, biz_code, village_lgd, village_name,
               region_code, loksabha_code, district_code, vidhansabha_code,
               taluka_code, panchayat_samiti_code, zp_circle_id, gram_panchayat_code, status)
             VALUES
              (:role, :name, :mobile, :gender, :biz, :vlgd, :vname,
               :region, :loksabha, :district, :vidhansabha,
               :taluka, :ps, :circle, :gp, 'active')"
        );
        $st->execute([
            'role' => $role,
            'name' => $name,
            'mobile' => $mobile,
            'gender' => $gender !== '' ? $gender : null,
            'biz' => $biz !== '' ? $biz : null,
            'vlgd' => $village,
            'vname' => $villageName !== '' ? $villageName : null,
            'region' => trim((string) ($data['region_code'] ?? '')) ?: null,
            'loksabha' => trim((string) ($data['loksabha_code'] ?? '')) ?: null,
            'district' => trim((string) ($data['district_code'] ?? '')) ?: null,
            'vidhansabha' => trim((string) ($data['vidhansabha_code'] ?? '')) ?: null,
            'taluka' => trim((string) ($data['taluka_code'] ?? '')) ?: null,
            'ps' => trim((string) ($data['panchayat_samiti_code'] ?? '')) ?: null,
            'circle' => trim((string) ($data['zp_circle_id'] ?? '')) ?: null,
            'gp' => trim((string) ($data['gram_panchayat_code'] ?? '')) ?: null,
        ]);

        echo json_encode([
            'ok' => true,
            'id' => (int) $pdo->lastInsertId(),
            'message' => 'User save झाला',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => app_api_error_message($ex)], JSON_UNESCAPED_UNICODE);
}
