<?php
/**
 * Logged-in user — assigned Other Tasks + daily updates.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('other_tasks_assigned');

$pdo = db();
ensure_todo_schema($pdo);

$userId = auth_task_user_id();
$statuses = todo_statuses();
$filter = trim((string) ($_GET['status'] ?? 'all'));
if ($filter !== 'all' && !todo_status_valid($filter)) {
    $filter = 'all';
}

$statusArg = $filter === 'all' ? null : $filter;
$items = other_tasks_list($pdo, $statusArg, $userId);
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Assigned Tasks — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'My Assigned Tasks'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">User</p>
        <h1 class="gm-page-title">My Assigned Tasks</h1>
        <p class="gm-page-desc"><?= e(auth_display_name()) ?> — daily update submit karo</p>
      </div>
    </header>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>Tasks</h2>
        <span class="task-status-filters">
          <a class="<?= $filter === 'all' ? 'is-active' : '' ?>" href="?status=all">All</a>
          <?php foreach ($statuses as $code => $label): ?>
            <a class="task-status-<?= e($code) ?><?= $filter === $code ? ' is-active' : '' ?>" href="?status=<?= e(urlencode($code)) ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </span>
      </div>
      <div style="padding:16px">
        <?php if (!$items): ?>
          <p class="muted" style="margin:0">Abhi koi assigned task nahi.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table" style="margin:0;border:0;box-shadow:none">
              <thead>
                <tr>
                  <th>Status</th>
                  <th>Task</th>
                  <th>Due</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $it): ?>
                  <?php $st = (string) ($it['status'] ?? 'open'); ?>
                  <tr>
                    <td><span class="task-status-<?= e($st) ?>"><?= e(todo_status_label($st)) ?></span></td>
                    <td>
                      <strong><?= e($it['title']) ?></strong>
                      <?php if (!empty($it['note'])): ?>
                        <div class="muted" style="font-size:12px"><?= e($it['note']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="muted"><?= e((string) ($it['due_date'] ?? '—')) ?></td>
                    <td>
                      <a class="btn" href="other_todo_view.php?id=<?= (int) $it['id'] ?>">Daily update</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
