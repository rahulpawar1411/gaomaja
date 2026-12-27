<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/pager.php';

auth_require_access('users.read');

$pdo = auth_boot();
$canCreate = auth_can('users.create');
$canUpdate = auth_can('users.update');
$canDelete = auth_can('users.delete');
$flash = '';
$flashErr = '';
$editId = $canUpdate ? (int) ($_GET['edit'] ?? 0) : 0;
$edit = $editId > 0 ? app_user_get($pdo, $editId) : null;
if ($edit && ($edit['role'] ?? '') === 'admin' && (int) $edit['id'] !== (int) (auth_user()['id'] ?? 0)) {
    $edit = null;
    $editId = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_user' && !$canCreate) {
        $flashErr = 'You do not have permission to add a user.';
    } elseif ($action === 'create_user') {
        $res = app_user_create(
            $pdo,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['mobile'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['user_type'] ?? '')
        );
        if (!empty($res['ok'])) {
            header('Location: users.php?saved=1&page=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to save the user.';
    }

    if ($action === 'update_user' && !$canUpdate) {
        $flashErr = 'You do not have permission to update a user.';
    } elseif ($action === 'update_user') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = app_user_update(
            $pdo,
            $id,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['mobile'] ?? ''),
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['status'] ?? 'active'),
            (string) ($_POST['user_type'] ?? '')
        );
        if (!empty($res['ok'])) {
            $page = max(1, (int) ($_POST['page'] ?? 1));
            header('Location: users.php?updated=1&page=' . $page);
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to update the user.';
        $edit = app_user_get($pdo, $id);
        $editId = $id;
    }

    if ($action === 'archive_user' && !$canDelete) {
        $flashErr = 'You do not have permission to archive a user.';
    } elseif ($action === 'archive_user') {
        $res = app_user_archive($pdo, (int) ($_POST['id'] ?? 0));
        if (!empty($res['ok'])) {
            $page = max(1, (int) ($_POST['page'] ?? 1));
            header('Location: users.php?archived=1&page=' . $page);
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to archive the user.';
    }
}

if (isset($_GET['saved'])) {
    $flash = 'User added.';
}
if (isset($_GET['updated'])) {
    $flash = 'User updated.';
}
if (isset($_GET['archived'])) {
    $flash = 'User archived.';
}

