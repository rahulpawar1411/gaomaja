<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pager.php';

auth_require_access('roles.read');

$pdo = auth_boot();
$canCreate = auth_can('roles.create');
$canUpdate = auth_can('roles.update');
$canDelete = auth_can('roles.delete');
$flash = '';
$flashErr = '';
$editId = $canUpdate ? (int) ($_GET['edit'] ?? 0) : 0;
$edit = $editId > 0 ? user_type_get($pdo, $editId) : null;
if ($editId > 0 && !$edit) {
    $editId = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = (string) ($_POST['action'] ?? '');
    $page = max(1, (int) ($_POST['page'] ?? $_GET['page'] ?? 1));

    if ($action === 'create_type' && !$canCreate) {
        $flashErr = 'You do not have permission to add a user type.';
    } elseif ($action === 'create_type') {
        $res = user_type_create($pdo, (string) ($_POST['name'] ?? ''), (array) ($_POST['permissions'] ?? []));
        if (!empty($res['ok'])) {
            header('Location: roles.php?saved=1&page=1');
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to save the user type.';
    }

    if ($action === 'update_type' && !$canUpdate) {
        $flashErr = 'You do not have permission to update a user type.';
    } elseif ($action === 'update_type') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = user_type_update($pdo, $id, (string) ($_POST['name'] ?? ''), (array) ($_POST['permissions'] ?? []));
        if (!empty($res['ok'])) {
            header('Location: roles.php?updated=1&page=' . $page);
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to update the user type.';
        $edit = user_type_get($pdo, $id);
        $editId = $id;
    }

    if ($action === 'delete_type' && !$canDelete) {
        $flashErr = 'You do not have permission to delete a user type.';
    } elseif ($action === 'delete_type') {
        $res = user_type_delete($pdo, (int) ($_POST['id'] ?? 0));
        if (!empty($res['ok'])) {
            header('Location: roles.php?deleted=1&page=' . $page);
            exit;
        }
        $flashErr = $res['error'] ?? 'Unable to delete the user type.';
    }
}

if (isset($_GET['saved'])) {
    $flash = 'User type added.';
}
if (isset($_GET['updated'])) {
    $flash = 'User type updated.';
}
if (isset($_GET['deleted'])) {
    $flash = 'User type deleted.';
}

$typeTotal = user_types_count($pdo);
$pager = pager_state($typeTotal, pager_request_page());
$types = user_types_list($pdo, $pager['per_page'], $pager['offset']);
$formName = (string) ($edit['name'] ?? $_POST['name'] ?? '');
$permissionGroups = user_type_permission_groups();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string) ($_POST['action'] ?? ''), ['create_type', 'update_type'], true)) {
    $formPermissions = user_type_normalize_permissions($_POST['permissions'] ?? []);
} elseif ($edit) {
    $formPermissions = user_type_normalize_permissions($edit['permissions'] ?? '');
} else {
    $formPermissions = user_type_default_permissions();
}
$isEdit = $edit !== null;
$formOpen = $isEdit || ($flashErr !== '' && in_array((string) ($_POST['action'] ?? ''), ['create_type', 'update_type'], true));
$listQuery = [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Role Master — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="page-roles">
  <?php $pageTitle = 'Role Master'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap tm-page">
    <header class="tm-hero">
      <div>
        <p class="tm-kicker">Admin</p>
        <h2>Role Master</h2>
        <p>Manage user types here. Use the access checkboxes to choose Create, Read, Update, and Delete for each section.</p>
      </div>
      <?php if ($canCreate): ?>
      <div class="tm-hero-side">
        <button type="button" class="btn" id="role_form_open">New user type</button>
      </div>
      <?php endif; ?>
    </header>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <section class="tm-panel">
      <div class="tm-panel-head">
        <h3>User type list</h3>
        <span><?= $typeTotal === 1 ? '1 user type' : $typeTotal . ' user types' ?></span>
      </div>
      <?php if (!$types): ?>
        <div class="tm-empty"><strong>No user types yet</strong><p>Use New user type in the top right to add the first type.</p></div>
      <?php else: ?>
        <div class="tm-user-list-wrap">
          <table class="tm-user-list">
            <thead>
              <tr>
                <th>User type</th>
                <th>Access</th>
                <th>Users</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($types as $type): ?>
                <tr>
                  <td data-label="User type"><strong><?= e((string) $type['name']) ?></strong></td>
                  <td data-label="Access"><?= e(user_type_permission_labels($type['permissions'] ?? '')) ?></td>
                  <td data-label="Users"><?= (int) $type['user_count'] ?></td>
                  <td data-label="Action">
                    <div class="tm-card-actions">
                      <?php if ($canUpdate): ?>
                      <a class="btn secondary" href="roles.php?edit=<?= (int) $type['id'] ?>&page=<?= (int) $pager['page'] ?>">Update</a>
                      <?php endif; ?>
                      <?php if ($canDelete): ?>
                      <form method="post" onsubmit="return confirm('Delete this user type?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_type">
                        <input type="hidden" name="id" value="<?= (int) $type['id'] ?>">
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
        <?php pager_render($pager, 'roles.php', $listQuery, 'user type'); ?>
      <?php endif; ?>
    </section>
  </main>

  <?php if ($canCreate || $canUpdate): ?>
  <div class="tm-modal" id="role-form"<?= $formOpen ? '' : ' hidden' ?>>
    <div class="tm-modal-card" role="dialog" aria-modal="true" aria-labelledby="role_form_title">
      <div class="tm-panel-head">
        <h3 id="role_form_title"><?= $isEdit ? 'Update user type' : 'New user type' ?></h3>
        <button type="button" class="btn secondary" id="role_form_close">Close</button>
      </div>
      <form method="post" class="tm-form users-form" id="roles_form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isEdit ? 'update_type' : 'create_type' ?>">
        <input type="hidden" name="id" value="<?= $isEdit ? (int) $edit['id'] : 0 ?>">
        <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
        <div class="users-form-stack">
          <label>User type *
            <input type="text" id="role_name" name="name" required maxlength="80" value="<?= e($formName) ?>" placeholder="e.g. Manager">
          </label>
          <div class="role-access">
            <p>Access</p>
            <div class="role-crud-wrap">
              <table class="role-crud">
                <thead>
                  <tr>
                    <th>Section</th>
                    <th>Create</th>
                    <th>Read</th>
                    <th>Update</th>
                    <th>Delete</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($permissionGroups as $group): ?>
                    <tr>
                      <td><?= e($group['label']) ?></td>
                      <?php foreach (['create', 'read', 'update', 'delete'] as $op): ?>
                        <td>
                          <?php if (isset($group['ops'][$op])): ?>
                            <?php $permKey = $group['key'] . '.' . $op; ?>
                            <label>
                              <input type="checkbox" name="permissions[]" value="<?= e($permKey) ?>" data-section="<?= e($group['key']) ?>" data-op="<?= e($op) ?>"<?= in_array($permKey, $formPermissions, true) ? ' checked' : '' ?>>
                              <span class="tm-sr-only"><?= e($group['label'] . ' ' . $group['ops'][$op]) ?></span>
                            </label>
                          <?php else: ?>
                            <span class="role-crud-na">—</span>
                          <?php endif; ?>
                        </td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="tm-form-actions">
          <button class="btn<?= $isEdit ? ' orange' : '' ?>" type="submit"><?= $isEdit ? 'Update user type' : 'Add user type' ?></button>
          <?php if ($isEdit): ?>
            <a class="btn secondary" href="roles.php?page=<?= (int) $pager['page'] ?>">Cancel</a>
          <?php else: ?>
            <button type="button" class="btn secondary" id="role_form_cancel">Cancel</button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>
  <script src="assets/roles.js?v=2"></script>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
