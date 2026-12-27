<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';

auth_require_access('projects.read');

$pdo = auth_boot();
ensure_tasks_schema($pdo);

$me = auth_user();
$isAdmin = auth_is_admin();
$canUpdate = auth_can('projects.update');
$taskId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$task = $taskId > 0 ? task_get($pdo, $taskId) : null;

if (!$task || !task_can_access($pdo, $task, $me ?? [])) {
    header('Location: projects.php');
    exit;
}

$projectId = (int) ($task['project_id'] ?? 0);
$flash = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $flashErr = 'The selected files are too large.';
    } else {
        csrf_require();
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'daily_update') {
            $res = task_add_update(
                $pdo,
                $taskId,
                (int) ($me['id'] ?? 0),
                (string) ($_POST['message'] ?? ''),
                (string) ($_POST['work_date'] ?? ''),
                task_normalize_uploads($_FILES['files'] ?? [])
            );
            if (!empty($res['ok'])) {
                header('Location: task_view.php?id=' . $taskId . '&saved=1');
                exit;
            }
            $flashErr = $res['error'] ?? 'Unable to save the update.';
        }
    }
}

if (isset($_GET['saved'])) {
    $flash = 'Daily update saved.';
}

$allUpdates = task_updates_list($pdo, $taskId);
$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$rawDate = trim((string) ($_GET['date'] ?? 'all'));
$dateFilter = 'all';
if ($rawDate === 'today') {
    $dateFilter = $today;
} elseif ($rawDate === 'yesterday') {
    $dateFilter = $yesterday;
} elseif ($rawDate !== '' && $rawDate !== 'all') {
    $parsedDate = task_due($rawDate);
    if ($parsedDate) {
        $dateFilter = $parsedDate;
    }
}

$updateDates = [];
foreach ($allUpdates as $up) {
    $workDate = (string) ($up['work_date'] ?? '');
    if ($workDate !== '' && !in_array($workDate, $updateDates, true)) {
        $updateDates[] = $workDate;
    }
}
rsort($updateDates);

$updates = $allUpdates;
if ($dateFilter !== 'all') {
    $updates = array_values(array_filter(
        $allUpdates,
        static fn(array $up): bool => (string) ($up['work_date'] ?? '') === $dateFilter
    ));
}

$updatesUrl = static function (string $date = 'all') use ($taskId): string {
    $url = 'task_view.php?id=' . $taskId;
    if ($date !== '' && $date !== 'all') {
        $url .= '&date=' . rawurlencode($date);
    }
    return $url;
};

