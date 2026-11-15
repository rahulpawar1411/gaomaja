<?php
require_once __DIR__ . '/includes/reports.php';
require_once __DIR__ . '/includes/filter_drawer.php';

$me = auth_require();
ensure_people_schema(db());
ensure_tasks_schema(db());
ensure_biz_schema(db());
$pdo = db();
$isAdmin = auth_is_admin($me);

[$scopeIds, ] = reports_scope_ids($pdo, $me);

$filters = [
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
    'region' => trim((string) ($_GET['region'] ?? '')),
    'district' => trim((string) ($_GET['district'] ?? '')),
    'taluka' => trim((string) ($_GET['taluka'] ?? '')),
    'village' => trim((string) ($_GET['village'] ?? '')),
    'role' => trim((string) ($_GET['role'] ?? '')),
    'biz' => trim((string) ($_GET['biz'] ?? '')),
    'user_id' => (int) ($_GET['user_id'] ?? 0),
];

$export = trim((string) ($_GET['export'] ?? ''));
if ($export !== '') {
    if ($export === 'summary') {
        $s = reports_summary($pdo, $filters, $scopeIds);
        reports_csv_download('gaomaja_summary_' . date('Ymd_His') . '.csv', [
            'Metric', 'Value',
        ], [
            ['Total Users', $s['total_users']],
            ['Active Users', $s['active_users']],
            ['Inactive Users', $s['inactive_users']],
            ['Total Tasks', $s['total_tasks']],
            ['Completed Tasks', $s['done_tasks']],
            ['Pending Tasks', $s['pending_tasks']],
            ['Daily Notes', $s['daily_notes']],
        ]);
    }
    if ($export === 'users') {
        $rows = reports_user_performance($pdo, $filters, $scopeIds);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                $r['id'], $r['name'], format_mobile($r['mobile'] ?? null, ''), $r['role_full'], $r['biz_code'],
                $r['village_name'], $r['status'],
                $r['total_tasks'], $r['done_tasks'], $r['pending_tasks'], $r['notes_cnt'],
            ];
        }
        reports_csv_download('gaomaja_users_' . date('Ymd_His') . '.csv', [
            'ID', 'Name', 'Mobile', 'Designation', 'Biz', 'Village', 'Status',
            'Tasks', 'Completed', 'Pending', 'Notes',
        ], $out);
    }
    if ($export === 'village') {
        $rows = reports_village_performance($pdo, $filters, $scopeIds);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['village'], $r['users_cnt'], $r['tasks_cnt'], $r['done_cnt'], $r['pending_cnt']];
        }
        reports_csv_download('gaomaja_village_' . date('Ymd_His') . '.csv', [
            'Village', 'Users', 'Tasks', 'Completed', 'Pending',
        ], $out);
    }
    if ($export === 'region') {
        $rows = reports_region_performance($pdo, $filters, $scopeIds);
        $out = [];
        foreach ($rows as $r) {
            $out[] = [$r['region_name'], $r['region_code'], $r['users_cnt'], $r['tasks_cnt'], $r['done_cnt'], $r['pending_cnt']];
        }
        reports_csv_download('gaomaja_region_' . date('Ymd_His') . '.csv', [
            'Region', 'Code', 'Users', 'Tasks', 'Completed', 'Pending',
        ], $out);
    }
}

$summary = reports_summary($pdo, $filters, $scopeIds);
$userRows = reports_user_performance($pdo, $filters, $scopeIds);
$villageRows = reports_village_performance($pdo, $filters, $scopeIds);
$regionRows = reports_region_performance($pdo, $filters, $scopeIds);

$bizList = biz_list($pdo);
$bizMap = [];
foreach ($bizList as $b) {
    $bizMap[$b['code']] = $b['name_mr'];
}

// Filter option lists from scope
[$optWhereSql, $optParams] = reports_people_where([
    'region' => '', 'district' => '', 'taluka' => '', 'village' => '', 'role' => '', 'biz' => '', 'user_id' => 0,
], $scopeIds);

$regions = $pdo->prepare(
    "SELECT DISTINCT p.region_code AS code, COALESCE(reg.name_mr, p.region_code) AS name
     FROM people p
     LEFT JOIN regions reg ON CAST(reg.region_code AS CHAR) = CAST(p.region_code AS CHAR)
     WHERE {$optWhereSql} AND p.region_code IS NOT NULL AND p.region_code <> ''
     ORDER BY name"
);
$regions->execute($optParams);
$regionOpts = $regions->fetchAll();

$districts = $pdo->prepare(
    "SELECT DISTINCT p.district_code AS code, COALESCE(d.name_mr, p.district_code) AS name
     FROM people p
     LEFT JOIN districts d ON CAST(d.lgd_code AS CHAR) = CAST(p.district_code AS CHAR)
     WHERE {$optWhereSql} AND p.district_code IS NOT NULL AND p.district_code <> ''
     ORDER BY name"
);
$districts->execute($optParams);
$districtOpts = $districts->fetchAll();

