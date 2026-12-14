<?php
/**
 * TODOs inside one project — simple statuses.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('my_tasks');

$pdo = db();
ensure_todo_schema($pdo);

$projectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
$project = $projectId > 0 ? todo_project_get($pdo, $projectId) : null;

if (!$project) {
    header('Location: my_todos.php');
    exit;
}

$flashErr = '';
$statuses = todo_statuses();
$filter = trim((string) ($_GET['status'] ?? 'all'));
if ($filter !== 'all' && !todo_status_valid($filter)) {
    $filter = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $pid = (int) ($_POST['project_id'] ?? 0);

    if ($action === 'add') {
        $res = todo_item_add(
            $pdo,
            $pid,
            (string) ($_POST['title'] ?? ''),
            (string) ($_POST['note'] ?? ''),
            (string) ($_POST['due_date'] ?? ''),
            (string) ($_POST['status'] ?? 'open')
        );
        if (!empty($res['ok'])) {
            header('Location: todos.php?project_id=' . $pid . '&status=' . urlencode($filter));
            exit;
        }
        $flashErr = $res['error'] ?? 'Add failed';
    }

    if ($action === 'set_status') {
        $id = (int) ($_POST['id'] ?? 0);
        todo_item_set_status($pdo, $id, (string) ($_POST['status'] ?? 'open'));
        header('Location: todos.php?project_id=' . $pid . '&status=' . urlencode($filter));
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        todo_item_delete($pdo, $id);
        header('Location: todos.php?project_id=' . $pid . '&status=' . urlencode($filter));
        exit;
    }
}

$statusArg = $filter === 'all' ? null : $filter;
$items = todo_items_list($pdo, $projectId, $statusArg);
$counts = todo_status_counts($pdo, $projectId);
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($project['name']) ?> — Tasks</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = (string) $project['name']; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <nav class="gm-breadcrumb" aria-label="Breadcrumb">
      <a href="my_todos.php">My Tasks</a>
      <span class="gm-bc-sep" aria-hidden="true">/</span>
      <span class="gm-bc-current"><?= e($project['name']) ?></span>
    </nav>

    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Project</p>
        <h1 class="gm-page-title"><?= e($project['name']) ?></h1>
        <?php if (!empty($project['note'])): ?>
          <p class="gm-page-desc"><?= e($project['note']) ?></p>
        <?php else: ?>
          <p class="gm-page-desc">Tasks for this project</p>
        <?php endif; ?>
      </div>
      <div class="gm-page-head-actions">
        <a class="btn secondary" href="my_todos.php">Back to projects</a>
        <a class="btn" href="#add-task">Add task</a>
      </div>
    </header>

    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <div class="stat-row admin-stats gm-task-stats" style="margin-bottom:16px">
      <div class="stat"><b><?= (int) array_sum($counts) ?></b><span>Total</span></div>
      <div class="stat"><b class="task-status-open"><?= (int) $counts['open'] ?></b><span class="task-status-open">Open</span></div>
      <div class="stat"><b class="task-status-urgent"><?= (int) $counts['urgent'] ?></b><span class="task-status-urgent">Urgent</span></div>
      <div class="stat"><b class="task-status-high"><?= (int) $counts['high'] ?></b><span class="task-status-high">High priority</span></div>
      <div class="stat"><b class="task-status-completed"><?= (int) $counts['completed'] ?></b><span class="task-status-completed">Completed</span></div>
    </div>

    <section class="ux-panel" id="add-task">
      <div class="ux-panel-head">
        <h2>Add task</h2>
        <span class="muted">New task in this project</span>
      </div>
      <div style="padding:16px">
        <form method="post" class="cascade gm-task-form" style="padding:0;border:0;box-shadow:none;background:transparent">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">
          <div class="gm-task-form-grid">
            <div class="field gm-task-form-title">
              <label for="title">Task title *</label>
              <input type="text" id="title" name="title" required maxlength="255" placeholder="What needs to be done?">
            </div>
            <div class="field">
              <label for="status">Status</label>
              <select id="status" name="status" class="task-status-select task-status-open" onchange="this.className='task-status-select task-status-'+this.value">
                <?php foreach ($statuses as $code => $label): ?>
                  <option class="task-status-<?= e($code) ?>" value="<?= e($code) ?>"<?= $code === 'open' ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="due_date">Due date</label>
              <input type="date" id="due_date" name="due_date">
            </div>
            <div class="field gm-task-form-note">
              <label for="note">Note</label>
              <input type="text" id="note" name="note" maxlength="500" placeholder="Optional details">
            </div>
          </div>
          <div class="gm-task-form-actions">
            <button class="btn" type="submit">Add task</button>
          </div>
        </form>
      </div>
    </section>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>Tasks</h2>
        <span class="task-status-filters">
          <a class="<?= $filter === 'all' ? 'is-active' : '' ?>" href="?project_id=<?= (int) $projectId ?>&status=all">All</a>
          <?php foreach ($statuses as $code => $label): ?>
            <a class="task-status-<?= e($code) ?><?= $filter === $code ? ' is-active' : '' ?>" href="?project_id=<?= (int) $projectId ?>&status=<?= e(urlencode($code)) ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </span>
      </div>
      <div style="padding:16px">
        <?php if (!$items): ?>
          <p class="muted" style="margin:0">No tasks in this filter. Add a task above.</p>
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
                  <?php
                    $st = (string) ($it['status'] ?? 'open');
                    $isDone = $st === 'completed';
                  ?>
                  <tr>
                    <td>
                      <form method="post" style="margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">
                        <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                        <select class="task-status-select task-status-<?= e($st) ?>" name="status" onchange="this.form.submit()">
                          <?php foreach ($statuses as $code => $label): ?>
                            <option class="task-status-<?= e($code) ?>" value="<?= e($code) ?>"<?= $st === $code ? ' selected' : '' ?>><?= e($label) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </form>
                    </td>
                    <td>
                      <strong style="<?= $isDone ? 'text-decoration:line-through;opacity:.7' : '' ?>">
                        <?= e($it['title']) ?>
                      </strong>
                      <?php if (!empty($it['note'])): ?>
                        <div class="muted" style="font-size:12px"><?= e($it['note']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="muted"><?= e((string) ($it['due_date'] ?? '—')) ?></td>
                    <td style="white-space:nowrap">
                      <a class="btn" href="todo_view.php?id=<?= (int) $it['id'] ?>">View</a>
                      <form method="post" style="display:inline" onsubmit="return confirm('Delete Task?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">
                        <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                        <button class="btn secondary" type="submit">Delete</button>
                      </form>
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
