<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/location.php';
require_once __DIR__ . '/includes/uploads.php';

$me = auth_require();
ensure_people_schema(db());
ensure_tasks_schema(db());
ensure_biz_schema(db());
$pdo = db();
$isAdmin = auth_is_admin($me);

$id = (int) ($_GET['id'] ?? 0);
if ($id < 1) {
    header('Location: users.php');
    exit;
}

$tab = trim((string) ($_GET['tab'] ?? 'details'));
if (!in_array($tab, ['details', 'tasks', 'notes', 'activity'], true)) {
    $tab = 'details';
}
if (isset($_GET['assign']) || (isset($_GET['tab']) && $_GET['tab'] === 'assign')) {
    $tab = 'details';
}

$st = $pdo->prepare(
    "SELECT p.*, r.name_full AS role_full, r.name_mr AS role_name, r.parent_code
     FROM people p
     LEFT JOIN roles r ON r.code = p.role_code
     WHERE p.id = ? LIMIT 1"
);
$st->execute([$id]);
$profile = $st->fetch();
if (!$profile) {
    http_response_code(404);
    echo 'User सापडला नाही';
    exit;
}

$canView = $isAdmin
    || (int) $profile['id'] === (int) $me['id']
    || can_see_role((string) $me['role_code'], (string) $profile['role_code']);

if (!$canView) {
    http_response_code(403);
    echo 'या profile पाहण्याची परवानगी नाही';
    exit;
}

$bizLabel = '';
if (!empty($profile['biz_code'])) {
    $bizLabel = biz_label((string) $profile['biz_code'], $pdo);
}

$seniorName = '';
$seniorRole = '';
if (!empty($profile['reporting_senior_id'])) {
    $sst = $pdo->prepare('SELECT name, role_code FROM people WHERE id = ? LIMIT 1');
    $sst->execute([(int) $profile['reporting_senior_id']]);
    $sen = $sst->fetch();
    if ($sen) {
        $seniorName = (string) $sen['name'];
        $seniorRole = (string) $sen['role_code'];
    }
}

$stats = person_task_stats($pdo, $id);
$geoDisplay = person_location_display($pdo, $profile);
$pathParts = [];
foreach ($geoDisplay as $g) {
    if (($g['name'] ?? '') !== '' && $g['name'] !== '—') {
        $pathParts[] = $g['name'];
    }
}

$canAssignHere = (int) $profile['id'] !== (int) $me['id']
    && ($profile['status'] ?? '') === 'active'
    && can_assign_to((string) $me['role_code'], (string) $profile['role_code']);
$canEditHere = can_manage_person($me, $profile)
    && (
        ($profile['role_code'] ?? '') !== 'ADMIN'
        || (int) $profile['id'] === (int) $me['id']
    );

$statuses = task_statuses();

// Assigned tasks
$taskSt = $pdo->prepare(
    "SELECT t.id, t.title, t.detail, t.status, t.due_date, t.created_at, t.updated_at,
            o.name AS assignor_name, o.role_code AS assignor_role
     FROM tasks t
     JOIN people o ON o.id = t.assignor_id
     WHERE t.assignee_id = ?
     ORDER BY FIELD(t.status, 'stuck', 'new', 'in_progress', 'done', 'rejected'), t.updated_at DESC, t.id DESC
     LIMIT 100"
);
$taskSt->execute([$id]);
$userTasks = $taskSt->fetchAll();
$taskCount = count($userTasks);

// All daily notes related to this user (as author OR on their tasks)
$notesSt = $pdo->prepare(
    "SELECT u.id, u.task_id, u.note, u.work_date, u.created_at,
            p.name AS user_name, p.role_code,
            t.title AS task_title, t.status AS task_status
     FROM task_updates u
     JOIN people p ON p.id = u.user_id
     JOIN tasks t ON t.id = u.task_id
     WHERE u.user_id = ? OR t.assignee_id = ?
     ORDER BY u.work_date DESC, u.id DESC
     LIMIT 200"
);
$notesSt->execute([$id, $id]);
$allNotes = $notesSt->fetchAll();
$notesCount = count($allNotes);

