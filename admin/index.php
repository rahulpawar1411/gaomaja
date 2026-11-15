<?php
require_once __DIR__ . '/../includes/admin_guard.php';
require_once __DIR__ . '/../includes/biz.php';
require_once __DIR__ . '/../includes/tasks.php';
$cfg = levels();

$counts = [];
$dbError = '';
$totalRecords = 0;
$totalFields = 0;
$bizCount = 0;
$emptyLevels = 0;

$usersActive = 0;
$usersInactive = 0;
$usersTotal = 0;
$tasksDone = 0;
$tasksPending = 0;
$tasksTotal = 0;
$todayNotes = 0;
$todayDone = 0;
$byRole = [];
$byRegion = [];
$byVillage = [];

try {
    $pdo = db();
    ensure_biz_schema($pdo);
    ensure_tasks_schema($pdo);
    $bizCount = (int) $pdo->query("SELECT COUNT(*) FROM biz_master WHERE status = 'active'")->fetchColumn();

    foreach ($cfg['tables'] as $level => $table) {
        $counts[$level] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        $totalRecords += $counts[$level];
        if ($counts[$level] === 0) {
            $emptyLevels++;
        }
    }

    $usersActive = (int) $pdo->query("SELECT COUNT(*) FROM people WHERE status = 'active'")->fetchColumn();
    $usersInactive = (int) $pdo->query("SELECT COUNT(*) FROM people WHERE status <> 'active'")->fetchColumn();
    $usersTotal = $usersActive + $usersInactive;

    $taskAgg = $pdo->query(
        "SELECT
           COUNT(*) AS total,
           SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) AS done,
           SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) AS pending
         FROM tasks"
    )->fetch() ?: [];
    $tasksTotal = (int) ($taskAgg['total'] ?? 0);
    $tasksDone = (int) ($taskAgg['done'] ?? 0);
    $tasksPending = (int) ($taskAgg['pending'] ?? 0);

    $todayNotes = (int) $pdo->query(
        "SELECT COUNT(*) FROM task_updates WHERE work_date = CURDATE()"
    )->fetchColumn();
    $todayDone = (int) $pdo->query(
        "SELECT COUNT(*) FROM tasks WHERE status = 'done' AND DATE(updated_at) = CURDATE()"
    )->fetchColumn();

    $byRole = $pdo->query(
        "SELECT p.role_code,
                COALESCE(r.name_full, p.role_code) AS role_label,
                COUNT(*) AS cnt
         FROM people p
         LEFT JOIN roles r ON r.code = p.role_code
         WHERE p.status = 'active'
         GROUP BY p.role_code, r.name_full
         ORDER BY cnt DESC, p.role_code"
    )->fetchAll();

    $byRegion = $pdo->query(
        "SELECT
           COALESCE(NULLIF(p.region_code,''), '—') AS region_code,
           COALESCE(reg.name_mr, p.region_code, '—') AS region_name,
           COUNT(*) AS cnt
         FROM people p
         LEFT JOIN regions reg ON CAST(reg.region_code AS CHAR) = CAST(p.region_code AS CHAR)
         WHERE p.status = 'active' AND p.role_code <> 'ADMIN'
         GROUP BY COALESCE(NULLIF(p.region_code,''), '—'), COALESCE(reg.name_mr, p.region_code, '—')
         ORDER BY cnt DESC
         LIMIT 20"
    )->fetchAll();

    $byVillage = $pdo->query(
        "SELECT
           COALESCE(NULLIF(p.village_name,''), p.village_lgd, '—') AS village,
           COUNT(DISTINCT p.id) AS users_cnt,
           COUNT(t.id) AS tasks_cnt,
           SUM(CASE WHEN t.status = 'done' THEN 1 ELSE 0 END) AS done_cnt,
           SUM(CASE WHEN t.id IS NOT NULL AND t.status <> 'done' THEN 1 ELSE 0 END) AS pending_cnt
         FROM people p
         LEFT JOIN tasks t ON t.assignee_id = p.id
         WHERE p.status = 'active' AND p.role_code <> 'ADMIN'
         GROUP BY COALESCE(NULLIF(p.village_name,''), p.village_lgd, '—')
         HAVING tasks_cnt > 0 OR users_cnt > 0
         ORDER BY pending_cnt DESC, tasks_cnt DESC
         LIMIT 15"
    )->fetchAll();
} catch (Throwable $ex) {
    $dbError = $ex->getMessage();
}

foreach ($cfg['order'] as $level) {
    $totalFields += count($cfg['csv_map'][$level] ?? []);
}

