<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/pager.php';

auth_require_access('projects.read');

$pdo = auth_boot();
ensure_tasks_schema($pdo);

$me = auth_user();
$isAdmin = auth_is_admin();
$canCreate = auth_can('projects.create');
$canUpdate = auth_can('projects.update');
$canDelete = auth_can('projects.delete');
$seeAll = auth_can_manage_projects();
$projectId = (int) ($_GET['id'] ?? $_POST['project_id'] ?? 0);
$project = $projectId > 0 ? project_get($pdo, $projectId) : null;

if (!$project || !project_can_access($pdo, $project, $me ?? [])) {
    header('Location: projects.php');
    exit;
}

$flash = '';
$flashErr = '';
$statuses = task_statuses();
$users = ($canCreate || $canUpdate) ? task_assignable_users($pdo) : [];

$filter = trim((string) ($_GET['status'] ?? 'all'));
if ($filter !== 'all' && !task_status_valid($filter)) {
    $filter = 'all';
}

$editId = $canUpdate ? (int) ($_GET['edit'] ?? 0) : 0;
$edit = $editId > 0 ? task_get($pdo, $editId) : null;
if ($edit && (int) ($edit['project_id'] ?? 0) !== $projectId) {
    $edit = null;
    $editId = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $page = max(1, (int) ($_POST['page'] ?? $_GET['page'] ?? 1));
    $redir = 'project_view.php?id=' . $projectId . '&status=' . urlencode($filter) . '&page=' . $page;

    if ($canCreate && $action === 'create_task') {
        $res = task_create(
            $pdo,
            $projectId,
            (string) ($_POST['title'] ?? ''),
            (string) ($_POST['note'] ?? ''),
            (string) ($_POST['status'] ?? 'open'),
            (string) ($_POST['due_date'] ?? ''),
            task_id_list($_POST['to_user_ids'] ?? []),
            task_id_list($_POST['cc_user_ids'] ?? []),
            (int) ($me['id'] ?? 0),
            task_location_from_input($_POST)
        );
        if (!empty($res['ok'])) {
            header('Location: project_view.php?id=' . $projectId . '&status=' . urlencode($filter) . '&page=1&saved=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to save the task.';
    }

    if ($canUpdate && $action === 'update_task') {
        $id = (int) ($_POST['id'] ?? 0);
        $task = task_get($pdo, $id);
        if (!$task || (int) $task['project_id'] !== $projectId) {
            $flashErr = 'Task not found.';
        } else {
            $res = task_update(
                $pdo,
                $id,
                (string) ($_POST['title'] ?? ''),
                (string) ($_POST['note'] ?? ''),
                (string) ($_POST['status'] ?? 'open'),
                (string) ($_POST['due_date'] ?? ''),
                task_id_list($_POST['to_user_ids'] ?? []),
                task_id_list($_POST['cc_user_ids'] ?? []),
                task_location_from_input($_POST)
            );
            if (!empty($res['ok'])) {
                header('Location: ' . $redir . '&updated=1');
                exit;
            }
            $flashErr = $res['error'] ?? 'Unable to update the task.';
            $edit = task_get($pdo, $id);
            $editId = $id;
        }
    }

    if ($canDelete && $action === 'delete_task') {
        $id = (int) ($_POST['id'] ?? 0);
        $task = task_get($pdo, $id);
        if ($task && (int) $task['project_id'] === $projectId) {
            task_delete($pdo, $id);
        }
        header('Location: ' . $redir . '&deleted=1');
        exit;
    }
}

if (isset($_GET['created'])) {
    $flash = 'Project created. Use New task in the top right to add the first task.';
}
if (isset($_GET['saved'])) {
    $flash = 'Task added.';
}
if (isset($_GET['updated'])) {
    $flash = 'Task updated.';
}
if (isset($_GET['deleted'])) {
    $flash = 'Task deleted.';
}

$taskTotal = tasks_count($pdo, $projectId, $filter, (int) ($me['id'] ?? 0), $seeAll);
$pager = pager_state($taskTotal, pager_request_page());
$tasks = tasks_list($pdo, $projectId, $filter, (int) ($me['id'] ?? 0), $seeAll, $pager['per_page'], $pager['offset']);
$allTasks = tasks_list($pdo, $projectId, 'all', (int) ($me['id'] ?? 0), $seeAll);
$listQuery = ['id' => $projectId, 'status' => $filter];
$doneCount = 0;
$hotCount = 0;
$overdueCount = 0;
foreach ($allTasks as $row) {
    if (($row['status'] ?? '') === 'completed') {
        $doneCount++;
    }
    if (in_array((string) ($row['status'] ?? ''), ['urgent', 'high'], true)) {
        $hotCount++;
    }
    if (tm_is_overdue((string) ($row['due_date'] ?? ''), (string) ($row['status'] ?? ''))) {
        $overdueCount++;
    }
}
$totalCount = count($allTasks);
$pct = tm_progress($doneCount, $totalCount);

$isEdit = $edit !== null;
$formTitle = (string) ($edit['title'] ?? $_POST['title'] ?? '');
$formNote = (string) ($edit['note'] ?? $_POST['note'] ?? '');
$formStatus = (string) ($edit['status'] ?? $_POST['status'] ?? 'open');
$formDue = (string) ($edit['due_date'] ?? $_POST['due_date'] ?? '');
$formTo = [];
$formCc = [];
if ($flashErr !== '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $formTo = task_id_list($_POST['to_user_ids'] ?? []);
    $formCc = task_id_list($_POST['cc_user_ids'] ?? []);
} elseif ($isEdit) {
    foreach (($edit['to_people'] ?? []) as $person) {
        $formTo[] = (int) $person['id'];
    }
    foreach (($edit['cc_people'] ?? []) as $person) {
        $formCc[] = (int) $person['id'];
    }
}
$formLocation = task_location_from_input($flashErr !== '' && $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : ($edit ?? []));
$formOpen = ($canUpdate && $isEdit) || ($flashErr !== '' && (($canCreate && ($_POST['action'] ?? '') === 'create_task') || ($canUpdate && ($_POST['action'] ?? '') === 'update_task')));
$pickerUsers = [];
foreach ($users as $u) {
    $pickerUsers[] = [
        'id' => (int) $u['id'],
        'name' => (string) $u['name'],
        'mobile' => format_mobile((string) $u['mobile']),
    ];
}

function project_tasks_url(int $projectId, string $status, int $page = 1): string
{
    return 'project_view.php?id=' . $projectId . '&status=' . urlencode($status) . '&page=' . max(1, $page);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e((string) $project['name']) ?> — Projects</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="page-project-view" data-api="api/children.php">
  <?php $pageTitle = (string) $project['name']; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap tm-page">
    <p class="tm-crumb"><a href="projects.php">Projects</a> / <?= e((string) $project['name']) ?></p>

    <header class="tm-hero">
      <div>
        <p class="tm-kicker">Project</p>
        <h2><?= e((string) $project['name']) ?></h2>
        <p><?= $canCreate ? 'Tasks for this project are listed below. Use New task, then add people in To and CC.' : 'Open a task where you are in To or CC, then submit a daily update.' ?></p>
        <?php if (trim((string) ($project['note'] ?? '')) !== ''): ?>
          <p class="tm-hero-note"><?= e((string) $project['note']) ?></p>
        <?php endif; ?>
      </div>
      <div class="tm-hero-side">
        <span class="tm-pill tm-pill-<?= e((string) $project['status']) ?>"><?= e(task_status_label((string) $project['status'])) ?></span>
        <a class="btn secondary" href="projects.php">Back to projects</a>
        <?php if ($canUpdate): ?>
          <a class="btn secondary" href="projects.php?edit=<?= (int) $project['id'] ?>#project-form">Update project</a>
        <?php endif; ?>
        <?php if ($canCreate): ?>
          <button type="button" class="btn" id="task_form_open">New task</button>
        <?php endif; ?>
      </div>
    </header>

    <div class="tm-stats">
      <div class="tm-stat"><strong><?= $totalCount ?></strong><span>Tasks</span></div>
      <div class="tm-stat is-hot"><strong><?= $hotCount ?></strong><span>Urgent / High</span></div>
      <div class="tm-stat is-late"><strong><?= $overdueCount ?></strong><span>Overdue</span></div>
      <div class="tm-stat is-done"><strong><?= $doneCount ?></strong><span>Completed · <?= $pct ?>%</span></div>
    </div>
    <div class="tm-progress tm-progress-lg" title="<?= $doneCount ?> / <?= $totalCount ?> complete">
      <span style="width: <?= $pct ?>%"></span>
    </div>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="tm-panel">
        <div class="tm-panel-head">
          <h3>Tasks</h3>
          <div class="tm-filters">
            <a href="<?= e(project_tasks_url($projectId, 'all')) ?>" class="<?= $filter === 'all' ? 'is-active' : '' ?>">All</a>
            <?php foreach ($statuses as $key => $label): ?>
              <a href="<?= e(project_tasks_url($projectId, $key)) ?>" class="<?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
          </div>
        </div>

        <?php if (!$tasks): ?>
          <div class="tm-empty">
            <strong>No tasks in this project</strong>
            <p><?= $canCreate ? 'Use New task in the top right. Add workers in To, and the leader or responsible person in CC.' : 'Tasks will appear here after an administrator adds you in To or CC.' ?></p>
          </div>
        <?php else: ?>
          <div class="tm-task-list-wrap">
            <table class="tm-task-list">
              <thead>
                <tr>
                  <th>Task</th>
                  <th>Status</th>
                  <th>To</th>
                  <th>CC</th>
                  <th>Location</th>
                  <th>Due</th>
                  <th>Updates</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($tasks as $t): ?>
                  <?php
                    $toNames = (string) ($t['to_names'] ?? 'Unassigned');
                    $ccNames = (string) ($t['cc_names'] ?? 'None');
                    $overdue = tm_is_overdue((string) ($t['due_date'] ?? ''), (string) ($t['status'] ?? ''));
                  ?>
                  <tr class="status-<?= e((string) $t['status']) ?><?= $overdue ? ' is-overdue' : '' ?>">
                    <td data-label="Task">
                      <a class="tm-task-name" href="task_view.php?id=<?= (int) $t['id'] ?>"><?= e((string) $t['title']) ?></a>
                      <?php if (trim((string) ($t['note'] ?? '')) !== ''): ?>
                        <small><?= e((string) $t['note']) ?></small>
                      <?php endif; ?>
                    </td>
                    <td data-label="Status">
                      <span class="tm-pill tm-pill-<?= e((string) $t['status']) ?>"><?= e(task_status_label((string) $t['status'])) ?></span>
                    </td>
                    <td data-label="To"><?= e($toNames) ?></td>
                    <td data-label="CC"><?= e($ccNames) ?></td>
                    <td data-label="Location"><?= e(task_location_label($t)) ?></td>
                    <td data-label="Due" class="<?= $overdue ? 'is-late' : '' ?>"><?= e(tm_due_label((string) ($t['due_date'] ?? ''), (string) ($t['status'] ?? ''))) ?></td>
                    <td data-label="Updates"><?= (int) ($t['update_count'] ?? 0) ?></td>
                    <td data-label="Action">
                      <div class="tm-card-actions">
                        <a class="btn" href="task_view.php?id=<?= (int) $t['id'] ?>">Open task</a>
                        <?php if ($canUpdate): ?>
                          <a class="btn secondary" href="<?= e(project_tasks_url($projectId, $filter, $pager['page'])) ?>&edit=<?= (int) $t['id'] ?>#task-form">Update</a>
                        <?php endif; ?>
                        <?php if ($canDelete): ?>
                          <form method="post" onsubmit="return confirm('Delete this task?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_task">
                            <input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>">
                            <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                            <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
                            <button class="btn secondary" type="submit">Delete</button>
                          </form>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php pager_render($pager, 'project_view.php', $listQuery, 'task'); ?>
        <?php endif; ?>
    </section>
  </main>

  <?php if ($canCreate || $canUpdate): ?>
  <div class="tm-modal" id="task-form"<?= $formOpen ? '' : ' hidden' ?>>
    <div class="tm-modal-card" role="dialog" aria-modal="true" aria-labelledby="task_form_title">
      <div class="tm-panel-head">
        <h3 id="task_form_title"><?= $isEdit ? 'Update task' : 'New task' ?></h3>
        <button type="button" class="btn secondary" id="task_form_close">Close</button>
      </div>
      <form method="post" class="tm-form" id="task_create_form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isEdit ? 'update_task' : 'create_task' ?>">
        <input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>">
        <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">
        <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
        <div class="tm-form-stack">
          <label>Task name *
            <input type="text" id="task_title" name="title" required maxlength="255" value="<?= e($formTitle) ?>" placeholder="e.g. Collect forms">
          </label>
          <div class="tm-location">
            <div class="tm-picker-label">
              <strong>Location</strong>
              <small>Select where this work will be done. You can stop at the required level.</small>
            </div>
            <div class="tm-location-grid">
              <?php foreach (task_location_levels() as $level => $label): ?>
                <label><?= e($label) ?>
                  <select id="task_sel_<?= e($level) ?>" name="loc_<?= e($level) ?>" <?= $level === 'region' ? '' : 'disabled' ?>>
                    <option value="">-- Select <?= e($label) ?> --</option>
                  </select>
                </label>
              <?php endforeach; ?>
            </div>
            <p class="tm-location-path" id="task_loc_path">No location selected</p>
          </div>
          <div class="tm-recipients">
            <div class="tm-picker" data-role="to">
              <div class="tm-picker-label">
                <strong>To</strong>
                <small>People who must complete this task</small>
              </div>
              <div class="tm-picker-box">
                <div class="tm-picker-chips"></div>
                <input type="search" class="tm-picker-search" placeholder="Type to search users" autocomplete="off">
              </div>
              <div class="tm-picker-menu" hidden></div>
              <div class="tm-picker-fields">
                <?php foreach ($formTo as $id): ?>
                  <input type="hidden" name="to_user_ids[]" value="<?= (int) $id ?>">
                <?php endforeach; ?>
              </div>
            </div>
            <div class="tm-picker" data-role="cc">
              <div class="tm-picker-label">
                <strong>CC</strong>
                <small>Leader or responsible person copied on this task</small>
              </div>
              <div class="tm-picker-box">
                <div class="tm-picker-chips"></div>
                <input type="search" class="tm-picker-search" placeholder="Type to search users" autocomplete="off">
              </div>
              <div class="tm-picker-menu" hidden></div>
              <div class="tm-picker-fields">
                <?php foreach ($formCc as $id): ?>
                  <input type="hidden" name="cc_user_ids[]" value="<?= (int) $id ?>">
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <label>Status
            <select id="task_status" name="status" class="task-status-select task-status-<?= e($formStatus) ?>">
              <?php foreach ($statuses as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $formStatus === $key ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Due date
            <input type="date" id="task_due" name="due_date" value="<?= e($formDue) ?>">
          </label>
          <label>Note
            <textarea id="task_note" name="note" rows="3"><?= e($formNote) ?></textarea>
          </label>
        </div>
        <div class="tm-form-actions">
          <button class="btn<?= $isEdit ? ' orange' : '' ?>" type="submit"><?= $isEdit ? 'Update task' : 'Add task' ?></button>
          <?php if ($isEdit): ?>
            <a class="btn secondary" href="<?= e(project_tasks_url($projectId, $filter, $pager['page'])) ?>">Cancel</a>
          <?php else: ?>
            <button type="button" class="btn secondary" id="task_form_cancel">Cancel</button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
  <script>
    window.GM_TASK_USERS = <?= json_encode($pickerUsers, JSON_UNESCAPED_UNICODE) ?>;
    window.GM_TASK_TO = <?= json_encode(array_values($formTo)) ?>;
    window.GM_TASK_CC = <?= json_encode(array_values($formCc)) ?>;
    window.GM_TASK_LOCATION = <?= json_encode($formLocation, JSON_UNESCAPED_UNICODE) ?>;
  </script>
  <script src="assets/project-view.js?v=4"></script>
  <script src="assets/task-location.js?v=2"></script>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
