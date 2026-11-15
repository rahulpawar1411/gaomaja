<?php
require_once __DIR__ . '/includes/boot.php';
app_boot_errors();
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/roles.php';

try {
$me = auth_require();
ensure_tasks_schema(db());
ensure_biz_schema(db());
$pdo = db();
$isAdmin = auth_is_admin($me);
$statuses = task_statuses();

// Visible people (same scope as users list)
if ($isAdmin) {
    $peopleCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM people WHERE status = 'active' AND role_code <> 'ADMIN'"
    )->fetchColumn();
    $userScopeIds = null; // all
} else {
    $kids = role_children_map()[$me['role_code']] ?? [];
    $params = [(int) $me['id']];
    $sql = "SELECT p.id FROM people p WHERE p.status = 'active' AND (p.id = ?";
    if ($kids) {
        $ph = implode(',', array_fill(0, count($kids), '?'));
        $sql .= " OR p.role_code IN ({$ph})";
        $params = array_merge($params, $kids);
    }
    $sql .= ')';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $userScopeIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $peopleCount = count($userScopeIds);
}

// Task aggregates in scope
if ($isAdmin) {
    $agg = $pdo->query(
        "SELECT
           COUNT(*) AS total,
           SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) AS done,
           SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) AS pending,
           SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) AS new_cnt,
           SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS progress_cnt,
           SUM(CASE WHEN status = 'stuck' THEN 1 ELSE 0 END) AS stuck_cnt
         FROM tasks"
    )->fetch() ?: [];
    $todayNotes = (int) $pdo->query(
        "SELECT COUNT(*) FROM task_updates WHERE work_date = CURDATE()"
    )->fetchColumn();
    $todayDone = (int) $pdo->query(
        "SELECT COUNT(*) FROM tasks WHERE status = 'done' AND DATE(updated_at) = CURDATE()"
    )->fetchColumn();
} elseif ($userScopeIds) {
    $ph = implode(',', array_fill(0, count($userScopeIds), '?'));
    $st = $pdo->prepare(
        "SELECT
           COUNT(*) AS total,
           SUM(CASE WHEN status = 'done' THEN 1 ELSE 0 END) AS done,
           SUM(CASE WHEN status <> 'done' THEN 1 ELSE 0 END) AS pending,
           SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) AS new_cnt,
           SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS progress_cnt,
           SUM(CASE WHEN status = 'stuck' THEN 1 ELSE 0 END) AS stuck_cnt
         FROM tasks WHERE assignee_id IN ({$ph})"
    );
    $st->execute($userScopeIds);
    $agg = $st->fetch() ?: [];
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM task_updates WHERE work_date = CURDATE() AND user_id IN ({$ph})"
    );
    $st->execute($userScopeIds);
    $todayNotes = (int) $st->fetchColumn();
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM tasks WHERE status = 'done' AND DATE(updated_at) = CURDATE() AND assignee_id IN ({$ph})"
    );
    $st->execute($userScopeIds);
    $todayDone = (int) $st->fetchColumn();
} else {
    $agg = [];
    $todayNotes = 0;
    $todayDone = 0;
}

$totalTasks = (int) ($agg['total'] ?? 0);
$doneTasks = (int) ($agg['done'] ?? 0);
$pendingTasks = (int) ($agg['pending'] ?? 0);
$progressPct = $totalTasks > 0 ? (int) round(($doneTasks / $totalTasks) * 100) : 0;

$myStats = person_task_stats($pdo, (int) $me['id']);

// Recent tasks visible to me
$recent = tasks_search_page($pdo, $me, ['scope' => 'all'], 1, 6);
$recentItems = $recent['items'] ?? [];

// My open tasks
$mine = tasks_search_page($pdo, $me, ['scope' => 'mine', 'status' => ''], 1, 5);
$myOpen = array_values(array_filter($mine['items'] ?? [], static function ($t) {
    return ($t['status'] ?? '') !== 'done';
}));
$myOpen = array_slice($myOpen, 0, 5);

