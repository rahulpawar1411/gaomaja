<?php
/**
 * App shell — menus by Role Master permissions.
 */
require_once __DIR__ . '/auth.php';

$base = $base ?? '';
$locationHref = $base . 'location.php';
$templatesHref = $base . 'templates.php';
$usersHref = $base . 'users.php';
$rolesHref = $base . 'roles.php';
$myTodosHref = $base . 'my_todos.php';
$otherTodosHref = $base . 'other_todos.php';
$userTasksHref = $base . 'user_tasks.php';
$logoutHref = $base . 'logout.php';
$loginHref = $base . 'login.php';

$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$pageTitle = $pageTitle ?? '';

$authName = auth_display_name();
$roleName = auth_role_name();

$canLocation = auth_can('location');
$canUsers = auth_can('users');
$canRoles = auth_can('roles');
$canImport = auth_can('import_export');
$canMyTasks = auth_can('my_tasks');
$canOtherManage = auth_can('other_tasks_manage');
$canAssigned = auth_can('other_tasks_assigned');

$showMaster = $canLocation || $canUsers || $canRoles || $canImport;
$showTasks = $canMyTasks || $canOtherManage;
$assignedOnly = $canAssigned && !$canOtherManage && !$canMyTasks && !$showMaster;

$masterPages = ['location.php', 'import.php', 'templates.php', 'download_template.php', 'download_export.php', 'users.php', 'roles.php'];
$masterOpen = $showMaster && in_array($script, $masterPages, true);
$templatesOn = in_array($script, ['templates.php', 'download_template.php', 'download_export.php', 'import.php'], true);
$usersOn = $script === 'users.php';
$rolesOn = $script === 'roles.php';

$myTaskPages = ['projects.php', 'todos.php', 'my_todos.php', 'todo_view.php'];
$taskOpen = $showTasks && in_array($script, array_merge($myTaskPages, ['other_todos.php', 'other_todo_view.php']), true);
$myTasksOn = in_array($script, $myTaskPages, true);
$otherTasksOn = $script === 'other_todos.php' || ($script === 'other_todo_view.php' && $canOtherManage);
$userTasksOn = $script === 'user_tasks.php' || ($script === 'other_todo_view.php' && !$canOtherManage && $canAssigned);

if (function_exists('csrf_token')) {
    $csrfTok = csrf_token();
} else {
    $csrfTok = '';
}

$brandHref = auth_home_url();
?>
<meta name="csrf-token" content="<?= e($csrfTok) ?>">
<script>window.GM_CSRF = <?= json_encode($csrfTok, JSON_UNESCAPED_UNICODE) ?>;</script>

<div class="app-shell">
  <aside class="app-sidebar" id="appSidebar" aria-label="Main menu">
    <div class="app-sidebar-brand">
      <a href="<?= e($base . $brandHref) ?>" class="app-brand-link">
        <span class="app-brand-mark" aria-hidden="true">G</span>
        <span class="app-brand-text">GaoMaja</span>
      </a>
    </div>

    <nav class="app-side-nav">
      <?php if ($showMaster): ?>
      <div class="app-nav-group wp-menu<?= $masterOpen ? ' is-open' : '' ?>" data-wp-menu>
        <button type="button" class="app-side-link wp-menu-toggle<?= $masterOpen ? ' is-on' : '' ?>" aria-expanded="<?= $masterOpen ? 'true' : 'false' ?>" data-wp-toggle>
          <span class="app-side-ico" aria-hidden="true">▣</span>
          <span class="app-side-text">Master</span>
          <span class="wp-menu-arrow" aria-hidden="true"></span>
        </button>
        <div class="wp-submenu"<?= $masterOpen ? '' : ' hidden' ?>>
          <?php if ($canLocation): ?>
            <a class="wp-submenu-link<?= $script === 'location.php' ? ' is-on' : '' ?>" href="<?= e($locationHref) ?>">Location</a>
          <?php endif; ?>
          <?php if ($canRoles): ?>
            <a class="wp-submenu-link<?= $rolesOn ? ' is-on' : '' ?>" href="<?= e($rolesHref) ?>">Role Master</a>
          <?php endif; ?>
          <?php if ($canUsers): ?>
            <a class="wp-submenu-link<?= $usersOn ? ' is-on' : '' ?>" href="<?= e($usersHref) ?>">Users</a>
          <?php endif; ?>
          <?php if ($canImport): ?>
            <a class="wp-submenu-link<?= $templatesOn ? ' is-on' : '' ?>" href="<?= e($templatesHref) ?>">Import / Export</a>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <?php if ($showTasks): ?>
      <div class="app-nav-group wp-menu<?= $taskOpen ? ' is-open' : '' ?>" data-wp-menu>
        <button type="button" class="app-side-link wp-menu-toggle<?= $taskOpen ? ' is-on' : '' ?>" aria-expanded="<?= $taskOpen ? 'true' : 'false' ?>" data-wp-toggle>
          <span class="app-side-ico" aria-hidden="true">☑</span>
          <span class="app-side-text">Tasks</span>
          <span class="wp-menu-arrow" aria-hidden="true"></span>
        </button>
        <div class="wp-submenu"<?= $taskOpen ? '' : ' hidden' ?>>
          <?php if ($canMyTasks): ?>
            <a class="wp-submenu-link<?= $myTasksOn ? ' is-on' : '' ?>" href="<?= e($myTodosHref) ?>">My Tasks</a>
          <?php endif; ?>
          <?php if ($canOtherManage): ?>
            <a class="wp-submenu-link<?= $otherTasksOn ? ' is-on' : '' ?>" href="<?= e($otherTodosHref) ?>">Other Tasks</a>
          <?php endif; ?>
          <?php if ($canAssigned && !$canOtherManage): ?>
            <a class="wp-submenu-link<?= $userTasksOn ? ' is-on' : '' ?>" href="<?= e($userTasksHref) ?>">My Assigned Tasks</a>
          <?php endif; ?>
        </div>
      </div>
      <?php elseif ($assignedOnly || ($canAssigned && !$showTasks)): ?>
      <div class="app-nav-group">
        <a class="app-side-link<?= $userTasksOn ? ' is-on' : '' ?>" href="<?= e($userTasksHref) ?>">
          <span class="app-side-ico" aria-hidden="true">☑</span>
          <span class="app-side-text">My Assigned Tasks</span>
        </a>
      </div>
      <?php endif; ?>
    </nav>

    <div class="app-sidebar-bottom">
      <div class="app-sidebar-foot">Thank you for creating with<br>GaoMaja</div>
    </div>
  </aside>

  <div class="app-main">
    <header class="app-topbar">
      <div class="app-topbar-title">
        <?php if ($pageTitle !== ''): ?>
          <h1><?= e($pageTitle) ?></h1>
        <?php else: ?>
          <h1>GaoMaja</h1>
        <?php endif; ?>
      </div>
      <div class="app-topbar-right">
        <?php if ($authName !== ''): ?>
          <span class="gm-auth-name muted">
            <?= e($authName) ?><?= $roleName !== '' ? ' · ' . e($roleName) : '' ?>
          </span>
          <a class="btn secondary" href="<?= e($logoutHref) ?>">Logout</a>
        <?php else: ?>
          <a class="btn secondary" href="<?= e($loginHref) ?>">Login</a>
        <?php endif; ?>
      </div>
    </header>
    <div class="app-content">
