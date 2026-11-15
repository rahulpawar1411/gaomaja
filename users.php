<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/filter_drawer.php';
require_once __DIR__ . '/includes/paging.php';
$user = auth_require();
ensure_people_schema(db());
ensure_tasks_schema(db());
ensure_biz_schema(db());
$pdo = db();
$isAdmin = auth_is_admin($user);

$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? ''));
$bizFilter = trim((string) ($_GET['biz'] ?? ''));
$regionFilter = trim((string) ($_GET['region'] ?? ''));
$districtFilter = trim((string) ($_GET['district'] ?? ''));
$villageFilter = trim((string) ($_GET['village'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? 'active'));
if (!in_array($statusFilter, ['', 'active', 'inactive', 'all'], true)) {
    $statusFilter = 'active';
}
if ($statusFilter === 'all') {
    $statusFilter = '';
}
[$page, $perPage] = page_request(20);
$doExport = trim((string) ($_GET['export'] ?? '')) === 'csv';

$taskSelect = "
                (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id) AS total_tasks,
                (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id AND t.status = 'done') AS done_tasks,
                (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id AND t.status <> 'done') AS pending_tasks,
                (SELECT COUNT(DISTINCT u.task_id) FROM task_updates u WHERE u.user_id = p.id AND u.work_date = CURDATE()) AS today_work,
                (SELECT COUNT(*) FROM tasks t WHERE t.assignee_id = p.id AND t.status = 'done' AND DATE(t.updated_at) = CURDATE()) AS today_done";

$where = ['1=1'];
$params = [];

if (!$isAdmin) {
    $kids = role_children_map()[$user['role_code']] ?? [];
    $parts = ['p.id = ?'];
    $params[] = (int) $user['id'];
    if ($kids) {
        $ph = implode(',', array_fill(0, count($kids), '?'));
        $parts[] = "p.role_code IN ({$ph})";
        $params = array_merge($params, $kids);
    }
    $where[] = '(' . implode(' OR ', $parts) . ')';
}

if ($statusFilter !== '') {
    $where[] = 'p.status = ?';
    $params[] = $statusFilter;
}
if ($roleFilter !== '') {
    $where[] = 'p.role_code = ?';
    $params[] = $roleFilter;
}
if ($bizFilter !== '') {
    $where[] = 'p.biz_code = ?';
    $params[] = $bizFilter;
}
if ($regionFilter !== '') {
    $where[] = 'p.region_code = ?';
    $params[] = $regionFilter;
}
if ($districtFilter !== '') {
    $where[] = 'p.district_code = ?';
    $params[] = $districtFilter;
}
if ($villageFilter !== '') {
    $where[] = '(p.village_lgd = ? OR p.village_name LIKE ?)';
    $params[] = $villageFilter;
    $params[] = '%' . $villageFilter . '%';
}
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.mobile LIKE ? OR p.village_name LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = implode(' AND ', $where);
$countSt = $pdo->prepare("SELECT COUNT(*) FROM people p WHERE {$whereSql}");
$countSt->execute($params);
$total = (int) $countSt->fetchColumn();
if ($doExport) {
    $page = 1;
    $pages = 1;
    $offset = 0;
    $fetchLimit = min(5000, max($total, 1));
} else {
    $meta = page_meta($total, $page, $perPage);
    $page = $meta['page'];
    $pages = $meta['pages'];
    $offset = $meta['offset'];
    $fetchLimit = $perPage;
}

$sql = "SELECT p.*, r.name_full AS role_full, r.sort_order,
               s.name AS senior_name, s.role_code AS senior_role,
               {$taskSelect}
        FROM people p
        LEFT JOIN roles r ON r.code = p.role_code
        LEFT JOIN people s ON s.id = p.reporting_senior_id
        WHERE {$whereSql}
        ORDER BY
          CASE WHEN p.role_code = 'ADMIN' THEN 0 ELSE 1 END,
          CASE WHEN p.id = " . (int) $user['id'] . " THEN 0 ELSE 1 END,
          COALESCE(r.sort_order, 999),
          p.name
        LIMIT {$fetchLimit} OFFSET {$offset}";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$bizList = biz_list($pdo);
$bizMap = [];
foreach ($bizList as $b) {
    $bizMap[$b['code']] = $b['name_mr'];
}

// Filter option lists from visible scope (ignore current status/biz/role filters for options breadth)
$optWhere = ['1=1'];
$optParams = [];
if (!$isAdmin) {
    $kids = role_children_map()[$user['role_code']] ?? [];
    $parts = ['p.id = ?'];
    $optParams[] = (int) $user['id'];
    if ($kids) {
        $ph = implode(',', array_fill(0, count($kids), '?'));
        $parts[] = "p.role_code IN ({$ph})";
        $optParams = array_merge($optParams, $kids);
    }
    $optWhere[] = '(' . implode(' OR ', $parts) . ')';
}
$optSql = implode(' AND ', $optWhere);

$regions = $pdo->prepare(
    "SELECT DISTINCT p.region_code AS code, COALESCE(reg.name_mr, p.region_code) AS name
     FROM people p
     LEFT JOIN regions reg ON CAST(reg.region_code AS CHAR) = CAST(p.region_code AS CHAR)
     WHERE {$optSql} AND p.region_code IS NOT NULL AND p.region_code <> ''
     ORDER BY name"
);
$regions->execute($optParams);
$regionOpts = $regions->fetchAll();

$districts = $pdo->prepare(
    "SELECT DISTINCT p.district_code AS code, COALESCE(d.name_mr, p.district_code) AS name
     FROM people p
     LEFT JOIN districts d ON CAST(d.lgd_code AS CHAR) = CAST(p.district_code AS CHAR)
     WHERE {$optSql} AND p.district_code IS NOT NULL AND p.district_code <> ''
     ORDER BY name"
);
$districts->execute($optParams);
$districtOpts = $districts->fetchAll();

$villages = $pdo->prepare(
    "SELECT DISTINCT p.village_lgd AS code, COALESCE(NULLIF(p.village_name,''), p.village_lgd) AS name
     FROM people p
     WHERE {$optSql} AND p.village_lgd IS NOT NULL AND p.village_lgd <> '' AND p.village_lgd <> '0'
     ORDER BY name
     LIMIT 400"
);
$villages->execute($optParams);
$villageOpts = $villages->fetchAll();

$allRoles = role_list();

$usersQuery = [
    'q' => $q,
    'status' => $statusFilter === '' ? 'all' : $statusFilter,
    'role' => $roleFilter,
    'biz' => $bizFilter,
    'region' => $regionFilter,
    'district' => $districtFilter,
    'village' => $villageFilter,
    'per_page' => $perPage,
];

if ($doExport) {
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            $r['id'],
            $r['name'],
            format_mobile($r['mobile'] ?? null, ''),
            $r['role_full'] ?? $r['role_code'],
            $r['biz_code'] ?? '',
            $r['village_name'] ?? $r['village_lgd'] ?? '',
            $r['senior_name'] ?? '',
            $r['done_tasks'] ?? 0,
            $r['pending_tasks'] ?? 0,
            $r['total_tasks'] ?? 0,
            $r['status'] ?? '',
        ];
    }
    csv_download('gaomaja_users_' . date('Ymd_His') . '.csv', [
        'ID', 'नाव', 'मोबाईल', 'पद', 'व्यवसाय', 'गाव', 'वरिष्ठ', 'पूर्ण', 'बाकी', 'एकूण', 'स्थिती',
    ], $out);
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>User list — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $me = $user; $pageTitle = 'Users'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <?php
      $usersFilterActive = filter_active_count([
          'q' => $q,
          'status' => $statusFilter === '' ? 'all' : $statusFilter,
          'role' => $roleFilter,
          'biz' => $bizFilter,
          'region' => $regionFilter,
          'district' => $districtFilter,
          'village' => $villageFilter,
      ], [
          'q' => '',
          'status' => 'active',
          'role' => '',
          'biz' => '',
          'region' => '',
          'district' => '',
          'village' => '',
      ]);
    ?>
    <div class="page-hero">
      <h1>Users<?= $isAdmin ? ' · Admin' : '' ?> <span class="pill"><?= (int) $total ?></span></h1>
      <p class="muted"><?= $isAdmin ? 'सर्व users' : 'स्वतः + खालील पद' ?> · 20 / पृष्ठ · Profile / Edit / Task</p>
    </div>
    <div class="toolbar-row">
      <div class="ux-actions" style="margin:0;width:auto;flex:1">
        <a class="btn" href="location.php">+ User जोडा</a>
      </div>
      <?php filter_toolbar('fdUsers', $usersFilterActive, 'users.php'); ?>
    </div>

    <?php filter_drawer_begin('fdUsers', 'Users फिल्टर'); ?>
    <form method="get" class="filter-drawer-form">
      <div class="filter-drawer-fields">
        <div class="field">
          <label for="q">शोध</label>
          <input type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="नाव / मोबाईल / गाव">
        </div>
        <div class="field">
          <label for="status">स्थिती</label>
          <select id="status" name="status">
            <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            <option value="all" <?= $statusFilter === '' ? 'selected' : '' ?>>सर्व</option>
          </select>
        </div>
        <div class="field">
          <label for="role">पद</label>
          <select id="role" name="role">
            <option value="">-- सर्व --</option>
            <?php foreach ($allRoles as $r): ?>
              <option value="<?= e($r['code']) ?>" <?= $roleFilter === $r['code'] ? 'selected' : '' ?>>
                <?= e($r['name_full'] ?? $r['code']) ?>
              </option>
            <?php endforeach; ?>
            <?php if ($isAdmin): ?>
              <option value="ADMIN" <?= $roleFilter === 'ADMIN' ? 'selected' : '' ?>>ADMIN</option>
            <?php endif; ?>
          </select>
        </div>
        <div class="field">
          <label for="biz">व्यवसाय</label>
          <select id="biz" name="biz">
            <option value="">-- सर्व --</option>
            <?php foreach ($bizList as $b): ?>
              <option value="<?= e($b['code']) ?>" <?= $bizFilter === $b['code'] ? 'selected' : '' ?>>
                <?= e($b['name_mr']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="region">रिजन</label>
          <select id="region" name="region">
            <option value="">-- सर्व --</option>
            <?php foreach ($regionOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $regionFilter === $o['code'] ? 'selected' : '' ?>>
                <?= e($o['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="district">जिल्हा</label>
          <select id="district" name="district">
            <option value="">-- सर्व --</option>
            <?php foreach ($districtOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $districtFilter === $o['code'] ? 'selected' : '' ?>>
                <?= e($o['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="village">गाव</label>
          <select id="village" name="village">
            <option value="">-- सर्व --</option>
            <?php foreach ($villageOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $villageFilter === $o['code'] ? 'selected' : '' ?>>
                <?= e($o['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="filter-drawer-actions">
        <button class="btn" type="submit">लागू करा</button>
        <a class="btn secondary" href="users.php">Reset</a>
      </div>
    </form>
    <?php filter_drawer_end(); ?>

    <?php if (!$rows): ?>
      <div class="alert ok">
        <p>User सापडले नाहीत. <a href="location.php">Location → user जोडा</a></p>
      </div>
    <?php else: ?>
      <?php
        render_list_bar(
            page_range_label($total, $page, $perPage) . ' · पृष्ठ ' . $page . '/' . $pages,
            'users.php?' . page_qs($usersQuery, ['export' => 'csv'])
        );
      ?>
      <div class="xsheet-meta"><strong>Sheet · Users</strong><span>Page <?= (int) $page ?> · <?= count($rows) ?> rows</span></div>
      <div class="xsheet-wrap table-scroll">
        <table class="table xsheet data-dense">
          <thead>
            <tr>
              <th>#</th>
              <th>नाव</th>
              <th>मोबाईल</th>
              <th>पद</th>
              <th>व्यवसाय</th>
              <th>लोकेशन</th>
              <th>वरिष्ठ</th>
              <th class="num">पूर्ण</th>
              <th class="num">बाकी</th>
              <th class="num">एकूण</th>
              <th>स्थिती</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = (($page - 1) * $perPage) + 1; foreach ($rows as $r): ?>
              <?php
                $isSuper = ($r['role_code'] ?? '') === 'ADMIN';
                $canManage = can_manage_person($user, $r);
                $canAssign = !$isSuper && can_assign_to((string) $user['role_code'], (string) $r['role_code'])
                    && (int) $r['id'] !== (int) $user['id']
                    && ($r['status'] ?? '') === 'active';
                $locBits = array_filter([
                    $r['village_name'] ?? '',
                    $r['district_code'] ? '' : '',
                ]);
                $loc = trim((string) ($r['village_name'] ?? ''));
                if ($loc === '') {
                    $loc = (string) ($r['village_lgd'] ?? '—');
                }
              ?>
              <tr class="<?= $isSuper ? 'row-admin' : '' ?>">
                <td><?= $i++ ?></td>
                <td>
                  <strong><?= e($r['name']) ?></strong>
                  <?php if ($isSuper): ?><span class="pill">Super Admin</span><?php endif; ?>
                </td>
                <td><span class="mobile-display"><code><?= e(format_mobile($r['mobile'] ?? '')) ?></code></span></td>
                <td><?= e($r['role_full'] ?? $r['role_code']) ?></td>
                <td><?= e(!empty($r['biz_code']) ? ($bizMap[$r['biz_code']] ?? $r['biz_code']) : '—') ?></td>
                <td><?= e($loc !== '' ? $loc : '—') ?></td>
                <td>
                  <?php if (!empty($r['senior_name'])): ?>
                    <?= e($r['senior_name']) ?>
                    <span class="muted">(<?= e($r['senior_role']) ?>)</span>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td><span class="pill pill-ok"><?= (int) $r['done_tasks'] ?></span></td>
                <td><span class="pill pill-warn"><?= (int) $r['pending_tasks'] ?></span></td>
                <td><strong><?= (int) $r['total_tasks'] ?></strong></td>
                <td>
                  <?php if (($r['status'] ?? '') === 'active'): ?>
                    <span class="pill pill-ok">active</span>
                  <?php else: ?>
                    <span class="pill pill-warn"><?= e($r['status'] ?? 'inactive') ?></span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <a class="btn secondary" style="padding:5px 9px;font-size:0.8rem"
                     href="profile.php?id=<?= (int) $r['id'] ?>">Profile</a>
                  <?php if ($canManage && (!$isSuper || (int) $r['id'] === (int) $user['id'])): ?>
                    <a class="btn secondary" style="padding:5px 9px;font-size:0.8rem"
                       href="user_edit.php?id=<?= (int) $r['id'] ?>">Edit</a>
                  <?php endif; ?>
                  <?php if ($canAssign): ?>
                    <a class="btn blue" style="padding:5px 9px;font-size:0.8rem"
                       href="profile.php?id=<?= (int) $r['id'] ?>#assign">Task</a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pager('users.php', $usersQuery, $page, $pages); ?>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
