<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/filter_drawer.php';
require_once __DIR__ . '/includes/paging.php';

$user = auth_require();
ensure_tasks_schema(db());
ensure_biz_schema(db());
$pdo = db();
$isAdmin = auth_is_admin($user);

$filters = [
    'scope' => $_GET['scope'] ?? 'all',
    'status' => trim((string) ($_GET['status'] ?? '')),
    'biz' => trim((string) ($_GET['biz'] ?? '')),
    'role' => trim((string) ($_GET['role'] ?? '')),
    'assignee_id' => (int) ($_GET['assignee_id'] ?? 0),
    'assignor_id' => (int) ($_GET['assignor_id'] ?? 0),
    'q' => trim((string) ($_GET['q'] ?? '')),
    'due_from' => trim((string) ($_GET['due_from'] ?? '')),
    'due_to' => trim((string) ($_GET['due_to'] ?? '')),
    'village' => trim((string) ($_GET['village'] ?? '')),
];

[$page, $perPage] = page_request(20);
$doExport = trim((string) ($_GET['export'] ?? '')) === 'csv';

$statuses = task_statuses();
$bizList = biz_list($pdo);
$bizMap = [];
foreach ($bizList as $b) {
    $bizMap[$b['code']] = $b['name_mr'];
}

if ($doExport) {
    $exportRes = tasks_search_page($pdo, $user, $filters, 1, 5000);
    $out = [];
    foreach ($exportRes['items'] as $t) {
        $out[] = [
            $t['id'],
            $t['title'],
            $statuses[$t['status']] ?? $t['status'],
            !empty($t['assignee_biz']) ? ($bizMap[$t['assignee_biz']] ?? $t['assignee_biz']) : '',
            $t['assignee_name'] ?? '',
            format_mobile($t['assignee_mobile'] ?? null, ''),
            $t['assignee_role_full'] ?? $t['assignee_role'] ?? '',
            $t['assignor_name'] ?? '',
            $t['assignee_village'] ?? '',
            $t['due_date'] ?? '',
        ];
    }
    csv_download('gaomaja_tasks_' . date('Ymd_His') . '.csv', [
        'ID', 'शीर्षक', 'स्थिती', 'Category', 'ज्याला', 'मोबाईल', 'पद', 'देणारे', 'गाव', 'मुदत',
    ], $out);
}

$result = tasks_search_page($pdo, $user, $filters, $page, $perPage);
$items = $result['items'];
$total = $result['total'];
$page = $result['page'];
$pages = $result['pages'];
$counts = $result['counts'];

/** Keep filters in pagination links */
function tasks_qs(array $filters, array $extra = []): string
{
    $q = array_merge($filters, $extra);
    foreach ($q as $k => $v) {
        if ($v === '' || $v === null || $v === 0 || $v === '0') {
            unset($q[$k]);
        }
    }
    return http_build_query($q);
}

// People dropdowns (visible set)
if ($isAdmin) {
    $people = $pdo->query(
        "SELECT id, name, role_code FROM people WHERE status = 'active' AND role_code <> 'ADMIN' ORDER BY name LIMIT 500"
    )->fetchAll();
} else {
    $kids = role_children_map()[$user['role_code']] ?? [];
    $people = [];
    if ($kids) {
        $ph = implode(',', array_fill(0, count($kids), '?'));
        $st = $pdo->prepare(
            "SELECT id, name, role_code FROM people WHERE status = 'active' AND role_code IN ({$ph}) ORDER BY name LIMIT 500"
        );
        $st->execute($kids);
        $people = $st->fetchAll();
    }
}