$userTotal = app_users_count($pdo);
$pager = pager_state($userTotal, pager_request_page());
$users = app_users_list($pdo, $pager['per_page'], $pager['offset']);
$formName = (string) ($edit['name'] ?? $_POST['name'] ?? '');
$formMobile = (string) ($edit['mobile'] ?? $_POST['mobile'] ?? '');
$formStatus = (string) ($edit['status'] ?? $_POST['status'] ?? 'active');
$formType = (string) ($edit['user_type'] ?? $_POST['user_type'] ?? '');
$userTypes = app_user_types($pdo);
$isEdit = $edit !== null;
$formOpen = $isEdit || ($flashErr !== '' && in_array((string) ($_POST['action'] ?? ''), ['create_user', 'update_user'], true));
$listQuery = [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Users — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="page-users">
  <?php $pageTitle = 'Users'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap tm-page">
    <header class="tm-hero">
      <div>
        <p class="tm-kicker">Team</p>
        <h2>Users</h2>
        <p><?= $canCreate ? 'Review the user list below. Use New user to add a person with a mobile number, user type, and password.' : 'Review the user list below.' ?></p>
      </div>
      <?php if ($canCreate): ?>
      <div class="tm-hero-side">
        <button type="button" class="btn" id="user_form_open">New user</button>
      </div>
      <?php endif; ?>
    </header>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="tm-panel">
      <div class="tm-panel-head">
        <h3>User list</h3>
        <span><?= $userTotal === 1 ? '1 user' : $userTotal . ' users' ?></span>
      </div>
      <?php if (!$users): ?>
        <div class="tm-empty"><strong>No users yet</strong><p>Use New user in the top right to create the first user.</p></div>
      <?php else: ?>
        <div class="tm-user-list-wrap">
          <table class="tm-user-list">
            <thead>
              <tr>
                <th>User</th>
                <th>Mobile</th>
                <th>User type</th>
                <th>Role</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
                <tr class="<?= ($u['status'] ?? '') === 'archived' ? 'is-archived' : '' ?>">
                  <td data-label="User">
                    <div class="tm-user-cell">
                      <span class="tm-avatar"><?= e(tm_initials((string) $u['name'])) ?></span>
                      <strong><?= e((string) $u['name']) ?></strong>
                    </div>
                  </td>
                  <td data-label="Mobile"><?= e(format_mobile((string) $u['mobile'])) ?></td>
                  <td data-label="User type"><?= e(app_user_type_label($pdo, (string) ($u['user_type'] ?? ''))) ?></td>
                  <td data-label="Role"><span class="tm-pill"><?= e(ucfirst((string) $u['role'])) ?></span></td>
                  <td data-label="Status">
                    <span class="tm-pill <?= ($u['status'] ?? '') === 'active' ? 'tm-pill-completed' : 'tm-pill-open' ?>"><?= e(ucfirst((string) $u['status'])) ?></span>
                  </td>
                  <td data-label="Action">
                    <div class="tm-card-actions">
                      <?php if ($canUpdate): ?>
                      <a class="btn secondary" href="users.php?edit=<?= (int) $u['id'] ?>&page=<?= (int) $pager['page'] ?>">Update</a>
                      <?php endif; ?>
                      <?php if ($canDelete && ($u['role'] ?? '') !== 'admin' && ($u['status'] ?? '') === 'active'): ?>
                        <form method="post" onsubmit="return confirm('Archive this user?');">
                          <?= csrf_field() ?>
                          <input type="hidden" name="action" value="archive_user">
                          <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                          <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
                          <button class="btn secondary" type="submit">Archive</button>
                        </form>
                      <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php pager_render($pager, 'users.php', $listQuery, 'user'); ?>
      <?php endif; ?>
    </section>
  </main>

  <?php if ($canCreate || $canUpdate): ?>
  <div class="tm-modal" id="user-form"<?= $formOpen ? '' : ' hidden' ?>>
    <div class="tm-modal-card" role="dialog" aria-modal="true" aria-labelledby="user_form_title">
      <div class="tm-panel-head">
        <h3 id="user_form_title"><?= $isEdit ? 'Update user' : 'New user' ?></h3>
        <button type="button" class="btn secondary" id="user_form_close">Close</button>
      </div>
      <form method="post" class="tm-form users-form" id="users_form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" id="user_action" value="<?= $isEdit ? 'update_user' : 'create_user' ?>">
        <input type="hidden" name="id" id="user_id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">
        <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
        <div class="users-form-stack">
          <label>Name *
            <input type="text" id="user_name" name="name" required maxlength="191" value="<?= e($formName) ?>" placeholder="Full name">
          </label>
          <label>Mobile *
            <?= mobile_input('user_mobile', 'mobile', $formMobile, ['required' => true, 'placeholder' => '10-digit mobile']) ?>
          </label>
          <label>User type<?= ($isEdit && ($edit['role'] ?? '') === 'admin') ? '' : ' *' ?>
            <select id="user_type" name="user_type"<?= ($isEdit && ($edit['role'] ?? '') === 'admin') ? '' : ' required' ?>>
              <option value="">Select user type</option>
              <?php foreach ($userTypes as $typeKey => $typeLabel): ?>
                <option value="<?= e($typeKey) ?>"<?= $formType === $typeKey ? ' selected' : '' ?>><?= e($typeLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label><?= $isEdit ? 'New password' : 'Password *' ?>
            <input type="password" id="user_password" name="password" <?= $isEdit ? '' : 'required' ?> minlength="4" autocomplete="new-password" placeholder="<?= $isEdit ? 'Leave blank to keep the current password' : 'At least 4 characters' ?>">
          </label>
          <?php if ($isEdit && ($edit['role'] ?? '') !== 'admin'): ?>
            <label>Status
              <select id="user_status" name="status">
                <option value="active"<?= $formStatus === 'active' ? ' selected' : '' ?>>Active</option>
                <option value="archived"<?= $formStatus === 'archived' ? ' selected' : '' ?>>Archived</option>
              </select>
            </label>
          <?php endif; ?>
        </div>
        <div class="tm-form-actions">
          <button class="btn<?= $isEdit ? ' orange' : '' ?>" type="submit" id="user_submit"><?= $isEdit ? 'Update user' : 'Add user' ?></button>
          <?php if ($isEdit): ?>
            <a class="btn secondary" href="users.php?page=<?= (int) $pager['page'] ?>">Cancel</a>
          <?php else: ?>
            <button type="button" class="btn secondary" id="user_form_cancel">Cancel</button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
  <script src="assets/users.js?v=1"></script>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
