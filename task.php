<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/uploads.php';
$user = auth_require();
ensure_tasks_schema(db());
uploads_ensure_dirs();
$id = (int) ($_GET['id'] ?? 0);
$task = $id ? task_by_id(db(), $id) : null;
if (!$task || !user_can_view_task($user, $task)) {
    http_response_code(404);
    echo 'Task सापडले नाही';
    exit;
}
$updates = task_updates(db(), $id, $task);
$statuses = task_statuses();
$priorities = task_priorities();
$isMine = (int) $task['assignee_id'] === (int) $user['id'];
$isSenior = (int) $task['assignor_id'] === (int) $user['id']
    || auth_is_admin($user)
    || can_see_role((string) $user['role_code'], (string) ($task['assignee_role'] ?? ''));
$priority = (string) ($task['priority'] ?? 'normal');
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Task #<?= (int) $id ?> — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $me = $user; $pageTitle = 'Task'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="nav">
      <a class="btn secondary" href="profile.php?id=<?= (int) $task['assignee_id'] ?>&tab=tasks">← Profile</a>
      <a class="btn secondary" href="users.php">Users</a>
      <a class="btn secondary" href="tasks.php">Tasks</a>
    </div>

    <div class="page-hero">
      <h1><?= e($task['title']) ?></h1>
      <p class="muted" style="margin:0">
        दिले: <?= e($task['assignor_name']) ?> (<?= e($task['assignor_role']) ?>)
        → <?= e($task['assignee_name']) ?> (<?= e($task['assignee_role_full'] ?? $task['assignee_role']) ?>)
      </p>
      <div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:8px;align-items:center">
        <span class="pill status-<?= e($task['status']) ?>"><?= e(task_status_label($task['status'])) ?></span>
        <span class="pill priority-<?= e($priority) ?>"><?= e(task_priority_label($priority)) ?></span>
        <?php if (!empty($task['start_date'])): ?>
          <span class="muted">सुरू: <?= e($task['start_date']) ?></span>
        <?php endif; ?>
        <?php if (!empty($task['due_date'])): ?>
          <span class="muted">मुदत: <?= e($task['due_date']) ?></span>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!empty($task['detail'])): ?>
      <div class="result-box">
        <strong>Instructions / तपशील</strong>
        <p style="margin:10px 0 0;white-space:pre-wrap"><?= e($task['detail']) ?></p>
      </div>
    <?php endif; ?>

    <h2 style="font-size:1.1rem;margin:24px 0 10px">स्थिती बदला</h2>
    <form method="post" action="api/tasks.php" id="form_status" class="cascade" style="padding:12px">
      <div class="field">
        <label for="status">स्थिती</label>
        <select id="status" name="status">
          <?php foreach ($statuses as $code => $label): ?>
            <option value="<?= e($code) ?>" <?= $task['status'] === $code ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn secondary" type="submit">स्थिती जतन</button>
      <span class="muted" id="status_msg"></span>
    </form>

    <h2 style="font-size:1.1rem;margin:28px 0 10px">दैनिक नोंद / अपडेट (थ्रेड)</h2>
    <p class="muted" style="margin:0 0 10px">
      डावीकडे <strong>User</strong> · उजवीकडे <strong>Admin / Leader</strong>
      · जुने वर · नवीन खाली
    </p>
    <div class="thread-legend" aria-hidden="true">
      <span class="thread-leg side-assignee">User / कार्यकर्ता</span>
      <span class="thread-leg side-leader">Leader / वरिष्ठ</span>
      <span class="thread-leg side-admin">Admin</span>
    </div>

    <div id="updates_list" class="msg-thread">
      <?php if (!$updates): ?>
        <p class="muted">अजून दैनिक नोंद नाही.</p>
      <?php else: ?>
        <?php foreach ($updates as $u): ?>
          <?php
            $side = (string) ($u['side'] ?? 'leader');
            $sideLabel = (string) ($u['side_label_mr'] ?? $u['side_label'] ?? 'Leader');
            $kind = (string) ($u['update_kind'] ?? 'note');
            $mineMsg = (int) $u['user_id'] === (int) $user['id'];
          ?>
          <article class="msg-bubble is-side-<?= e($side) ?><?= $mineMsg ? ' is-mine' : '' ?><?= $kind === 'reply' ? ' is-reply' : '' ?>">
            <div class="msg-side-row">
              <span class="msg-side-pill side-<?= e($side) ?>"><?= e($sideLabel) ?></span>
              <?php if ($kind === 'reply'): ?>
                <span class="pill">Reply</span>
              <?php endif; ?>
            </div>
            <div class="task-meta">
              <strong><?= e($u['work_date']) ?></strong>
              · <?= e($u['user_name']) ?>
              <span class="muted">(<?= e($u['role_code']) ?>)</span>
            </div>
            <p style="margin:8px 0 0;white-space:pre-wrap"><?= e($u['note']) ?></p>
            <?php if (!empty($u['remarks'])): ?>
              <p class="muted" style="margin:6px 0 0;white-space:pre-wrap"><?= e($u['remarks']) ?></p>
            <?php endif; ?>
            <?php
              $photo = function_exists('upload_public_url')
                ? upload_public_url($u['photo_path'] ?? null)
                : '';
              if ($photo === '' && !empty($u['photo_path']) && str_starts_with(str_replace('\\', '/', (string) $u['photo_path']), 'uploads/')) {
                  $photo = str_replace('\\', '/', (string) $u['photo_path']);
              }
            ?>
            <?php if ($photo !== ''): ?>
              <a class="note-photo" href="<?= e($photo) ?>" target="_blank" rel="noopener">
                <img src="<?= e($photo) ?>" alt="नोंद फोटो" loading="lazy">
              </a>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <form id="form_daily" class="cascade" style="margin-top:14px" enctype="multipart/form-data">
      <div class="grid-2">
        <div class="field">
          <label for="work_date">दिनांक</label>
          <input type="date" id="work_date" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <?php if ($isSenior && !$isMine): ?>
          <div class="field">
            <label for="update_kind">प्रकार</label>
            <select id="update_kind">
              <option value="reply">वरिष्ठ Reply / सूचना</option>
              <option value="note">सामान्य नोंद</option>
            </select>
          </div>
        <?php else: ?>
          <input type="hidden" id="update_kind" value="note">
        <?php endif; ?>
        <div class="field" style="grid-column:1/-1">
          <label for="note"><?= $isMine ? 'आज काय झाले?' : 'नवीन संदेश / Reply' ?> *</label>
          <textarea id="note" rows="3" placeholder="<?= $isMine ? 'मी आज हे काम केले...' : 'टीमला सूचना / reply...' ?>"></textarea>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label for="remarks">अतिरिक्त टीप (optional)</label>
          <textarea id="remarks" rows="2" placeholder="इतर माहिती..."></textarea>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label for="photo">फोटो जोडा (optional · JPG/PNG · कमाल 3MB)</label>
          <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp,image/gif">
        </div>
      </div>
      <button class="btn" type="submit" style="margin-top:12px">नोंद जोडा</button>
      <p class="muted" id="daily_msg"></p>
    </form>
  </main>
  <script>
    window.GM_TASK = {
      id: <?= (int) $id ?>,
      meId: <?= (int) $user['id'] ?>,
      assigneeId: <?= (int) $task['assignee_id'] ?>,
      assignorId: <?= (int) $task['assignor_id'] ?>
    };
  </script>
  <script src="assets/csrf.js?v=1"></script>
  <script src="assets/task.js?v=5"></script>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