$backHref = $projectId > 0 ? ('project_view.php?id=' . $projectId) : 'projects.php';
$toPeople = $task['to_people'] ?? [];
$ccPeople = $task['cc_people'] ?? [];
$overdue = tm_is_overdue((string) ($task['due_date'] ?? ''), (string) ($task['status'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e((string) $task['title']) ?> — Task</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="page-task-view">
  <?php $pageTitle = (string) $task['title']; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap tm-page">
    <p class="tm-crumb">
      <a href="projects.php">Projects</a> /
      <a href="<?= e($backHref) ?>"><?= e((string) ($task['project_name'] ?: 'Project')) ?></a> /
      <?= e((string) $task['title']) ?>
    </p>

    <header class="tm-hero tm-task-hero">
      <div class="tm-task-hero-top">
        <div class="tm-task-title">
          <p class="tm-kicker">Task</p>
          <h2><?= e((string) $task['title']) ?></h2>
        </div>
        <div class="tm-hero-side">
          <span class="tm-pill tm-pill-<?= e((string) $task['status']) ?>"><?= e(task_status_label((string) $task['status'])) ?></span>
          <a class="btn secondary" href="<?= e($backHref) ?>">Back to project</a>
          <?php if ($canUpdate && $projectId > 0): ?>
            <a class="btn orange" href="project_view.php?id=<?= $projectId ?>&edit=<?= (int) $task['id'] ?>#task-form">Update task</a>
          <?php endif; ?>
          <button type="button" class="tm-details-toggle" id="task_details_toggle" aria-expanded="false" aria-controls="task_details" title="Show task details">
            <span class="tm-details-arrow" aria-hidden="true"></span>
            <span class="tm-sr-only">Show task details</span>
          </button>
        </div>
      </div>

      <div class="tm-task-info" id="task_details" hidden>
        <div>
          <span>Project</span>
          <strong><?= e((string) ($task['project_name'] ?: '—')) ?></strong>
        </div>
        <div>
          <span>Due date</span>
          <strong class="<?= $overdue ? 'is-late' : '' ?>"><?= e(tm_due_label((string) ($task['due_date'] ?? ''), (string) ($task['status'] ?? ''))) ?></strong>
        </div>
        <div class="tm-loc">
          <span>Location</span>
          <strong><?= e(task_location_label($task)) ?></strong>
        </div>
        <div class="tm-span-all">
          <span>Description</span>
          <strong><?= e((string) ($task['note'] ?: 'No description')) ?></strong>
        </div>
        <div>
          <span>To</span>
          <?php if (!$toPeople): ?>
            <strong>Unassigned</strong>
          <?php else: ?>
            <div class="tm-people">
              <?php foreach ($toPeople as $person): ?>
                <span class="tm-person">
                  <i class="tm-avatar"><?= e(tm_initials((string) $person['name'])) ?></i>
                  <?= e((string) $person['name']) ?>
                </span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div>
          <span>CC</span>
          <?php if (!$ccPeople): ?>
            <strong>None</strong>
          <?php else: ?>
            <div class="tm-people">
              <?php foreach ($ccPeople as $person): ?>
                <span class="tm-person">
                  <i class="tm-avatar"><?= e(tm_initials((string) $person['name'])) ?></i>
                  <?= e((string) $person['name']) ?>
                </span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </header>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <div class="tm-board">
      <section class="tm-panel tm-chat-panel">
        <div class="tm-panel-head">
          <h3>Daily updates</h3>
          <span>
            <?php if ($dateFilter === 'all'): ?>
              <?= count($allUpdates) === 1 ? '1 submission' : count($allUpdates) . ' submissions' ?>
            <?php else: ?>
              <?= count($updates) ?> of <?= count($allUpdates) ?>
            <?php endif; ?>
          </span>
        </div>
        <?php if ($allUpdates): ?>
          <div class="tm-date-filters">
            <div class="tm-filters">
              <a href="<?= e($updatesUrl('all')) ?>" class="<?= $dateFilter === 'all' ? 'is-active' : '' ?>">All</a>
              <a href="<?= e($updatesUrl($today)) ?>" class="<?= $dateFilter === $today ? 'is-active' : '' ?>">Today</a>
              <a href="<?= e($updatesUrl($yesterday)) ?>" class="<?= $dateFilter === $yesterday ? 'is-active' : '' ?>">Yesterday</a>
              <?php foreach ($updateDates as $chipDate): ?>
                <?php if ($chipDate === $today || $chipDate === $yesterday) continue; ?>
                <a href="<?= e($updatesUrl($chipDate)) ?>" class="<?= $dateFilter === $chipDate ? 'is-active' : '' ?>"><?= e($chipDate) ?></a>
              <?php endforeach; ?>
            </div>
            <div class="tm-date-actions">
              <label class="tm-date-pick">Date
                <input type="date" id="daily_date_filter" data-task-id="<?= (int) $taskId ?>" value="<?= e($dateFilter === 'all' ? '' : $dateFilter) ?>">
              </label>
              <a class="btn secondary tm-date-reset" href="<?= e($updatesUrl('all')) ?>">Reset</a>
            </div>
          </div>
        <?php endif; ?>
        <div class="tm-chat-scroll">
        <?php if (!$allUpdates): ?>
          <div class="tm-empty">
            <strong>No daily updates yet</strong>
            <p>Submit today’s work using the form.</p>
          </div>
        <?php elseif (!$updates): ?>
          <div class="tm-empty">
            <strong>No daily updates for this date</strong>
            <p>Choose another date, or view All.</p>
          </div>
        <?php else: ?>
          <ol class="tm-timeline">
            <?php foreach ($updates as $up): ?>
              <li>
                <div class="tm-timeline-dot"></div>
                <div class="tm-timeline-card">
                  <div class="tm-timeline-meta">
                    <strong><?= e((string) ($up['user_name'] ?: 'User')) ?></strong>
                    <span><?= e((string) $up['work_date']) ?></span>
                  </div>
                  <p><?= e((string) $up['message']) ?></p>
                  <?php $upFiles = $up['files'] ?? []; ?>
                  <?php if ($upFiles): ?>
                    <div class="tm-attach-list">
                      <?php foreach ($upFiles as $file): ?>
                        <?php $fileUrl = 'task_file.php?id=' . (int) $file['id']; ?>
                        <?php if (task_update_file_is_image($file)): ?>
                          <a class="tm-attach-image" href="<?= e($fileUrl) ?>&view=1" target="_blank" rel="noopener">
                            <img src="<?= e($fileUrl) ?>&view=1" alt="<?= e((string) $file['original_name']) ?>" loading="lazy" decoding="async">
                          </a>
                        <?php else: ?>
                          <a class="tm-attach" href="<?= e($fileUrl) ?>"><?= e((string) $file['original_name']) ?></a>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                  <?php
                    $filePayload = [];
                    foreach ($upFiles as $file) {
                        $filePayload[] = [
                            'id' => (int) $file['id'],
                            'name' => (string) $file['original_name'],
                            'image' => task_update_file_is_image($file),
                        ];
                    }
                  ?>
                  <button type="button" class="btn secondary gm-daily-view-btn" data-message="<?= e((string) $up['message']) ?>" data-meta="<?= e((string) $up['work_date'] . ' · ' . (string) ($up['user_name'] ?: '')) ?>" data-files="<?= e(json_encode($filePayload, JSON_UNESCAPED_UNICODE) ?: '[]') ?>">View full message</button>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
        </div>
      </section>

      <section class="tm-panel">
        <div class="tm-panel-head">
          <h3>Today’s update</h3>
          <span>Daily work is submitted here</span>
        </div>
        <form method="post" class="tm-form" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="daily_update">
          <input type="hidden" name="id" value="<?= (int) $task['id'] ?>">
          <div class="tm-form-stack">
            <label>Date
              <input type="date" id="work_date" name="work_date" value="<?= e(date('Y-m-d')) ?>">
            </label>
            <label>Today’s work *
              <textarea id="daily_message" name="message" rows="5" required placeholder="Describe the work completed today"></textarea>
            </label>
            <label>Documents
              <input type="file" id="daily_files" name="files[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.xls,.xlsx,image/jpeg,image/png,image/gif,image/webp,application/pdf,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
            </label>
            <p class="tm-file-hint">Images, PDF, or Excel. Up to 3 files, 2 MB each.</p>
            <ul class="tm-file-list" id="daily_file_list" hidden></ul>
          </div>
          <div class="tm-form-actions">
            <button class="btn" type="submit">Submit update</button>
          </div>
        </form>
      </section>
    </div>
  </main>

  <div class="gm-daily-modal" id="daily_modal" hidden>
    <div class="gm-daily-modal-card">
      <div class="ux-panel-head">
        <h2>Daily update</h2>
        <button type="button" class="btn secondary" id="daily_modal_close">Close</button>
      </div>
      <div class="ux-panel-body">
        <p class="muted" id="daily_modal_meta"></p>
        <p id="daily_modal_msg"></p>
        <div class="tm-attach-list" id="daily_modal_files" hidden></div>
      </div>
    </div>
  </div>
  <script src="assets/task-view.js?v=4"></script>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