$roleLabel = '';
foreach (role_list() as $r) {
    if ($r['code'] === ($me['role_code'] ?? '')) {
        $roleLabel = $r['name_full'] ?? $r['code'];
        break;
    }
}
if (($me['role_code'] ?? '') === 'ADMIN') {
    $roleLabel = 'Super Admin';
}
} catch (Throwable $e) {
    if (app_debug_enabled()) {
        app_render_fatal($e);
        exit;
    }
    http_response_code(500);
    echo 'Dashboard error. Enable debug in config/db.php to see details.';
    exit;
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Dashboard'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <div class="dash-hero">
      <div class="dash-hero-text">
        <p class="admin-eyebrow">Dashboard · <?= e(date('d-m-Y')) ?></p>
        <h1><?= e($me['name'] ?? 'User') ?></h1>
        <p class="muted" style="margin:0"><?= e($roleLabel !== '' ? $roleLabel : ($me['role_code'] ?? '')) ?></p>
      </div>
      <div class="dash-progress" aria-label="Work progress <?= $progressPct ?>%">
        <svg viewBox="0 0 120 120" width="64" height="64">
          <circle cx="60" cy="60" r="48" fill="none" stroke="#d8e3db" stroke-width="10"/>
          <circle cx="60" cy="60" r="48" fill="none" stroke="#008837" stroke-width="10"
                  stroke-linecap="round"
                  stroke-dasharray="<?= round(2 * M_PI * 48, 2) ?>"
                  stroke-dashoffset="<?= round(2 * M_PI * 48 * (1 - $progressPct / 100), 2) ?>"
                  transform="rotate(-90 60 60)"/>
          <text x="60" y="58" text-anchor="middle" font-size="22" font-weight="700" fill="#006b2b"><?= $progressPct ?>%</text>
          <text x="60" y="76" text-anchor="middle" font-size="10" fill="#5a6f62">प्रगती</text>
        </svg>
      </div>
    </div>

    <div class="stat-row">
      <div class="stat"><b><?= $peopleCount ?></b><span>एकूण Users</span></div>
      <div class="stat"><b><?= $doneTasks ?></b><span>पूर्ण कामे</span></div>
      <div class="stat warn"><b><?= $pendingTasks ?></b><span>बाकी कामे</span></div>
      <div class="stat"><b><?= $todayNotes ?></b><span>आजच्या नोंदी</span></div>
    </div>

    <div class="dash-grid">
      <section class="cascade dash-panel">
        <h2>जलद मेनू</h2>
        <div class="dash-actions">
          <a class="dash-action" href="users.php">
            <span class="dash-action-ico">👥</span>
            <strong>Users</strong>
            <span>यादी · Profile</span>
          </a>
          <a class="dash-action" href="location.php">
            <span class="dash-action-ico">📍</span>
            <strong>Location</strong>
            <span>User जोडा</span>
          </a>
          <a class="dash-action" href="profile.php?id=<?= (int) $me['id'] ?>">
            <span class="dash-action-ico">🪪</span>
            <strong>माझे Profile</strong>
            <span>माझी कामे / नोंदी</span>
          </a>
          <a class="dash-action" href="tasks.php?scope=mine">
            <span class="dash-action-ico">✅</span>
            <strong>माझी कामे</strong>
            <span>बाकी: <?= (int) $myStats['pending'] ?></span>
          </a>
          <?php if ($isAdmin): ?>
            <a class="dash-action" href="admin/">
              <span class="dash-action-ico">⚙️</span>
              <strong>Admin</strong>
              <span>Master / Import</span>
            </a>
          <?php endif; ?>
          <a class="dash-action" href="tasks.php?scope=given">
            <span class="dash-action-ico">📤</span>
            <strong>दिलेली कामे</strong>
            <span>आज पूर्ण: <?= $todayDone ?></span>
          </a>
          <a class="dash-action" href="reports.php">
            <span class="dash-action-ico">📊</span>
            <strong>Reports</strong>
            <span>CSV · performance</span>
          </a>
        </div>
      </section>

      <section class="cascade dash-panel my-status">
        <div class="my-status-head">
          <h2>माझी स्थिती</h2>
          <a class="btn btn-sm secondary" href="tasks.php?scope=mine">सर्व</a>
        </div>
        <div class="my-status-kpis">
          <div class="kpi"><b><?= (int) $myStats['done'] ?></b><span>पूर्ण</span></div>
          <div class="kpi is-warn"><b><?= (int) $myStats['pending'] ?></b><span>बाकी</span></div>
          <div class="kpi"><b><?= (int) $myStats['today_work'] ?></b><span>आज</span></div>
          <div class="kpi"><b><?= (int) $myStats['total'] ?></b><span>एकूण</span></div>
        </div>
        <?php if ($myOpen): ?>
          <div class="xsheet-meta"><strong>खुली कामे</strong><span><?= count($myOpen) ?></span></div>
          <div class="xsheet-wrap my-status-sheet">
            <table class="table xsheet">
              <thead>
                <tr>
                  <th>A · काम</th>
                  <th>B · स्थिती</th>
                  <th>C · मुदत</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach (array_slice($myOpen, 0, 6) as $t): ?>
                  <tr>
                    <td>
                      <a href="task.php?id=<?= (int) $t['id'] ?>"><?= e($t['title']) ?></a>
                      <div class="cell-stack"><span class="sub"><?= e($t['assignor_name'] ?? '') ?></span></div>
                    </td>
                    <td><span class="pill status-<?= e($t['status']) ?>"><?= e($statuses[$t['status']] ?? $t['status']) ?></span></td>
                    <td class="code"><?= e($t['due_date'] ?? '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php else: ?>
          <p class="muted my-status-empty">सध्या खुले काम नाही.</p>
        <?php endif; ?>
      </section>
    </div>

    <section class="cascade" style="margin-top:16px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <div>
          <h2 style="margin:0 0 4px;font-size:1.1rem">अलीकडील कामे</h2>
          <p class="muted" style="margin:0">दृश्यमान scope मधील नवीनतम</p>
        </div>
        <a class="btn secondary" href="tasks.php">सर्व Tasks</a>
      </div>
      <?php if (!$recentItems): ?>
        <p class="muted" style="margin:14px 0 0">अजून task नाही — Profile वरून काम द्या.</p>
      <?php else: ?>
        <div class="table-scroll" style="margin-top:12px">
          <table class="table" style="box-shadow:none">
            <thead>
              <tr>
                <th>#</th>
                <th>शीर्षक</th>
                <th>स्थिती</th>
                <th>ज्याला</th>
                <th>देणारे</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($recentItems as $t): ?>
                <tr>
                  <td><?= (int) $t['id'] ?></td>
                  <td><strong><?= e($t['title']) ?></strong></td>
                  <td><span class="pill status-<?= e($t['status']) ?>"><?= e($statuses[$t['status']] ?? $t['status']) ?></span></td>
                  <td><a href="profile.php?id=<?= (int) $t['assignee_id'] ?>"><?= e($t['assignee_name']) ?></a></td>
                  <td><?= e($t['assignor_name']) ?></td>
                  <td><a class="btn blue" style="padding:6px 10px;font-size:0.85rem" href="task.php?id=<?= (int) $t['id'] ?>">Open</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>

    <section class="dash-info" style="margin-top:16px">
      <div class="cascade dash-panel">
        <h2 style="margin:0 0 8px;font-size:1.05rem">पदरचना</h2>
        <p class="muted" style="margin:0 0 10px">MD → ED / CC / PD → FD → UGL → FARMER / US</p>
        <div class="dash-hierarchy">
          <span>MD</span><span>→</span>
          <span>ED · CC · PD</span><span>→</span>
          <span>FD</span><span>→</span>
          <span>UGL</span><span>→</span>
          <span>FARMER · US</span>
        </div>
      </div>
      <div class="cascade dash-panel">
        <h2 style="margin:0 0 8px;font-size:1.05rem">GaoMaja खासियत</h2>
        <ul class="dash-bullets">
          <li>गाव-स्तरापर्यंत लोकेशन + users</li>
          <li>पद व व्यवसायानुसार काम वाटप</li>
          <li>दैनिक नोंद व प्रगती ट्रॅकिंग</li>
          <li>सोपी मराठी UI</li>
        </ul>
      </div>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