// Activity timeline (synthetic from tasks + notes)
$activity = [];
foreach ($userTasks as $t) {
    $activity[] = [
        'at' => $t['created_at'] ?? '',
        'sort' => strtotime((string) ($t['created_at'] ?? '')) ?: 0,
        'kind' => 'task_assigned',
        'label' => 'नवीन काम दिले',
        'title' => (string) $t['title'],
        'meta' => ($t['assignor_name'] ?? '') . ' · ' . ($statuses[$t['status']] ?? $t['status']),
        'href' => 'task.php?id=' . (int) $t['id'],
    ];
    if (($t['status'] ?? '') === 'done' && !empty($t['updated_at'])) {
        $activity[] = [
            'at' => $t['updated_at'],
            'sort' => strtotime((string) $t['updated_at']) ?: 0,
            'kind' => 'task_done',
            'label' => 'काम पूर्ण',
            'title' => (string) $t['title'],
            'meta' => $statuses['done'] ?? 'done',
            'href' => 'task.php?id=' . (int) $t['id'],
        ];
    }
}
foreach ($allNotes as $n) {
    $activity[] = [
        'at' => ($n['work_date'] ?? '') . ' ' . substr((string) ($n['created_at'] ?? ''), 11, 8),
        'sort' => strtotime((string) (($n['work_date'] ?? '') . ' ' . substr((string) ($n['created_at'] ?? '12:00:00'), 11))) ?: 0,
        'kind' => 'note',
        'label' => 'दैनिक नोंद',
        'title' => (string) $n['note'],
        'meta' => ($n['task_title'] ?? '') . ' · ' . ($n['user_name'] ?? ''),
        'href' => 'task.php?id=' . (int) $n['task_id'],
    ];
}
usort($activity, static function ($a, $b) {
    return $b['sort'] <=> $a['sort'];
});
$activity = array_slice($activity, 0, 80);
$activityCount = count($activity);