$roles = role_list();
$canAssign = $isAdmin || (role_children_map()[$user['role_code']] ?? []) !== [];
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tasks — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $me = $user; $pageTitle = 'Tasks'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <?php
      $taskFilterActive = filter_active_count($filters, [
          'scope' => 'all',
          'status' => '',
          'biz' => '',
          'role' => '',
          'assignee_id' => 0,
          'assignor_id' => 0,
          'q' => '',
          'due_from' => '',
          'due_to' => '',
          'village' => '',
      ]);
      if ($perPage !== 20) {
          $taskFilterActive++;
      }
    ?>
    <div class="toolbar-row">
      <div>
        <h1 style="margin:0">Tasks</h1>
        <p class="muted" style="margin:0">सर्व कामे · category filter<?= $isAdmin ? ' · Admin' : '' ?></p>
      </div>
      <?php filter_toolbar('fdTasks', $taskFilterActive, 'tasks.php'); ?>
    </div>

    <div class="stat-row">
      <div class="stat"><b><?= (int) $total ?></b><span>एकूण tasks</span></div>
      <div class="stat"><b><?= (int) ($counts['new'] ?? 0) ?></b><span>Open</span></div>
      <div class="stat"><b><?= (int) ($counts['in_progress'] ?? 0) ?></b><span>In Progress</span></div>
      <div class="stat warn"><b><?= (int) ($counts['stuck'] ?? 0) ?></b><span>Pending</span></div>
    </div>

    <?php if ($canAssign): ?>
      <?php $priorities = task_priorities(); ?>
      <h2 id="assign" style="font-size:1.1rem;margin:0 0 10px">नवीन काम द्या</h2>
      <form id="form_assign" class="cascade" style="margin-bottom:18px">
        <div class="grid-2">
          <div class="field">
            <label for="assign_assignee_id">कोणाला *</label>
            <select id="assignee_id" required>
              <option value="">लोड...</option>
            </select>
          </div>
          <div class="field">
            <label for="priority">Priority</label>
            <select id="priority">
              <?php foreach ($priorities as $pc => $pl): ?>
                <option value="<?= e($pc) ?>" <?= $pc === 'normal' ? 'selected' : '' ?>><?= e($pl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="start_date">सुरू दिनांक</label>
            <input type="date" id="start_date">
          </div>
          <div class="field">
            <label for="due_date">मुदत</label>
            <input type="date" id="due_date">
          </div>
          <div class="field" style="grid-column:1/-1">
            <label for="title">कामाचे शीर्षक *</label>
            <input type="text" id="title" required maxlength="255">
          </div>
          <div class="field" style="grid-column:1/-1">
            <label for="detail">Instructions / तपशील</label>
            <textarea id="detail" rows="3"></textarea>
          </div>
        </div>
        <p class="muted" id="assign_msg" style="margin:10px 0 0"></p>
        <button class="btn" type="submit" style="margin-top:12px">काम द्या</button>
      </form>
    <?php endif; ?>

    <?php filter_drawer_begin('fdTasks', 'Tasks फिल्टर'); ?>
    <form method="get" class="filter-drawer-form" id="task_filters">
      <input type="hidden" name="page" value="1">
      <div class="filter-drawer-fields">
        <div class="field">
          <label for="scope">यादी</label>
          <select id="scope" name="scope">
            <option value="all" <?= $filters['scope'] === 'all' ? 'selected' : '' ?>>सर्व (दृश्य)</option>
            <option value="mine" <?= $filters['scope'] === 'mine' ? 'selected' : '' ?>>माझी कामे</option>
            <option value="given" <?= $filters['scope'] === 'given' ? 'selected' : '' ?>>मी दिलेली</option>
            <option value="team" <?= $filters['scope'] === 'team' ? 'selected' : '' ?>>टीमची</option>
          </select>
        </div>
        <div class="field">
          <label for="status">स्थिती</label>
          <select id="status" name="status">
            <option value="">-- सर्व --</option>
            <?php foreach ($statuses as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $filters['status'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="biz">व्यवसाय श्रेणी</label>
          <select id="biz" name="biz">
            <option value="">-- सर्व --</option>
            <?php foreach ($bizList as $b): ?>
              <option value="<?= e($b['code']) ?>" <?= $filters['biz'] === $b['code'] ? 'selected' : '' ?>>
                <?= e($b['name_mr']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="role">पद (assignee)</label>
          <select id="role" name="role">
            <option value="">-- सर्व --</option>
            <?php foreach ($roles as $r): ?>
              <option value="<?= e($r['code']) ?>" <?= $filters['role'] === $r['code'] ? 'selected' : '' ?>>
                <?= e($r['name_full'] ?? $r['code']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="filter_assignee_id">User (ज्याला दिले)</label>
          <select id="filter_assignee_id" name="assignee_id">
            <option value="0">-- सर्व --</option>
            <?php foreach ($people as $p): ?>
              <option value="<?= (int) $p['id'] ?>" <?= $filters['assignee_id'] === (int) $p['id'] ? 'selected' : '' ?>>
                <?= e($p['name']) ?> · <?= e($p['role_code']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="assignor_id">देणारे</label>
          <select id="assignor_id" name="assignor_id">
            <option value="0">-- सर्व --</option>
            <?php if ($isAdmin): ?>
              <?php
              $assignors = $pdo->query(
                  "SELECT DISTINCT o.id, o.name, o.role_code FROM tasks t
                   JOIN people o ON o.id = t.assignor_id
                   ORDER BY o.name LIMIT 300"
              )->fetchAll();
              foreach ($assignors as $p):
              ?>
                <option value="<?= (int) $p['id'] ?>" <?= $filters['assignor_id'] === (int) $p['id'] ? 'selected' : '' ?>>
                  <?= e($p['name']) ?> · <?= e($p['role_code']) ?>
                </option>
              <?php endforeach; ?>
            <?php else: ?>
              <option value="<?= (int) $user['id'] ?>" <?= $filters['assignor_id'] === (int) $user['id'] ? 'selected' : '' ?>>
                मी (<?= e($user['name']) ?>)
              </option>
            <?php endif; ?>
          </select>
        </div>
        <div class="field">
          <label for="due_from">मुदत पासून</label>
          <input type="date" id="due_from" name="due_from" value="<?= e($filters['due_from']) ?>">
        </div>
        <div class="field">
          <label for="due_to">मुदत पर्यंत</label>
          <input type="date" id="due_to" name="due_to" value="<?= e($filters['due_to']) ?>">
        </div>
        <div class="field">
          <label for="village">गाव</label>
          <input type="text" id="village" name="village" value="<?= e($filters['village']) ?>" placeholder="नाव / LGD">
        </div>
        <div class="field">
          <label for="q">शोध</label>
          <input type="search" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="शीर्षक / नाव / मोबाईल">
        </div>
        <div class="field">
          <label for="per_page">प्रति पृष्ठ</label>
          <select id="per_page" name="per_page">
            <?php foreach ([10, 20, 50, 100] as $n): ?>
              <option value="<?= $n ?>" <?= $perPage === $n ? 'selected' : '' ?>><?= $n ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="filter-drawer-actions">
        <button class="btn" type="submit">लागू करा</button>
        <a class="btn secondary" href="tasks.php">Reset</a>
      </div>
    </form>
    <?php filter_drawer_end(); ?>

    <?php
      $tasksQuery = array_merge($filters, ['per_page' => $perPage]);
    ?>
    <?php if (!$items): ?>
      <div class="alert ok">
        <p>या filter मध्ये task नाही.</p>
        <?php if ($canAssign): ?>
          <p><a href="#assign">वरून काम द्या</a></p>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <?php
        render_list_bar(
            page_range_label($total, $page, $perPage) . ' · पृष्ठ ' . $page . '/' . $pages,
            'tasks.php?' . page_qs($tasksQuery, ['export' => 'csv'])
        );
      ?>
      <div class="table-scroll">
        <table class="table xsheet data-dense">
          <thead>
            <tr>
              <th>#</th>
              <th>शीर्षक</th>
              <th>स्थिती</th>
              <th>Category</th>
              <th>ज्याला</th>
              <th>पद</th>
              <th>देणारे</th>
              <th>गाव</th>
              <th>मुदत</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($items as $t): ?>
              <tr>
                <td><?= (int) $t['id'] ?></td>
                <td><strong><?= e($t['title']) ?></strong></td>
                <td><span class="pill status-<?= e($t['status']) ?>"><?= e($statuses[$t['status']] ?? $t['status']) ?></span></td>
                <td><?= e(!empty($t['assignee_biz']) ? ($bizMap[$t['assignee_biz']] ?? $t['assignee_biz']) : '—') ?></td>
                <td>
                  <a href="profile.php?id=<?= (int) $t['assignee_id'] ?>"><?= e($t['assignee_name']) ?></a>
                  <?php if (!empty($t['assignee_mobile'])): ?>
                    <div class="muted mobile-display" style="font-size:0.85rem"><?= e(format_mobile($t['assignee_mobile'])) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= e($t['assignee_role_full'] ?? $t['assignee_role']) ?></td>
                <td><?= e($t['assignor_name']) ?> <span class="muted">(<?= e($t['assignor_role']) ?>)</span></td>
                <td><?= e($t['assignee_village'] ?? '—') ?></td>
                <td><?= e($t['due_date'] ?? '—') ?></td>
                <td><a class="btn" style="padding:6px 10px;font-size:0.85rem" href="task.php?id=<?= (int) $t['id'] ?>">Open</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pager('tasks.php', $tasksQuery, $page, $pages); ?>
    <?php endif; ?>
  </main>
  <?php if ($canAssign): ?>
  <script>
    window.GM_HOME = { canAssign: true, meId: <?= (int) $user['id'] ?> };
  </script>
  <script src="assets/csrf.js?v=1"></script>
  <script src="assets/assign.js?v=3"></script>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