$talukas = $pdo->prepare(
    "SELECT DISTINCT p.taluka_code AS code, COALESCE(t.name_mr, p.taluka_code) AS name
     FROM people p
     LEFT JOIN talukas t ON CAST(t.lgd_code AS CHAR) = CAST(p.taluka_code AS CHAR)
     WHERE {$optWhereSql} AND p.taluka_code IS NOT NULL AND p.taluka_code <> ''
     ORDER BY name"
);
$talukas->execute($optParams);
$talukaOpts = $talukas->fetchAll();

$villages = $pdo->prepare(
    "SELECT DISTINCT p.village_lgd AS code, COALESCE(NULLIF(p.village_name,''), p.village_lgd) AS name
     FROM people p
     WHERE {$optWhereSql} AND p.village_lgd IS NOT NULL AND p.village_lgd <> '' AND p.village_lgd <> '0'
     ORDER BY name LIMIT 400"
);
$villages->execute($optParams);
$villageOpts = $villages->fetchAll();

$peopleOpts = $pdo->prepare(
    "SELECT p.id, p.name, p.role_code FROM people p WHERE {$optWhereSql} ORDER BY p.name LIMIT 400"
);
$peopleOpts->execute($optParams);
$peopleList = $peopleOpts->fetchAll();

function reports_qs(array $filters, array $extra = []): string
{
    $q = array_merge($filters, $extra);
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null || $v === 0 || $v === '0') {
            unset($q[$k]);
        }
    }
    return http_build_query($q);
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reports — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Reports'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <?php
      $reportFilterActive = filter_active_count($filters, [
          'date_from' => '',
          'date_to' => '',
          'region' => '',
          'district' => '',
          'taluka' => '',
          'village' => '',
          'role' => '',
          'biz' => '',
          'user_id' => 0,
      ]);
    ?>
    <div class="page-hero">
      <h1>Reports<?= $isAdmin ? ' · Admin' : '' ?></h1>
      <p class="muted" style="margin:0">
        User / गाव / रिजन performance · CSV
        · <?= $isAdmin ? 'सर्व data' : 'दृश्यमान hierarchy' ?>
      </p>
    </div>
    <div class="toolbar-row">
      <?php filter_toolbar('fdReports', $reportFilterActive, 'reports.php'); ?>
    </div>

    <?php filter_drawer_begin('fdReports', 'Reports फिल्टर'); ?>
    <form method="get" class="filter-drawer-form">
      <div class="filter-drawer-fields">
        <div class="field">
          <label for="date_from">दिनांक पासून</label>
          <input type="date" id="date_from" name="date_from" value="<?= e($filters['date_from']) ?>">
        </div>
        <div class="field">
          <label for="date_to">दिनांक पर्यंत</label>
          <input type="date" id="date_to" name="date_to" value="<?= e($filters['date_to']) ?>">
        </div>
        <div class="field">
          <label for="region">रिजन</label>
          <select id="region" name="region">
            <option value="">-- सर्व --</option>
            <?php foreach ($regionOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $filters['region'] === $o['code'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="district">जिल्हा</label>
          <select id="district" name="district">
            <option value="">-- सर्व --</option>
            <?php foreach ($districtOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $filters['district'] === $o['code'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="taluka">तालुका</label>
          <select id="taluka" name="taluka">
            <option value="">-- सर्व --</option>
            <?php foreach ($talukaOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $filters['taluka'] === $o['code'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="village">गाव</label>
          <select id="village" name="village">
            <option value="">-- सर्व --</option>
            <?php foreach ($villageOpts as $o): ?>
              <option value="<?= e($o['code']) ?>" <?= $filters['village'] === $o['code'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="role">पद</label>
          <select id="role" name="role">
            <option value="">-- सर्व --</option>
            <?php foreach (role_list() as $r): ?>
              <option value="<?= e($r['code']) ?>" <?= $filters['role'] === $r['code'] ? 'selected' : '' ?>><?= e($r['name_full'] ?? $r['code']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="biz">व्यवसाय श्रेणी</label>
          <select id="biz" name="biz">
            <option value="">-- सर्व --</option>
            <?php foreach ($bizList as $b): ?>
              <option value="<?= e($b['code']) ?>" <?= $filters['biz'] === $b['code'] ? 'selected' : '' ?>><?= e($b['name_mr']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="user_id">User</label>
          <select id="user_id" name="user_id">
            <option value="0">-- सर्व --</option>
            <?php foreach ($peopleList as $p): ?>
              <option value="<?= (int) $p['id'] ?>" <?= $filters['user_id'] === (int) $p['id'] ? 'selected' : '' ?>>
                <?= e($p['name']) ?> · <?= e($p['role_code']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="filter-drawer-actions">
        <button class="btn" type="submit">लागू करा</button>
        <a class="btn secondary" href="reports.php">Reset</a>
      </div>
    </form>
    <?php filter_drawer_end(); ?>

    <div class="stat-row">
      <div class="stat"><b><?= (int) $summary['total_users'] ?></b><span>एकूण Users</span></div>
      <div class="stat"><b><?= (int) $summary['active_users'] ?></b><span>Active</span></div>
      <div class="stat"><b><?= (int) $summary['done_tasks'] ?></b><span>पूर्ण कामे</span></div>
      <div class="stat warn"><b><?= (int) $summary['pending_tasks'] ?></b><span>बाकी कामे</span></div>
    </div>
    <div class="stat-row">
      <div class="stat"><b><?= (int) $summary['total_tasks'] ?></b><span>एकूण Tasks</span></div>
      <div class="stat"><b><?= (int) $summary['daily_notes'] ?></b><span>Daily Notes</span></div>
      <div class="stat"><b><?= (int) $summary['inactive_users'] ?></b><span>Inactive</span></div>
      <div class="stat"><b><?= count($userRows) ?></b><span>User rows</span></div>
    </div>

    <div class="nav" style="margin:0 0 18px">
      <a class="btn secondary" href="reports.php?<?= e(reports_qs($filters, ['export' => 'summary'])) ?>">CSV · Summary</a>
      <a class="btn secondary" href="reports.php?<?= e(reports_qs($filters, ['export' => 'users'])) ?>">CSV · Users</a>
      <a class="btn secondary" href="reports.php?<?= e(reports_qs($filters, ['export' => 'village'])) ?>">CSV · Village</a>
      <a class="btn secondary" href="reports.php?<?= e(reports_qs($filters, ['export' => 'region'])) ?>">CSV · Region</a>
    </div>

    <section class="admin-section">
      <div class="admin-section-head">
        <h2>User-wise Performance</h2>
        <p class="muted">पूर्ण / बाकी / नोंदी</p>
      </div>
      <?php if (!$userRows): ?>
        <p class="muted">Data नाही.</p>
      <?php else: ?>
        <div class="table-scroll">
          <table class="table">
            <thead>
              <tr>
                <th>नाव</th>
                <th>पद</th>
                <th>व्यवसाय</th>
                <th>गाव</th>
                <th>Tasks</th>
                <th>पूर्ण</th>
                <th>बाकी</th>
                <th>नोंदी</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($userRows as $r): ?>
                <tr>
                  <td>
                    <strong><?= e($r['name']) ?></strong>
                    <div class="muted mobile-display" style="font-size:0.85rem"><code><?= e(format_mobile($r['mobile'] ?? null)) ?></code></div>
                  </td>
                  <td><?= e($r['role_full']) ?></td>
                  <td><?= e(!empty($r['biz_code']) ? ($bizMap[$r['biz_code']] ?? $r['biz_code']) : '—') ?></td>
                  <td><?= e($r['village_name'] ?? '—') ?></td>
                  <td><?= (int) $r['total_tasks'] ?></td>
                  <td><span class="pill pill-ok"><?= (int) $r['done_tasks'] ?></span></td>
                  <td><span class="pill pill-warn"><?= (int) $r['pending_tasks'] ?></span></td>
                  <td><?= (int) $r['notes_cnt'] ?></td>
                  <td><a class="btn secondary" style="padding:5px 9px;font-size:0.8rem" href="profile.php?id=<?= (int) $r['id'] ?>">Profile</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <div class="dash-grid" style="margin-top:8px">
      <section class="cascade dash-panel">
        <h2 style="margin:0 0 8px;font-size:1.05rem">Village-wise</h2>
        <?php if (!$villageRows): ?>
          <p class="muted">Data नाही.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table" style="box-shadow:none">
              <thead><tr><th>गाव</th><th>Users</th><th>Tasks</th><th>पूर्ण</th><th>बाकी</th></tr></thead>
              <tbody>
                <?php foreach ($villageRows as $v): ?>
                  <tr>
                    <td><?= e($v['village']) ?></td>
                    <td><?= (int) $v['users_cnt'] ?></td>
                    <td><?= (int) $v['tasks_cnt'] ?></td>
                    <td><?= (int) $v['done_cnt'] ?></td>
                    <td><?= (int) $v['pending_cnt'] ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

      <section class="cascade dash-panel">
        <h2 style="margin:0 0 8px;font-size:1.05rem">Region-wise</h2>
        <?php if (!$regionRows): ?>
          <p class="muted">Data नाही.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table" style="box-shadow:none">
              <thead><tr><th>रिजन</th><th>Users</th><th>Tasks</th><th>पूर्ण</th><th>बाकी</th></tr></thead>
              <tbody>
                <?php foreach ($regionRows as $r): ?>
                  <tr>
                    <td><?= e($r['region_name']) ?></td>
                    <td><?= (int) $r['users_cnt'] ?></td>
                    <td><?= (int) $r['tasks_cnt'] ?></td>
                    <td><?= (int) $r['done_cnt'] ?></td>
                    <td><?= (int) $r['pending_cnt'] ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
