<?php
/**
 * Role Master — user types + default access.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/todos.php';

auth_require_perm('roles');

$pdo = db();
ensure_todo_schema($pdo);
ensure_role_schema($pdo);

$flash = '';
$flashErr = '';
$permDefs = role_permission_defs();
$editId = (int) ($_GET['edit'] ?? 0);
$editRole = $editId > 0 ? role_get($pdo, $editId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_role' || $action === 'update_role') {
        $name = (string) ($_POST['name'] ?? '');
        $perms = [];
        foreach (role_permission_keys() as $k) {
            $perms[$k] = !empty($_POST['perm'][$k]);
        }
        if ($action === 'create_role') {
            $res = role_create($pdo, $name, $perms);
            if (!empty($res['ok'])) {
                header('Location: roles.php?saved=1');
                exit;
            }
            $flashErr = $res['error'] ?? 'Save failed';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $res = role_update($pdo, $id, $name, $perms);
            if (!empty($res['ok'])) {
                header('Location: roles.php?updated=1');
                exit;
            }
            $flashErr = $res['error'] ?? 'Update failed';
            $editRole = role_get($pdo, $id);
        }
    }

    if ($action === 'archive_role') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = role_archive($pdo, $id);
        if (!empty($res['ok'])) {
            header('Location: roles.php?archived=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Archive failed';
    }
}

if (isset($_GET['saved'])) {
    $flash = 'Role created.';
}
if (isset($_GET['updated'])) {
    $flash = 'Role updated.';
}
if (isset($_GET['archived'])) {
    $flash = 'Role archived.';
}

$roles = roles_list($pdo, true);
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Role Master — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Role Master'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Master</p>
        <h1 class="gm-page-title">Role Master</h1>
      </div>
      <div class="gm-page-head-actions">
        <a class="btn secondary" href="users.php">Users</a>
      </div>
    </header>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="ux-panel" id="role-form">
      <div class="ux-panel-head">
        <h2><?= $editRole ? 'Edit role' : 'Add role' ?></h2>
        <?php if ($editRole): ?>
          <a class="muted" href="roles.php">Cancel edit</a>
        <?php endif; ?>
      </div>
      <div style="padding:16px">
        <form method="post" class="cascade gm-task-form" style="padding:0;border:0;box-shadow:none;background:transparent">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="<?= $editRole ? 'update_role' : 'create_role' ?>">
          <?php if ($editRole): ?>
            <input type="hidden" name="id" value="<?= (int) $editRole['id'] ?>">
          <?php endif; ?>

          <div class="field">
            <label for="name">Role name *</label>
            <input type="text" id="name" name="name" required maxlength="191"
                   placeholder="e.g. Manager / IT / Operation Team / Marketing Team"
                   value="<?= e((string) ($editRole['name'] ?? '')) ?>"
                   <?= (($editRole['slug'] ?? '') === 'admin') ? 'readonly' : '' ?>>
            <p class="muted" style="margin:6px 0 0;font-size:12px">
              Ye role type hai (Manager, IT…). Kisi <strong>ek user</strong> ko special access dena ho to
              <a href="users.php#special-access">Users → Special access</a> me user name select karo.
            </p>
          </div>

          <div class="field">
            <label>Default access (checkboxes)</label>
            <p class="muted" style="margin:0 0 8px;font-size:12px">Is role ke users ko by default ye access milega</p>
            <?php
              $lockAdmin = ($editRole['slug'] ?? '') === 'admin';
              $current = $editRole['perms'] ?? [];
              if ($lockAdmin) {
                  $current = role_all_permissions_on();
              }
              echo role_permissions_checkboxes('perm', $current, $lockAdmin);
            ?>
            <?php if ($lockAdmin): ?>
              <p class="muted" style="margin:8px 0 0;font-size:12px">Admin role ke saare access locked hain.</p>
              <?php foreach ($permDefs as $key => $_label): ?>
                <input type="hidden" name="perm[<?= e($key) ?>]" value="1">
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <div class="gm-task-form-actions">
            <button class="btn" type="submit"><?= $editRole ? 'Save role' : 'Add role' ?></button>
          </div>
        </form>
      </div>
    </section>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>Roles</h2>
        <span class="muted"><?= count($roles) ?> active</span>
      </div>
      <div style="padding:16px">
        <div class="table-scroll">
          <table class="table" style="margin:0;border:0;box-shadow:none">
            <thead>
              <tr>
                <th>Role</th>
                <th>Default access</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($roles as $r): ?>
                <?php
                  $on = [];
                  foreach ($r['perms'] as $k => $v) {
                      if ($v) {
                          $on[] = $permDefs[$k] ?? $k;
                      }
                  }
                ?>
                <tr>
                  <td>
                    <strong><?= e($r['name']) ?></strong>
                    <?php if (!empty($r['is_system'])): ?>
                      <span class="pill">System</span>
                    <?php endif; ?>
                  </td>
                  <td class="muted" style="font-size:13px">
                    <?= $on ? e(implode(', ', $on)) : '— No access —' ?>
                  </td>
                  <td style="white-space:nowrap">
                    <a class="btn secondary" href="roles.php?edit=<?= (int) $r['id'] ?>#role-form">Edit</a>
                    <?php if (empty($r['is_system'])): ?>
                      <form method="post" style="display:inline" onsubmit="return confirm('Archive this role?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="archive_role">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <button class="btn secondary" type="submit">Archive</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
