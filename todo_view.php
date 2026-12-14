<?php
/**
 * Single task — daily submissions.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('my_tasks');

$pdo = db();
ensure_todo_schema($pdo);

$itemId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$item = $itemId > 0 ? todo_item_get($pdo, $itemId) : null;

if (!$item) {
    header('Location: my_todos.php');
    exit;
}

$projectId = (int) $item['project_id'];
$project = todo_project_get($pdo, $projectId);
if (!$project) {
    header('Location: my_todos.php');
    exit;
}

$flashErr = '';
$flashOk = '';
$today = date('Y-m-d');
$statuses = todo_statuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'set_status' && $id === $itemId) {
        $res = todo_item_set_status($pdo, $id, (string) ($_POST['status'] ?? 'open'));
        if (!empty($res['ok'])) {
            header('Location: todo_view.php?id=' . $id . '&status=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Could not update status';
    }

    if ($action === 'daily' && $id === $itemId) {
        $workDate = trim((string) ($_POST['work_date'] ?? $today));
        $res = todo_item_daily_submit(
            $pdo,
            $id,
            (string) ($_POST['message'] ?? ''),
            $workDate
        );
        if (!empty($res['ok'])) {
            header('Location: todo_view.php?id=' . $id . '&daily=1#daily');
            exit;
        }
        $flashErr = $res['error'] ?? 'Could not save daily update';
    }

    $item = todo_item_get($pdo, $itemId) ?: $item;
}

if (isset($_GET['daily'])) {
    $flashOk = 'Daily update submitted.';
}
if (isset($_GET['status'])) {
    $flashOk = 'Status updated.';
}

$dailies = todo_item_daily_list($pdo, $itemId);
$todayRow = todo_item_daily_for_date($pdo, $itemId, $today);
$st = (string) ($item['status'] ?? 'open');
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($item['title']) ?> — Task</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = (string) $item['title']; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <nav class="gm-breadcrumb" aria-label="Breadcrumb">
      <a href="my_todos.php">My Tasks</a>
      <span class="gm-bc-sep" aria-hidden="true">/</span>
      <a href="todos.php?project_id=<?= $projectId ?>"><?= e($project['name']) ?></a>
      <span class="gm-bc-sep" aria-hidden="true">/</span>
      <span class="gm-bc-current"><?= e($item['title']) ?></span>
    </nav>

    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Task</p>
        <h1 class="gm-page-title"><?= e($item['title']) ?></h1>
        <div class="gm-page-desc gm-task-head-meta">
          <form method="post" class="gm-task-status-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_status">
            <input type="hidden" name="id" value="<?= (int) $itemId ?>">
            <label class="sr-only" for="task_status">Status</label>
            <select id="task_status" name="status"
                    class="task-status-select task-status-<?= e($st) ?>"
                    onchange="this.className='task-status-select task-status-'+this.value; this.form.submit()">
              <?php foreach ($statuses as $code => $label): ?>
                <option class="task-status-<?= e($code) ?>" value="<?= e($code) ?>"<?= $st === $code ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <span class="gm-task-head-sep" aria-hidden="true">·</span>
          <span><?= e($project['name']) ?></span>
        </div>
      </div>
      <div class="gm-page-head-actions">
        <a class="btn secondary" href="todos.php?project_id=<?= $projectId ?>">Back to tasks</a>
      </div>
    </header>

    <?php if ($flashOk): ?><div class="alert ok"><p><?= e($flashOk) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <div class="gm-task-view-grid" id="daily">
      <section class="ux-panel">
        <div class="ux-panel-head">
          <h2>Daily updates</h2>
          <span class="muted"><?= e(date('d M Y')) ?></span>
        </div>
        <form method="post" class="gm-task-chat-form gm-daily-today" style="border:0">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="daily">
          <input type="hidden" name="id" value="<?= (int) $itemId ?>">
          <div class="gm-daily-today-head">
            <strong>Today’s update</strong>
          </div>
          <div class="field" style="margin:0">
            <label for="work_date">Date</label>
            <input type="date" id="work_date" name="work_date" required value="<?= e($today) ?>">
          </div>
          <div class="field" style="margin:0">
            <label for="message">What did you do?</label>
            <textarea id="message" name="message" rows="6" required maxlength="2000"
                      placeholder="Today’s work / progress…"><?= e((string) ($todayRow['message'] ?? '')) ?></textarea>
          </div>
          <button class="btn" type="submit"><?= $todayRow ? 'Update today’s submission' : 'Submit today’s update' ?></button>
        </form>
      </section>

      <section class="ux-panel">
        <div class="ux-panel-head">
          <h2>All daily submissions</h2>
          <span class="muted"><?= count($dailies) ?> submission<?= count($dailies) === 1 ? '' : 's' ?></span>
        </div>
        <div class="gm-task-chat-list" style="border:0;max-height:520px">
          <?php if (!$dailies): ?>
            <p class="muted" style="margin:0">No daily submissions yet.</p>
          <?php else: ?>
            <?php foreach ($dailies as $d): ?>
              <?php
                $wd = (string) ($d['work_date'] ?? '');
                $isToday = $wd === $today;
                $msg = (string) ($d['message'] ?? '');
                $preview = mb_strlen($msg) > 80 ? mb_substr($msg, 0, 80) . '…' : $msg;
                $dateLabel = $wd !== '' ? date('d M Y', strtotime($wd)) : '—';
              ?>
              <div class="gm-task-chat-msg<?= $isToday ? ' is-today' : '' ?>">
                <div class="gm-task-chat-meta">
                  <strong><?= e($dateLabel) ?></strong>
                  <?php if ($isToday): ?><span class="pill">Today</span><?php endif; ?>
                  <button type="button" class="btn secondary gm-daily-view-btn"
                          data-date="<?= e($dateLabel) ?>"
                          data-submitted="<?= e((string) $d['created_at']) ?>"
                          data-message="<?= e($msg) ?>">View</button>
                </div>
                <div class="gm-task-chat-body muted"><?= e($preview) ?></div>
                <div class="gm-task-chat-meta muted" style="margin-top:6px">
                  Submitted <?= e((string) $d['created_at']) ?>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </div>

    <div class="gm-modal" id="dailyMsgModal" hidden>
      <div class="gm-modal-backdrop" data-close-modal></div>
      <div class="gm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="dailyMsgTitle">
        <div class="gm-modal-head">
          <h2 id="dailyMsgTitle">Daily update</h2>
          <button type="button" class="gm-modal-close" data-close-modal aria-label="Close">&times;</button>
        </div>
        <div class="gm-modal-body">
          <p class="gm-modal-meta muted" id="dailyMsgMeta"></p>
          <div class="gm-modal-message" id="dailyMsgBody"></div>
        </div>
        <div class="gm-modal-foot">
          <button type="button" class="btn secondary" data-close-modal>Close</button>
        </div>
      </div>
    </div>
  </main>
  <script>
  (function () {
    var modal = document.getElementById('dailyMsgModal');
    if (!modal) return;
    var title = document.getElementById('dailyMsgTitle');
    var meta = document.getElementById('dailyMsgMeta');
    var body = document.getElementById('dailyMsgBody');
    function openModal(btn) {
      var date = btn.getAttribute('data-date') || '';
      var submitted = btn.getAttribute('data-submitted') || '';
      var message = btn.getAttribute('data-message') || '';
      title.textContent = date ? ('Update — ' + date) : 'Daily update';
      meta.textContent = submitted ? ('Submitted ' + submitted) : '';
      body.textContent = message;
      modal.hidden = false;
      document.body.classList.add('gm-modal-open');
    }
    function closeModal() {
      modal.hidden = true;
      document.body.classList.remove('gm-modal-open');
    }
    document.querySelectorAll('.gm-daily-view-btn').forEach(function (btn) {
      btn.addEventListener('click', function () { openModal(btn); });
    });
    modal.querySelectorAll('[data-close-modal]').forEach(function (el) {
      el.addEventListener('click', closeModal);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !modal.hidden) closeModal();
    });
  })();
  </script>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
