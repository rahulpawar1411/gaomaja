<?php
/**
 * Other Tasks — standalone tasks with user assignment.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('other_tasks_manage');

$pdo = db();
ensure_todo_schema($pdo);

$flashErr = '';
$statuses = todo_statuses();
$users = task_users_list($pdo, true, true);

$filter = trim((string) ($_GET['status'] ?? 'all'));
if ($filter !== 'all' && !todo_status_valid($filter)) {
    $filter = 'all';
}

$userFilter = (int) ($_GET['user'] ?? 0);
if ($userFilter > 0 && !task_user_get($pdo, $userFilter)) {
    $userFilter = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $redir = 'other_todos.php?status=' . urlencode($filter);
    if ($userFilter > 0) {
        $redir .= '&user=' . $userFilter;
    }

    if ($action === 'add') {
        $assignId = (int) ($_POST['assigned_user_id'] ?? 0);
        $res = other_task_add(
            $pdo,
            (string) ($_POST['title'] ?? ''),
            (string) ($_POST['note'] ?? ''),
            (string) ($_POST['due_date'] ?? ''),
            (string) ($_POST['status'] ?? 'open'),
            $assignId > 0 ? $assignId : null
        );
        if (!empty($res['ok'])) {
            header('Location: ' . $redir);
            exit;
        }
        $flashErr = $res['error'] ?? 'Add failed';
    }

    if ($action === 'set_status') {
        $id = (int) ($_POST['id'] ?? 0);
        other_task_set_status($pdo, $id, (string) ($_POST['status'] ?? 'open'));
        header('Location: ' . $redir);
        exit;
    }

    if ($action === 'set_assignee') {
        $id = (int) ($_POST['id'] ?? 0);
        $assignId = (int) ($_POST['assigned_user_id'] ?? 0);
        other_task_set_assignee($pdo, $id, $assignId > 0 ? $assignId : null);
        header('Location: ' . $redir);
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        other_task_delete($pdo, $id);
        header('Location: ' . $redir);
        exit;
    }
}

$statusArg = $filter === 'all' ? null : $filter;
$items = other_tasks_list($pdo, $statusArg, $userFilter > 0 ? $userFilter : null);
$counts = other_tasks_status_counts($pdo);

function other_todos_filter_qs(string $status, int $userId): string
{
    $q = 'status=' . urlencode($status);
    if ($userId > 0) {
        $q .= '&user=' . $userId;
    }
    return $q;
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Other Tasks — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Other Tasks'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Tasks</p>
        <h1 class="gm-page-title">Other Tasks</h1>
      </div>
      <div class="gm-page-head-actions">
        <a class="btn secondary" href="users.php">Manage users</a>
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
      </div>
      <div style="padding:16px">
        <form method="post" class="cascade gm-task-form" style="padding:0;border:0;box-shadow:none;background:transparent">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <div class="gm-task-form-grid">
            <div class="field gm-task-form-title">
              <label for="title">Task title *</label>
              <input type="text" id="title" name="title" required maxlength="255" placeholder="What needs to be done?">
            </div>
            <div class="field">
              <label for="assigned_user_id">Assign to *</label>
              <select id="assigned_user_id" name="assigned_user_id" required>
                <option value="">— Select user —</option>
                <?php foreach ($users as $u): ?>
                  <option value="<?= (int) $u['id'] ?>"><?= e($u['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if (!$users): ?>
                <p class="muted" style="margin:6px 0 0;font-size:12px">
                  Pehle <a href="users.php">Users</a> mein user add karo.
                </p>
              <?php endif; ?>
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
            <button class="btn" type="submit"<?= !$users ? ' disabled' : '' ?>>Add task</button>
          </div>
        </form>
      </div>
    </section>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>Tasks</h2>
        <span class="task-status-filters">
          <a class="<?= $filter === 'all' ? 'is-active' : '' ?>" href="?<?= e(other_todos_filter_qs('all', $userFilter)) ?>">All</a>
          <?php foreach ($statuses as $code => $label): ?>
            <a class="task-status-<?= e($code) ?><?= $filter === $code ? ' is-active' : '' ?>" href="?<?= e(other_todos_filter_qs($code, $userFilter)) ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </span>
      </div>
      <div style="padding:16px">
        <?php if ($users): ?>
          <form method="get" class="gm-user-filter" style="margin-bottom:14px;display:flex;gap:8px;align-items:end;flex-wrap:wrap">
            <input type="hidden" name="status" value="<?= e($filter) ?>">
            <div class="field" style="margin:0;min-width:200px">
              <label for="user">Filter by user</label>
              <select id="user" name="user" onchange="this.form.submit()">
                <option value="0">All users</option>
                <?php foreach ($users as $u): ?>
                  <option value="<?= (int) $u['id'] ?>"<?= $userFilter === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </form>
        <?php endif; ?>

        <?php if (!$items): ?>
          <p class="muted" style="margin:0">No tasks in this filter. Add a task above.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table" style="margin:0;border:0;box-shadow:none">
              <thead>
                <tr>
                  <th>Status</th>
                  <th>Task</th>
                  <th>Assigned to</th>
                  <th>Due</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $it): ?>
                  <?php
                    $st = (string) ($it['status'] ?? 'open');
                    $isDone = $st === 'completed';
                    $aid = (int) ($it['assigned_user_id'] ?? 0);
                  ?>
                  <tr>
                    <td>
                      <form method="post" style="margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_status">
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
                    <td>
                      <form method="post" style="margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_assignee">
                        <input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
                        <select name="assigned_user_id" onchange="this.form.submit()">
                          <option value="0">— Unassigned —</option>
                          <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"<?= $aid === (int) $u['id'] ? ' selected' : '' ?>><?= e($u['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </form>
                    </td>
                    <td class="muted"><?= e((string) ($it['due_date'] ?? '—')) ?></td>
                    <td style="white-space:nowrap">
                      <a class="btn" href="other_todo_view.php?id=<?= (int) $it['id'] ?>">View</a>
                      <form method="post" style="display:inline" onsubmit="return confirm('Delete Task?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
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