$viewLevel = $_GET['view'] ?? '';
if ($viewLevel !== '' && !isset($cfg['csv_map'][$viewLevel])) {
    $viewLevel = '';
}
$filledLevels = count($cfg['order']) - $emptyLevels;
$progressPct = $tasksTotal > 0 ? (int) round(($tasksDone / $tasksTotal) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin — GaoMaja</title>
  <?php $assetBase = '../'; require __DIR__ . '/../includes/assets.php'; ?>
</head>
<body>
  <?php $base = '../'; $pageTitle = 'Admin'; require __DIR__ . '/../includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="admin-hero">
      <div>
        <p class="admin-eyebrow">Super Admin Dashboard</p>
        <h1>Admin control</h1>
        <p class="muted" style="margin:0;max-width:40rem">
          जिवंत आकडेवारी · users · tasks · नोंदी · पद / रिजन / गाव.
          Master data आधीच import आहे — import फक्त maintenance साठी.
        </p>
      </div>
    </header>

    <?php if ($dbError): ?>
      <div class="alert err"><p><?= e($dbError) ?></p></div>
    <?php else: ?>

      <div class="stat-row admin-stats">
        <div class="stat"><b><?= (int) $usersTotal ?></b><span>एकूण Users</span></div>
        <div class="stat"><b><?= (int) $usersActive ?></b><span>Active</span></div>
        <div class="stat warn"><b><?= (int) $usersInactive ?></b><span>Inactive</span></div>
        <div class="stat"><b><?= (int) $todayNotes ?></b><span>आजच्या नोंदी</span></div>
      </div>
      <div class="stat-row admin-stats">
        <div class="stat"><b><?= (int) $tasksDone ?></b><span>पूर्ण कामे</span></div>
        <div class="stat warn"><b><?= (int) $tasksPending ?></b><span>बाकी कामे</span></div>
        <div class="stat"><b><?= (int) $todayDone ?></b><span>आज पूर्ण</span></div>
        <div class="stat"><b><?= (int) $progressPct ?>%</b><span>एकूण प्रगती</span></div>
      </div>

      <div class="dash-grid" style="margin-bottom:22px">
        <section class="cascade dash-panel">
          <h2 style="margin:0 0 8px;font-size:1.05rem">पदानुसार Users</h2>
          <?php if (!$byRole): ?>
            <p class="muted">अजून users नाहीत.</p>
          <?php else: ?>
            <div class="table-scroll">
              <table class="table" style="box-shadow:none">
                <thead><tr><th>पद</th><th>संख्या</th></tr></thead>
                <tbody>
                  <?php foreach ($byRole as $r): ?>
                    <tr>
                      <td><?= e($r['role_label']) ?></td>
                      <td><strong><?= (int) $r['cnt'] ?></strong></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

        <section class="cascade dash-panel">
          <h2 style="margin:0 0 8px;font-size:1.05rem">रिजनानुसार Users</h2>
          <?php if (!$byRegion): ?>
            <p class="muted">Location linked users नाहीत.</p>
          <?php else: ?>
            <div class="table-scroll">
              <table class="table" style="box-shadow:none">
                <thead><tr><th>रिजन</th><th>Users</th></tr></thead>
                <tbody>
                  <?php foreach ($byRegion as $r): ?>
                    <tr>
                      <td><?= e($r['region_name']) ?></td>
                      <td><strong><?= (int) $r['cnt'] ?></strong></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      </div>

      <section class="admin-section">
        <div class="admin-section-head">
          <h2>गावानुसार प्रगती</h2>
          <p class="muted">Users व त्यांच्या tasks — बाकी जास्त वर</p>
        </div>
        <?php if (!$byVillage): ?>
          <p class="muted">अजून गाव-स्तरीय data नाही.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table">
              <thead>
                <tr>
                  <th>गाव</th>
                  <th>Users</th>
                  <th>एकूण tasks</th>
                  <th>पूर्ण</th>
                  <th>बाकी</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($byVillage as $v): ?>
                  <tr>
                    <td><?= e($v['village']) ?></td>
                    <td><?= (int) $v['users_cnt'] ?></td>
                    <td><?= (int) $v['tasks_cnt'] ?></td>
                    <td><span class="pill pill-ok"><?= (int) $v['done_cnt'] ?></span></td>
                    <td><span class="pill pill-warn"><?= (int) $v['pending_cnt'] ?></span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>

      <section class="admin-section">
        <div class="admin-section-head">
          <h2>मुख्य कार्ये</h2>
          <p class="muted">Monitoring · masters · import</p>
        </div>
        <div class="admin-cards">
          <a class="admin-card" href="../users.php">
            <span class="admin-card-kicker">People</span>
            <strong>User list</strong>
            <p><?= (int) $usersActive ?> active · <?= (int) $usersInactive ?> inactive</p>
          </a>
          <a class="admin-card" href="../tasks.php">
            <span class="admin-card-kicker">Tasks</span>
            <strong>Task monitor</strong>
            <p><?= (int) $tasksPending ?> बाकी · <?= (int) $tasksDone ?> पूर्ण</p>
          </a>
          <a class="admin-card" href="../dashboard.php">
            <span class="admin-card-kicker">Overview</span>
            <strong>Main Dashboard</strong>
            <p>प्रगती व जलद मेनू</p>
          </a>
          <a class="admin-card" href="../reports.php">
            <span class="admin-card-kicker">Reports</span>
            <strong>Reports &amp; CSV</strong>
            <p>User / गाव / रिजन performance</p>
          </a>
          <a class="admin-card" href="biz.php">
            <span class="admin-card-kicker">Master</span>
            <strong>व्यवसाय श्रेणी</strong>
            <p><?= (int) $bizCount ?> active</p>
          </a>
          <a class="admin-card" href="upload_excel.php">
            <span class="admin-card-kicker">Maintenance</span>
            <strong>Hub Excel Import</strong>
            <p>फक्त update / refill साठी</p>
          </a>
          <a class="admin-card" href="upload.php">
            <span class="admin-card-kicker">Maintenance</span>
            <strong>CSV Upload</strong>
            <p>Level-wise CSV</p>
          </a>
        </div>
      </section>

      <section class="admin-section" id="masters">
        <div class="admin-section-head">
          <h2>Location master (existing data)</h2>
          <p class="muted">
            आधीच import — <?= number_format($totalRecords) ?> records ·
            <?= (int) $filledLevels ?>/<?= count($cfg['order']) ?> levels.
            नवीन duplicate table तयार करू नका.
          </p>
        </div>

        <div class="table-scroll">
          <table class="table admin-table">
            <thead>
              <tr>
                <th>क्रम</th>
                <th>Level</th>
                <th>Fields</th>
                <th>Records</th>
                <th>Key</th>
                <th>स्थिती</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php $i = 1; foreach ($cfg['order'] as $level): ?>
                <?php
                  $fieldCount = count($cfg['csv_map'][$level] ?? []);
                  $rec = (int) ($counts[$level] ?? 0);
                  $unique = $cfg['unique'][$level] ?? '-';
                ?>
                <tr class="<?= $rec === 0 ? 'row-empty' : '' ?>">
                  <td><?= $i++ ?></td>
                  <td>
                    <strong><?= e($cfg['labels'][$level]) ?></strong>
                    <div class="muted" style="font-size:0.85rem"><?= e($level) ?></div>
                  </td>
                  <td>
                    <?= $fieldCount ?>
                    <a class="admin-link" href="?view=<?= e(urlencode($level)) ?>#fields">पहा</a>
                  </td>
                  <td><strong><?= number_format($rec) ?></strong></td>
                  <td><code><?= e($unique) ?></code></td>
                  <td>
                    <?php if ($rec > 0): ?>
                      <span class="pill pill-ok">Ready</span>
                    <?php else: ?>
                      <span class="pill pill-warn">Empty</span>
                    <?php endif; ?>
                  </td>
                  <td class="admin-actions">
                    <a href="download_template.php?level=<?= e(urlencode($level)) ?>">Template</a>
                    <a href="upload.php?level=<?= e(urlencode($level)) ?>">Upload</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr>
                <th colspan="2">एकूण</th>
                <th><?= (int) $totalFields ?> fields</th>
                <th><?= number_format($totalRecords) ?></th>
                <th colspan="3"></th>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <?php if ($viewLevel !== ''): ?>
        <?php
          $headers = array_keys($cfg['csv_map'][$viewLevel]);
          $n = count($headers);
        ?>
        <section class="admin-section" id="fields">
          <div class="admin-section-head">
            <h2><?= e($cfg['labels'][$viewLevel]) ?> — <?= $n ?> columns</h2>
            <p class="muted">Imported: <strong><?= (int) ($counts[$viewLevel] ?? 0) ?></strong></p>
          </div>
          <div class="admin-fields cascade">
            <ol class="admin-field-list">
              <?php foreach ($headers as $h): ?>
                <li><?= e($h) ?></li>
              <?php endforeach; ?>
            </ol>
            <div class="nav" style="margin:14px 0 0">
              <a class="btn secondary" href="index.php#masters">बंद</a>
              <a class="btn" href="download_template.php?level=<?= e(urlencode($viewLevel)) ?>">Template download</a>
              <a class="btn" href="upload.php?level=<?= e(urlencode($viewLevel)) ?>">या level वर upload</a>
            </div>
          </div>
        </section>
      <?php endif; ?>

    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/../includes/app_end.php'; ?>
</body>
</html>
