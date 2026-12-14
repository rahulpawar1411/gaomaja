<?php
/**
 * Users — role + special access by user name.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('users');

$pdo = db();
ensure_todo_schema($pdo);
ensure_role_schema($pdo);

$flash = '';
$flashErr = '';
$roles = roles_list($pdo, true);
$permDefs = role_permission_defs();

// Special access: select by user id (from GET or POST)
$specialUserId = (int) ($_GET['user'] ?? $_POST['special_user_id'] ?? 0);
if (isset($_GET['access']) && (int) $_GET['access'] > 1) {
    $specialUserId = (int) $_GET['access'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_user') {
        $extra = [];
        foreach (role_permission_keys() as $k) {
            $extra[$k] = !empty($_POST['extra'][$k]);
        }
        $res = task_user_create(
            $pdo,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['mobile'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (int) ($_POST['role_id'] ?? 0),
            $extra
        );
        if (!empty($res['ok'])) {
            header('Location: users.php?saved=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Could not save user';
    }

    if ($action === 'set_password') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = task_user_set_password($pdo, $id, (string) ($_POST['password'] ?? ''));
        if (!empty($res['ok'])) {
            header('Location: users.php?pwd=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Could not set password';
    }

    if ($action === 'set_role') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = task_user_set_role($pdo, $id, (int) ($_POST['role_id'] ?? 0));
        if (!empty($res['ok'])) {
            header('Location: users.php?role=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Could not change role';
    }

    if ($action === 'load_special') {
        $id = (int) ($_POST['special_user_id'] ?? 0);
        header('Location: users.php?user=' . $id . '#special-access');
        exit;
    }

    if ($action === 'set_special') {
        $id = (int) ($_POST['special_user_id'] ?? 0);
        $extra = [];
        foreach (role_permission_keys() as $k) {
            $extra[$k] = !empty($_POST['extra'][$k]);
        }
        $row = $id > 0 ? task_user_get($pdo, $id) : null;
        $slug = '';
        if ($row && !empty($row['role_id'])) {
            $r = role_get($pdo, (int) $row['role_id']);
            $slug = (string) ($r['slug'] ?? '');
        }
        if ($slug === 'admin' || ($row['role'] ?? '') === 'admin') {
            $flashErr = 'Admin ke liye special access change nahi hota';
            $specialUserId = $id;
        } else {
            $res = task_user_set_extra_permissions($pdo, $id, $extra);
            if (!empty($res['ok'])) {
                header('Location: users.php?user=' . $id . '&ok=1#special-access');
                exit;
            }
            $flashErr = $res['error'] ?? 'Could not save special access';
            $specialUserId = $id;
        }
    }

    if ($action === 'archive_user') {
        $id = (int) ($_POST['id'] ?? 0);
        $row = $id > 0 ? task_user_get($pdo, $id) : null;
        $slug = '';
        if ($row && !empty($row['role_id'])) {
            $r = role_get($pdo, (int) $row['role_id']);
            $slug = (string) ($r['slug'] ?? '');
        }
        if ($slug === 'admin' || ($row['role'] ?? '') === 'admin') {
            $flashErr = 'Admin user archive nahi ho sakta';
        } elseif ($id > 0) {
            task_user_archive($pdo, $id);
            header('Location: users.php?archived=1');
            exit;
        }
    }
}

if (isset($_GET['saved'])) {
    $flash = 'User added.';
}
if (isset($_GET['pwd'])) {
    $flash = 'Password updated.';
}
if (isset($_GET['role'])) {
    $flash = 'Role updated.';
}
if (isset($_GET['ok'])) {
    $flash = 'Special access saved. User ko dubara login karna hoga.';
}
if (isset($_GET['archived'])) {
    $flash = 'User archived.';
}

$users = task_users_list($pdo, true, false);
$defaultRole = role_get_by_slug($pdo, 'user');
$defaultRoleId = $defaultRole ? (int) $defaultRole['id'] : 0;

$specialUser = $specialUserId > 0 ? task_user_get($pdo, $specialUserId) : null;
$specialUsers = array_values(array_filter($users, static function ($u) {
    $slug = (string) ($u['role_slug'] ?? '');
    return $slug !== 'admin' && ($u['role'] ?? '') !== 'admin';
}));
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Users — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Users'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Master</p>
        <h1 class="gm-page-title">Users</h1>
      </div>
      <div class="gm-page-head-actions">
        <a class="btn secondary" href="roles.php">Role Master</a>
        <a class="btn secondary" href="other_todos.php">Other Tasks</a>
      </div>
    </header>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="ux-panel" id="special-access">
      <div class="ux-panel-head">
        <h2>Special access</h2>
        <span class="muted">Kisi ek user ko role se zyada access</span>
      </div>
      <div style="padding:16px">
        <form method="get" class="gm-task-form" style="padding:0;border:0;box-shadow:none;background:transparent;margin-bottom:14px">
          <div class="field" style="margin:0;max-width:420px">
            <label for="user">User name *</label>
            <select id="user" name="user" required onchange="this.form.submit()">
              <option value="">— Select user name —</option>
              <?php foreach ($specialUsers as $u): ?>
                <option value="<?= (int) $u['id'] ?>"<?= $specialUserId === (int) $u['id'] ? ' selected' : '' ?>>
                  <?= e($u['name']) ?>
                  <?php if (!empty($u['role_label'])): ?> (<?= e($u['role_label']) ?>)<?php endif; ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </form>

        <?php if ($specialUser): ?>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_special">
            <input type="hidden" name="special_user_id" value="<?= (int) $specialUser['id'] ?>">
            <p style="margin:0 0 10px">
              <strong><?= e((string) $specialUser['name']) ?></strong>
              <span class="muted">— checkboxes se special access do (role ke upar)</span>
            </p>
            <?= role_permissions_checkboxes('extra', role_normalize_permissions($specialUser['extra_permissions'] ?? [])) ?>
            <div class="gm-task-form-actions" style="margin-top:12px">
              <button class="btn" type="submit">Save special access</button>
            </div>
          </form>
        <?php elseif (!$specialUsers): ?>
          <p class="muted" style="margin:0">Pehle neeche user add karo, phir yahan name select karke special access do.</p>
        <?php else: ?>
          <p class="muted" style="margin:0">Upar se user name select karo.</p>
        <?php endif; ?>
      </div>
    </section>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>Add user</h2>
      </div>
      <div style="padding:16px">
        <form method="post" class="cascade gm-task-form" style="padding:0;border:0;box-shadow:none;background:transparent">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create_user">
          <div class="gm-task-form-grid">
            <div class="field gm-task-form-title">
              <label for="name">User name *</label>
              <input type="text" id="name" name="name" required maxlength="191" placeholder="e.g. Ramesh">
            </div>
            <div class="field">
              <label for="mobile">Mobile * (login)</label>
              <?= mobile_input('mobile', 'mobile', null, ['required' => true]) ?>
            </div>
            <div class="field">
              <label for="password">Password *</label>
              <input type="text" id="password" name="password" required minlength="4" maxlength="72" placeholder="Login password">
            </div>
            <div class="field">
              <label for="role_id">Role *</label>
              <select id="role_id" name="role_id" required>
                <?php foreach ($roles as $r): ?>
                  <option value="<?= (int) $r['id'] ?>"<?= $defaultRoleId === (int) $r['id'] ? ' selected' : '' ?>>
                    <?= e($r['name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="gm-task-form-actions">
            <button class="btn" type="submit">Add user</button>
          </div>
        </form>
      </div>
    </section>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>Active users</h2>
        <span class="muted"><?= count($users) ?> user<?= count($users) === 1 ? '' : 's' ?></span>
      </div>
      <div style="padding:16px">
        <?php if (!$users): ?>
          <p class="muted" style="margin:0">Abhi koi user nahi.</p>
        <?php else: ?>
          <div class="table-scroll">
            <table class="table" style="margin:0;border:0;box-shadow:none">
              <thead>
                <tr>
                  <th>User name</th>
                  <th>Mobile</th>
                  <th>Role</th>
                  <th>Special access</th>
                  <th>Set password</th>
                  <th></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($users as $u): ?>
                  <?php
                    $slug = (string) ($u['role_slug'] ?? '');
                    $isAdminUser = $slug === 'admin' || ($u['role'] ?? '') === 'admin';
                    $rid = (int) ($u['role_id'] ?? 0);
                    $extra = role_normalize_permissions($u['extra_permissions'] ?? []);
                    $extraOn = [];
                    foreach ($extra as $k => $v) {
                        if ($v) {
                            $extraOn[] = $permDefs[$k] ?? $k;
                        }
                    }
                  ?>
                  <tr>
                    <td><strong><?= e($u['name']) ?></strong></td>
                    <td class="muted"><?= e(format_mobile($u['mobile'] ?? null)) ?></td>
                    <td>
                      <form method="post" style="margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_role">
                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                        <select name="role_id" onchange="this.form.submit()" <?= $isAdminUser ? 'disabled' : '' ?>>
                          <?php foreach ($roles as $r): ?>
                            <option value="<?= (int) $r['id'] ?>"<?= $rid === (int) $r['id'] ? ' selected' : '' ?>>
                              <?= e($r['name']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </form>
                    </td>
                    <td style="max-width:240px">
                      <div class="muted" style="font-size:12px;margin-bottom:6px">
                        <?= $extraOn ? e(implode(', ', $extraOn)) : '—' ?>
                      </div>
                      <?php if (!$isAdminUser): ?>
                        <a class="btn secondary" href="users.php?user=<?= (int) $u['id'] ?>#special-access">Special access</a>
                      <?php endif; ?>
                    </td>
                    <td>
                      <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="set_password">
                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                        <input type="password" name="password" required minlength="4" maxlength="72" placeholder="New password" style="max-width:140px">
                        <button class="btn secondary" type="submit">Save</button>
                      </form>
                    </td>
                    <td>
                      <?php if (!$isAdminUser): ?>
                        <form method="post" style="display:inline" onsubmit="return confirm('Archive this user?');">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="archive_user">
                          <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                          <button class="btn secondary" type="submit">Archive</button>
                        </form>
                      <?php else: ?>
                        <span class="muted">—</span>
                      <?php endif; ?>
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
