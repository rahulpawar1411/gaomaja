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
$flash = '';
$flashErr = '';
$statuses = task_statuses();

$filter = trim((string) ($_GET['status'] ?? 'all'));
if ($filter !== 'all' && !task_status_valid($filter)) {
    $filter = 'all';
}

$editId = $canUpdate ? (int) ($_GET['edit'] ?? 0) : 0;
$edit = $editId > 0 ? project_get($pdo, $editId) : null;
if ($editId > 0 && !$edit) {
    $editId = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $page = max(1, (int) ($_POST['page'] ?? $_GET['page'] ?? 1));
    $redir = 'projects.php?status=' . urlencode($filter) . '&page=' . $page;

    if ($canCreate && $action === 'create_project') {
        $res = project_create(
            $pdo,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['note'] ?? ''),
            (string) ($_POST['status'] ?? 'open'),
            (int) ($me['id'] ?? 0)
        );
        if (!empty($res['ok'])) {
            header('Location: project_view.php?id=' . (int) $res['id'] . '&created=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to save the project.';
    }

    if ($canUpdate && $action === 'update_project') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = project_update(
            $pdo,
            $id,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['note'] ?? ''),
            (string) ($_POST['status'] ?? 'open')
        );
        if (!empty($res['ok'])) {
            header('Location: ' . $redir . '&updated=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to update the project.';
        $edit = project_get($pdo, $id);
        $editId = $id;
    }

    if ($canDelete && $action === 'delete_project') {
        project_delete($pdo, (int) ($_POST['id'] ?? 0));
        header('Location: ' . $redir . '&deleted=1');
        exit;
    }
}

if (isset($_GET['updated'])) {
    $flash = 'Project updated.';
}
if (isset($_GET['deleted'])) {
    $flash = 'Project deleted.';
}

$projectTotal = projects_count($pdo, $filter, $seeAll, (int) ($me['id'] ?? 0));
$pager = pager_state($projectTotal, pager_request_page());
$projects = projects_list($pdo, $filter, $seeAll, (int) ($me['id'] ?? 0), $pager['per_page'], $pager['offset']);
$stats = tm_dashboard_stats($pdo, $seeAll, (int) ($me['id'] ?? 0));
$isEdit = $edit !== null;
$formName = (string) ($edit['name'] ?? $_POST['name'] ?? '');
$formNote = (string) ($edit['note'] ?? $_POST['note'] ?? '');
$formStatus = (string) ($edit['status'] ?? $_POST['status'] ?? 'open');
$formOpen = ($canUpdate && $isEdit) || ($flashErr !== '' && (($canCreate && ($_POST['action'] ?? '') === 'create_project') || ($canUpdate && ($_POST['action'] ?? '') === 'update_project')));
$listQuery = ['status' => $filter];

function projects_filter_url(string $status, int $page = 1): string
{
    return 'projects.php?status=' . urlencode($status) . '&page=' . max(1, $page);
}

function projects_list_url(string $status, int $page): string
{
    return projects_filter_url($status, $page);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Projects — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="page-projects">
  <?php $pageTitle = 'Projects / Tasks'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap tm-page">
    <header class="tm-hero">
      <div>
        <p class="tm-kicker">Task manager</p>
        <h2><?= $seeAll ? 'All projects' : 'Assigned projects' ?></h2>
        <p><?= $canCreate ? 'Review the project list below. Use New project in the top right to create a project.' : ($seeAll ? 'Review the project list below.' : 'Open a project that includes you in To or CC, then submit a daily update.') ?></p>
      </div>
      <?php if ($canCreate): ?>
        <div class="tm-hero-side">
          <button type="button" class="btn" id="project_form_open">New project</button>
        </div>
      <?php endif; ?>
    </header>

    <div class="tm-stats">
      <div class="tm-stat"><strong><?= (int) $stats['projects'] ?></strong><span>Projects</span></div>
      <div class="tm-stat"><strong><?= (int) $stats['tasks'] ?></strong><span>Tasks</span></div>
      <div class="tm-stat is-hot"><strong><?= (int) $stats['hot'] ?></strong><span>Urgent / High</span></div>
      <div class="tm-stat is-late"><strong><?= (int) $stats['overdue'] ?></strong><span>Overdue</span></div>
      <div class="tm-stat is-done"><strong><?= (int) $stats['done'] ?></strong><span>Completed</span></div>
    </div>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="tm-panel">
      <div class="tm-panel-head">
        <h3><?= $seeAll ? 'All projects' : 'My projects' ?></h3>
        <div class="tm-filters">
          <a href="<?= e(projects_filter_url('all')) ?>" class="<?= $filter === 'all' ? 'is-active' : '' ?>">All</a>
          <?php foreach ($statuses as $key => $label): ?>
            <a href="<?= e(projects_filter_url($key)) ?>" class="<?= $filter === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if (!$projects): ?>
        <div class="tm-empty">
          <strong>No projects yet</strong>
          <p><?php
            if (!$seeAll) {
                echo 'A project will appear here after you are added to a task in To or CC.';
            } elseif ($filter !== 'all') {
                echo 'No projects match this status. Select All to view every project.';
            } else {
                echo 'Use New project in the top right. Then add tasks inside the project.';
            }
          ?></p>
        </div>
      <?php else: ?>
        <div class="tm-project-list-wrap">
          <table class="tm-project-list">
            <thead>
              <tr>
                <th>Project</th>
                <th>Status</th>
                <th>Tasks</th>
                <th>Progress</th>
                <th>Last update</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($projects as $p): ?>
                <?php
                  $total = (int) $p['task_count'];
                  $done = (int) $p['done_count'];
                  $pct = tm_progress($done, $total);
                  $pid = (int) $p['id'];
                ?>
                <tr class="status-<?= e((string) $p['status']) ?>">
                  <td data-label="Project">
                    <a class="tm-project-name" href="project_view.php?id=<?= $pid ?>"><?= e((string) $p['name']) ?></a>
                    <?php if (trim((string) ($p['note'] ?? '')) !== ''): ?>
                      <small><?= e((string) $p['note']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td data-label="Status">
                    <span class="tm-pill tm-pill-<?= e((string) $p['status']) ?>"><?= e(task_status_label((string) $p['status'])) ?></span>
                  </td>
                  <td data-label="Tasks">
                    <strong><?= $done ?>/<?= $total ?></strong>
                    <?php if ((int) $p['hot_count'] > 0): ?><span class="is-hot"><?= (int) $p['hot_count'] ?> urgent/high</span><?php endif; ?>
                    <?php if ((int) $p['overdue_count'] > 0): ?><span class="is-late"><?= (int) $p['overdue_count'] ?> overdue</span><?php endif; ?>
                  </td>
                  <td data-label="Progress">
                    <div class="tm-progress" title="<?= $done ?> / <?= $total ?> tasks complete">
                      <span style="width: <?= $pct ?>%"></span>
                    </div>
                    <small><?= $pct ?>%</small>
                  </td>
                  <td data-label="Last update">
                    <?= !empty($p['last_update']) ? e(substr((string) $p['last_update'], 0, 16)) : '—' ?>
                  </td>
                  <td data-label="Action">
                    <div class="tm-card-actions">
                      <a class="btn" href="project_view.php?id=<?= $pid ?>">Open project</a>
                      <?php if ($canUpdate): ?>
                        <a class="btn secondary" href="<?= e(projects_list_url($filter, $pager['page'])) ?>&edit=<?= $pid ?>#project-form">Update</a>
                      <?php endif; ?>
                      <?php if ($canDelete): ?>
                        <form method="post" onsubmit="return confirm('Delete this project and its tasks?');">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="delete_project">
                          <input type="hidden" name="id" value="<?= $pid ?>">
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
        <?php pager_render($pager, 'projects.php', $listQuery, 'project'); ?>
      <?php endif; ?>
    </section>
  </main>

  <?php if ($canCreate || $canUpdate): ?>
  <div class="tm-modal" id="project-form"<?= $formOpen ? '' : ' hidden' ?>>
    <div class="tm-modal-card" role="dialog" aria-modal="true" aria-labelledby="project_form_title">
      <div class="tm-panel-head">
        <h3 id="project_form_title"><?= $isEdit ? 'Update project' : 'New project' ?></h3>
        <button type="button" class="btn secondary" id="project_form_close">Close</button>
      </div>
      <form method="post" class="tm-form" id="projects_form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isEdit ? 'update_project' : 'create_project' ?>">
        <input type="hidden" name="id" value="<?= $isEdit ? (int) ($edit['id'] ?? 0) : 0 ?>">
        <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
        <div class="tm-form-grid">
          <label class="tm-span-2">Project name *
            <input type="text" id="project_name" name="name" required maxlength="255" value="<?= e($formName) ?>" placeholder="e.g. Village survey">
          </label>
          <label>Status
            <select id="project_status" name="status" class="task-status-select task-status-<?= e($formStatus) ?>">
              <?php foreach ($statuses as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $formStatus === $key ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="tm-span-2">Note
            <textarea id="project_note" name="note" rows="2" placeholder="Short project note"><?= e($formNote) ?></textarea>
          </label>
        </div>
        <div class="tm-form-actions">
          <button class="btn<?= $isEdit ? ' orange' : '' ?>" type="submit"><?= $isEdit ? 'Update project' : 'Add project' ?></button>
          <?php if ($isEdit): ?>
            <a class="btn secondary" href="<?= e(projects_list_url($filter, $pager['page'])) ?>">Cancel</a>
          <?php else: ?>
            <button type="button" class="btn secondary" id="project_form_cancel">Cancel</button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
  <script src="assets/projects.js?v=1"></script>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
