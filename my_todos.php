<?php
/**
 * My Tasks — projects only. Open a project, then add its tasks.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('my_tasks');

$pdo = db();
ensure_todo_schema($pdo);

$flash = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_project') {
        $res = todo_project_create(
            $pdo,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['note'] ?? '')
        );
        if (!empty($res['ok'])) {
            // Create → open project → add tasks there
            header('Location: todos.php?project_id=' . (int) $res['id']);
            exit;
        }
        $flashErr = $res['error'] ?? 'Project save failed';
    }

    if ($action === 'archive_project') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            todo_project_archive($pdo, $id);
            $flash = 'Project archived';
        }
    }
}

$projects = todo_projects_list($pdo, true);
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Tasks — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'My Tasks'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <div class="page-hero">
      <h1>My Tasks</h1>
      <p class="muted">1) Project banao / open &nbsp;→&nbsp; 2) Us project ke under Task add karo</p>
    </div>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="ux-panel" id="projects">
      <div class="ux-panel-head">
        <h2>Projects</h2>
        <span class="muted"><?= count($projects) ?> active</span>
      </div>
      <div style="padding:16px">
        <form method="post" class="cascade" style="padding:0;border:0;box-shadow:none;background:transparent;margin-bottom:16px">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_project">
          <div class="field">
            <label for="name">New project *</label>
            <input type="text" id="name" name="name" required maxlength="191" placeholder="e.g. Website / GaoMaja">
          </div>
          <div class="field">
            <label for="pnote">Note</label>
            <input type="text" id="pnote" name="note" maxlength="500" placeholder="Optional">
          </div>
          <button class="btn" type="submit">Create &amp; open project</button>
        </form>

        <?php if (!$projects): ?>
          <p class="muted" style="margin:0">Abhi koi project nahi. Upar se banao, phir uske under tasks add karo.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table" style="margin:0;border:0;box-shadow:none">
              <thead>
                <tr>
                  <th>Project</th>
                  <th>Pending tasks</th>
                  <th>Total tasks</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($projects as $p): ?>
                  <tr>
                    <td>
                      <strong><?= e($p['name']) ?></strong>
                      <?php if (!empty($p['note'])): ?>
                        <div class="muted" style="font-size:12px"><?= e($p['note']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td><span class="pill"><?= (int) $p['open_cnt'] ?></span></td>
                    <td><?= (int) $p['total_cnt'] ?></td>
                    <td style="white-space:nowrap">
                      <a class="btn" href="todos.php?project_id=<?= (int) $p['id'] ?>">View</a>
                      <form method="post" style="display:inline" onsubmit="return confirm('Archive project?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="archive_project">
                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <button class="btn secondary" type="submit">Archive</button>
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