$genderLabel = ($profile['gender'] ?? '') === 'F' ? 'स्त्री'
    : (($profile['gender'] ?? '') === 'M' ? 'पुरुष' : '—');
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Profile — <?= e($profile['name']) ?> — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Profile'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <div class="nav">
      <a class="btn secondary" href="users.php">← Users</a>
      <?php if ($canEditHere): ?>
        <a class="btn secondary" href="user_edit.php?id=<?= (int) $id ?>">Edit</a>
      <?php endif; ?>
      <?php if ($canAssignHere): ?>
        <a class="btn blue" href="?id=<?= (int) $id ?>&tab=details#assign">काम द्या</a>
      <?php endif; ?>
    </div>

    <div class="task-card given-user-card" style="margin-bottom:16px">
      <div class="task-top">
        <div>
          <h1 style="margin:0;font-size:1.5rem"><?= e($profile['name']) ?></h1>
          <p class="muted" style="margin:6px 0 0">
            <?= e($profile['role_full'] ?? $profile['role_code']) ?>
            <?php if (($profile['role_code'] ?? '') === 'ADMIN'): ?>
              <span class="pill">Super Admin</span>
            <?php endif; ?>
          </p>
        </div>
        <span class="pill <?= ($profile['status'] ?? '') === 'active' ? 'pill-ok' : 'pill-warn' ?>">
          <?= e($profile['status'] ?? 'active') ?>
        </span>
      </div>
      <div class="stat-row" style="margin:14px 0 0">
        <div class="stat" style="box-shadow:none"><b><?= (int) $stats['done'] ?></b><span>पूर्ण</span></div>
        <div class="stat warn" style="box-shadow:none"><b><?= (int) $stats['pending'] ?></b><span>बाकी</span></div>
        <div class="stat" style="box-shadow:none"><b><?= (int) $stats['today_work'] ?></b><span>आज नोंद</span></div>
        <div class="stat" style="box-shadow:none"><b><?= (int) $stats['total'] ?></b><span>एकूण</span></div>
      </div>
    </div>

    <div class="tabs profile-tabs" role="tablist">
      <a class="tab<?= $tab === 'details' ? ' is-on' : '' ?>" href="?id=<?= (int) $id ?>&tab=details">Profile Details</a>
      <a class="tab<?= $tab === 'tasks' ? ' is-on' : '' ?>" href="?id=<?= (int) $id ?>&tab=tasks">Assigned Tasks (<?= (int) $taskCount ?>)</a>
      <a class="tab<?= $tab === 'notes' ? ' is-on' : '' ?>" href="?id=<?= (int) $id ?>&tab=notes">Daily Notes (<?= (int) $notesCount ?>)</a>
      <a class="tab<?= $tab === 'activity' ? ' is-on' : '' ?>" href="?id=<?= (int) $id ?>&tab=activity">Updates / Activity (<?= (int) $activityCount ?>)</a>
    </div>

    <?php if ($tab === 'details'): ?>
      <section class="cascade" style="margin-bottom:18px">
        <h2 style="margin:0 0 12px;font-size:1.1rem">वैयक्तिक माहिती</h2>
        <div class="grid-2">
          <div class="field">
            <label>मोबाईल</label>
            <div><span class="mobile-display"><code><?= e(format_mobile($profile['mobile'] ?? null)) ?></code></span></div>
          </div>
          <div class="field">
            <label>लिंग</label>
            <div><?= e($genderLabel) ?></div>
          </div>
          <div class="field">
            <label>पद</label>
            <div><?= e($profile['role_full'] ?? $profile['role_code']) ?></div>
          </div>
          <div class="field">
            <label>व्यवसाय श्रेणी</label>
            <div><?= e($bizLabel !== '' ? $bizLabel : '—') ?></div>
          </div>
          <div class="field">
            <label>Reporting Senior</label>
            <div>
              <?php if ($seniorName !== ''): ?>
                <?= e($seniorName) ?> <span class="muted">(<?= e($seniorRole) ?>)</span>
              <?php else: ?>
                —
              <?php endif; ?>
            </div>
          </div>
          <div class="field">
            <label>Account Status</label>
            <div><?= e($profile['status'] ?? 'active') ?></div>
          </div>
          <div class="field" style="grid-column:1/-1">
            <label>पत्ता</label>
            <div><?= e(($profile['address'] ?? '') !== '' ? $profile['address'] : '—') ?></div>
          </div>
        </div>

        <div class="field" style="margin-top:16px">
          <label>लोकेशन (रिजन → गाव)</label>
          <?php if ($pathParts): ?>
            <div class="geo-path" aria-label="Location path">
              <?php foreach ($pathParts as $i => $part): ?>
                <?php if ($i > 0): ?><span class="geo-path-sep">→</span><?php endif; ?>
                <span class="geo-path-part"><?= e($part) ?></span>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div>—</div>
          <?php endif; ?>
        </div>
      </section>

      <?php if ($canAssignHere): ?>
        <h2 id="assign" style="font-size:1.1rem;margin:0 0 10px">या user ला काम द्या</h2>
        <form id="form_profile_assign" class="cascade" style="margin-bottom:18px">
          <input type="hidden" id="assignee_id" value="<?= (int) $profile['id'] ?>">
          <div class="grid-2">
            <div class="field" style="grid-column:1/-1">
              <label>ज्याला काम</label>
              <div><strong><?= e($profile['name']) ?></strong> · <?= e($profile['role_full'] ?? $profile['role_code']) ?></div>
            </div>
          <div class="field">
            <label for="priority">Priority</label>
            <select id="priority">
              <option value="normal">Normal</option>
              <option value="low">Low</option>
              <option value="high">High</option>
              <option value="urgent">Urgent</option>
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
            <input type="text" id="title" required maxlength="255" placeholder="उदा. शेळी शेड तपासणी">
          </div>
          <div class="field" style="grid-column:1/-1">
            <label for="detail">Instructions / तपशील</label>
            <textarea id="detail" rows="3" placeholder="काय करायचे ते लिहा"></textarea>
          </div>
          </div>
          <p class="muted" id="assign_msg" style="margin:10px 0 0"></p>
          <button class="btn" type="submit" style="margin-top:12px">काम द्या</button>
        </form>
      <?php endif; ?>

    <?php elseif ($tab === 'tasks'): ?>
      <section>
        <h2 style="font-size:1.1rem;margin:0 0 10px">Assigned Tasks</h2>
        <?php if (!$userTasks): ?>
          <div class="empty">
            <p>अजून कोणतेही काम नाही.</p>
            <?php if ($canAssignHere): ?>
              <p class="muted"><a href="?id=<?= (int) $id ?>&tab=details#assign">इथे काम द्या</a></p>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="task-list">
            <?php foreach ($userTasks as $t): ?>
              <article class="task-card">
                <div class="task-top">
                  <div>
                    <strong>#<?= (int) $t['id'] ?> · <?= e($t['title']) ?></strong>
                    <div class="task-meta" style="margin-top:4px">
                      देणारे: <?= e($t['assignor_name']) ?> (<?= e($t['assignor_role']) ?>)
                      <?php if (!empty($t['due_date'])): ?> · मुदत <?= e($t['due_date']) ?><?php endif; ?>
                      · <?= e(substr((string) ($t['created_at'] ?? ''), 0, 10)) ?>
                    </div>
                  </div>
                  <span class="pill status-<?= e($t['status']) ?>">
                    <?= e($statuses[$t['status']] ?? $t['status']) ?>
                  </span>
                </div>
                <?php if (!empty($t['detail'])): ?>
                  <?php
                    $d = (string) $t['detail'];
                    if (function_exists('mb_strlen') && mb_strlen($d, 'UTF-8') > 160) {
                        $d = mb_substr($d, 0, 160, 'UTF-8') . '…';
                    } elseif (strlen($d) > 160) {
                        $d = substr($d, 0, 160) . '…';
                    }
                  ?>
                  <p class="muted" style="margin:10px 0 0;white-space:pre-wrap"><?= e($d) ?></p>
                <?php endif; ?>
                <div style="margin-top:12px">
                  <a class="btn blue" style="padding:7px 12px;font-size:0.85rem" href="task.php?id=<?= (int) $t['id'] ?>">Open / नोंद करा</a>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($tab === 'notes'): ?>
      <section>
        <h2 style="font-size:1.1rem;margin:0 0 10px">Daily Notes History</h2>
        <?php if (!$allNotes): ?>
          <div class="empty"><p>अजून दैनिक नोंद नाही.</p></div>
        <?php else: ?>
          <div class="task-list">
            <?php foreach ($allNotes as $n): ?>
              <?php $photo = upload_public_url($n['photo_path'] ?? null); ?>
              <article class="task-card">
                <div class="task-meta">
                  <strong><?= e($n['work_date']) ?></strong>
                  · <?= e($n['user_name']) ?> (<?= e($n['role_code']) ?>)
                  · Task:
                  <a href="task.php?id=<?= (int) $n['task_id'] ?>"><?= e($n['task_title']) ?></a>
                  <span class="pill status-<?= e($n['task_status']) ?>" style="margin-left:6px">
                    <?= e($statuses[$n['task_status']] ?? $n['task_status']) ?>
                  </span>
                </div>
                <p style="margin:10px 0 0;white-space:pre-wrap"><?= e($n['note']) ?></p>
                <?php if (!empty($n['remarks'])): ?>
                  <p class="muted" style="margin:6px 0 0;white-space:pre-wrap"><?= e($n['remarks']) ?></p>
                <?php endif; ?>
                <?php if ($photo !== ''): ?>
                  <a class="note-photo" href="<?= e($photo) ?>" target="_blank" rel="noopener">
                    <img src="<?= e($photo) ?>" alt="नोंद फोटो" loading="lazy">
                  </a>
                <?php endif; ?>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    <?php else: /* activity */ ?>
      <section>
        <h2 style="font-size:1.1rem;margin:0 0 10px">Updates / Activity History</h2>
        <p class="muted" style="margin:0 0 12px">नवीनतम वर · काम दिले / पूर्ण / दैनिक नोंदी</p>
        <?php if (!$activity): ?>
          <div class="empty"><p>अजून activity नाही.</p></div>
        <?php else: ?>
          <div class="activity-list">
            <?php foreach ($activity as $a): ?>
              <?php
                $atitle = (string) $a['title'];
                if (function_exists('mb_strlen') && mb_strlen($atitle, 'UTF-8') > 120) {
                    $atitle = mb_substr($atitle, 0, 120, 'UTF-8') . '…';
                } elseif (strlen($atitle) > 120) {
                    $atitle = substr($atitle, 0, 120) . '…';
                }
              ?>
              <a class="activity-item activity-<?= e($a['kind']) ?>" href="<?= e($a['href']) ?>">
                <div class="activity-kind"><?= e($a['label']) ?></div>
                <div class="activity-title"><?= e($atitle) ?></div>
                <div class="activity-meta"><?= e($a['meta']) ?> · <?= e(substr((string) $a['at'], 0, 16)) ?></div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>

  <?php if ($canAssignHere && $tab === 'details'): ?>
  <script src="assets/csrf.js?v=1"></script>
  <script>
  (function () {
    var form = document.getElementById('form_profile_assign');
    if (!form) return;
    form.addEventListener('submit', async function (e) {
      e.preventDefault();
      var msg = document.getElementById('assign_msg');
      var title = document.getElementById('title').value.trim();
      var assigneeId = Number(document.getElementById('assignee_id').value);
      if (!title || !assigneeId) {
        msg.textContent = 'शीर्षक आवश्यक';
        return;
      }
      msg.textContent = 'सेव्ह होत आहे…';
      var body = {
        action: 'create',
        assignee_id: assigneeId,
        title: title,
        detail: document.getElementById('detail').value.trim(),
        due_date: document.getElementById('due_date').value,
        start_date: document.getElementById('start_date') ? document.getElementById('start_date').value : '',
        priority: document.getElementById('priority') ? document.getElementById('priority').value : 'normal'
      };
      var headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
      if (window.GM_csrf) {
        body = window.GM_csrf.withBody(body);
        headers = window.GM_csrf.headers();
      }
      var res = await fetch('api/tasks.php', {
        method: 'POST',
        headers: headers,
        credentials: 'same-origin',
        body: JSON.stringify(body)
      });
      var data = await res.json();
      if (!data.ok) {
        msg.textContent = data.error || 'Failed';
        return;
      }
      location.href = 'profile.php?id=' + assigneeId + '&tab=tasks';
    });
  })();
  </script>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
