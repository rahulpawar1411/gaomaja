<?php
/**
 * App shell — CRM workspace.
 */
$base = $base ?? '';
$locationHref = $base . 'location.php';
$templatesHref = $base . 'templates.php';
$usersHref = $base . 'users.php';
$rolesHref = $base . 'roles.php';
$projectsHref = $base . 'projects.php';
$logoutHref = $base . 'logout.php';

$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$pageTitle = $pageTitle ?? '';
$templatesOn = in_array($script, ['templates.php', 'download_template.php', 'download_export.php', 'import.php'], true);
$locationOn = $script === 'location.php' || $script === 'index.php';
$usersOn = $script === 'users.php';
$rolesOn = $script === 'roles.php';
$projectsOn = in_array($script, ['projects.php', 'project_view.php', 'tasks.php', 'task_view.php'], true);

$me = function_exists('auth_user') ? auth_user() : null;
$isAdmin = function_exists('auth_is_admin') ? auth_is_admin() : false;
$canProjects = function_exists('auth_can') ? auth_can('projects.read') : $isAdmin;
$canLocation = function_exists('auth_can') ? auth_can('location.read') : true;
$canImport = function_exists('auth_can') ? auth_can('import_export.read') : $isAdmin;
$canRoles = function_exists('auth_can') ? auth_can('roles.read') : $isAdmin;
$canUsers = function_exists('auth_can') ? auth_can('users.read') : $isAdmin;
$homeHref = function_exists('auth_home') ? ($base . auth_home()) : $projectsHref;
$userName = trim((string) ($me['name'] ?? ''));
$userRole = trim((string) ($me['role'] ?? ''));
$userMobile = function_exists('format_mobile') ? format_mobile((string) ($me['mobile'] ?? '')) : (string) ($me['mobile'] ?? '');
$userInitials = function_exists('tm_initials') && $userName !== ''
    ? tm_initials($userName)
    : strtoupper(substr($userName !== '' ? $userName : 'U', 0, 1));
$userStatus = 'active';
$userCreated = '';
$userTypeLabel = '—';
if ($me && function_exists('app_user_get') && function_exists('db')) {
    try {
        $profileRow = app_user_get(db(), (int) ($me['id'] ?? 0));
        if ($profileRow) {
            $userName = trim((string) ($profileRow['name'] ?? $userName));
            $userRole = trim((string) ($profileRow['role'] ?? $userRole));
            $userMobile = function_exists('format_mobile')
                ? format_mobile((string) ($profileRow['mobile'] ?? ''))
                : (string) ($profileRow['mobile'] ?? $userMobile);
            $userStatus = trim((string) ($profileRow['status'] ?? 'active'));
            $userCreated = trim((string) ($profileRow['created_at'] ?? ''));
            if (function_exists('app_user_type_label')) {
                $userTypeLabel = app_user_type_label(db(), (string) ($profileRow['user_type'] ?? ''));
            }
            if ($userName !== '' && function_exists('tm_initials')) {
                $userInitials = tm_initials($userName);
            }
        }
    } catch (Throwable $e) {
        $userStatus = 'active';
    }
}
$userCreatedLabel = $userCreated !== '' ? substr($userCreated, 0, 10) : '—';
$userRoleLabel = $userRole !== '' ? ucfirst($userRole) : 'User';
$userStatusLabel = $userStatus !== '' ? ucfirst($userStatus) : 'Active';

if (function_exists('csrf_token')) {
    $csrfTok = csrf_token();
} else {
    $csrfTok = '';
}

$ico = static function (string $name): string {
    $paths = [
        'location' => '<path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.4"/>',
        'projects' => '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><path d="M8 9h8M8 12.5h8M8 16h5"/>',
        'import' => '<path d="M12 4v10"/><path d="M8 10l4 4 4-4"/><path d="M5 18h14"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3.5 18c.6-3 2.6-4.5 5.5-4.5S14 15 14.5 18"/><circle cx="17" cy="9" r="2.4"/><path d="M16.2 13.6c1.8.4 3.2 1.6 3.8 3.9"/>',
        'roles' => '<path d="M12 3.5 4.8 7.2v5.1c0 4.2 2.9 7.3 7.2 8.7 4.3-1.4 7.2-4.5 7.2-8.7V7.2L12 3.5z"/><path d="M9.2 12.1 11.1 14l3.8-4"/>',
        'logout' => '<path d="M10 6H6.5A1.5 1.5 0 0 0 5 7.5v9A1.5 1.5 0 0 0 6.5 18H10"/><path d="M10 12h9"/><path d="M16 8.5 19.5 12 16 15.5"/>',
    ];
    $d = $paths[$name] ?? $paths['projects'];
    return '<svg class="app-side-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
};
?>
<meta name="csrf-token" content="<?= e($csrfTok) ?>">
<script>window.GM_CSRF = <?= json_encode($csrfTok, JSON_UNESCAPED_UNICODE) ?>;</script>

<div class="app-shell">
  <aside class="app-sidebar" id="appSidebar" aria-label="Main menu">
    <div class="app-sidebar-brand">
      <a href="<?= e($homeHref) ?>" class="app-brand-link">
        <span class="app-brand-mark" aria-hidden="true">G</span>
        <span class="app-brand-copy">
          <span class="app-brand-text">GaoMaja</span>
          <span class="app-brand-sub">CRM workspace</span>
        </span>
      </a>
    </div>

    <nav class="app-side-nav">
      <div class="app-nav-group">
        <p class="app-nav-label">Workspace</p>
        <?php if ($canProjects): ?>
        <a class="app-side-link<?= $projectsOn ? ' is-on' : '' ?>" href="<?= e($projectsHref) ?>">
          <?= $ico('projects') ?>
          <span class="app-side-text">Projects / Tasks</span>
        </a>
        <?php endif; ?>
        <?php if ($canLocation): ?>
        <a class="app-side-link<?= $locationOn ? ' is-on' : '' ?>" href="<?= e($locationHref) ?>">
          <?= $ico('location') ?>
          <span class="app-side-text">Location</span>
        </a>
        <?php endif; ?>
      </div>
      <?php if ($canImport || $canRoles || $canUsers): ?>
        <div class="app-nav-group">
          <p class="app-nav-label">Admin</p>
          <?php if ($canImport): ?>
          <a class="app-side-link<?= $templatesOn ? ' is-on' : '' ?>" href="<?= e($templatesHref) ?>">
            <?= $ico('import') ?>
            <span class="app-side-text">Import / Export</span>
          </a>
          <?php endif; ?>
          <?php if ($canRoles): ?>
          <a class="app-side-link<?= $rolesOn ? ' is-on' : '' ?>" href="<?= e($rolesHref) ?>">
            <?= $ico('roles') ?>
            <span class="app-side-text">Role Master</span>
          </a>
          <?php endif; ?>
          <?php if ($canUsers): ?>
          <a class="app-side-link<?= $usersOn ? ' is-on' : '' ?>" href="<?= e($usersHref) ?>">
            <?= $ico('users') ?>
            <span class="app-side-text">Users</span>
          </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </nav>

    <div class="app-sidebar-bottom">
      <?php if ($me): ?>
        <button type="button" class="app-sidebar-user" id="appProfileOpen" aria-haspopup="dialog" aria-controls="appProfilePanel" aria-expanded="false">
          <span class="app-avatar" aria-hidden="true"><?= e($userInitials) ?></span>
          <div>
            <strong><?= e($userName) ?></strong>
            <span><?= e($userRoleLabel) ?> · Profile</span>
          </div>
        </button>
      <?php endif; ?>
      <a class="app-side-link app-side-logout" href="<?= e($logoutHref) ?>">
        <?= $ico('logout') ?>
        <span class="app-side-text">Logout</span>
      </a>
    </div>
  </aside>

  <div class="app-overlay" id="appOverlay" hidden></div>

  <?php if ($me): ?>
  <div class="tm-modal app-profile" id="appProfilePanel" hidden>
    <div class="tm-modal-card app-profile-card" role="dialog" aria-modal="true" aria-labelledby="appProfileTitle">
      <div class="tm-panel-head">
        <h3 id="appProfileTitle">Profile</h3>
        <button type="button" class="btn secondary" id="appProfileClose">Close</button>
      </div>
      <div class="app-profile-body">
        <div class="app-profile-hero">
          <span class="app-profile-avatar" aria-hidden="true"><?= e($userInitials) ?></span>
          <div>
            <strong><?= e($userName) ?></strong>
            <span><?= e($userRoleLabel) ?></span>
          </div>
        </div>
        <dl class="app-profile-details">
          <div>
            <dt>Name</dt>
            <dd><?= e($userName) ?></dd>
          </div>
          <div>
            <dt>Mobile</dt>
            <dd><?= e($userMobile) ?></dd>
          </div>
          <div>
            <dt>User type</dt>
            <dd><?= e($userTypeLabel) ?></dd>
          </div>
          <div>
            <dt>Role</dt>
            <dd><?= e($userRoleLabel) ?></dd>
          </div>
          <div>
            <dt>Status</dt>
            <dd><?= e($userStatusLabel) ?></dd>
          </div>
          <div>
            <dt>Member since</dt>
            <dd><?= e($userCreatedLabel) ?></dd>
          </div>
        </dl>
        <div class="tm-form-actions app-profile-actions">
          <a class="btn secondary" href="<?= e($logoutHref) ?>">Logout</a>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="app-main">
    <header class="app-topbar">
      <button type="button" class="app-menu-btn" id="appMenuBtn" aria-label="Menu" aria-controls="appSidebar" aria-expanded="false">
        <span></span><span></span><span></span>
      </button>
      <div class="app-topbar-title">
        <?php if ($pageTitle !== ''): ?>
          <h1><?= e($pageTitle) ?></h1>
        <?php else: ?>
          <h1>GaoMaja</h1>
        <?php endif; ?>
      </div>
      <?php if ($me): ?>
        <div class="app-topbar-right">
          <button type="button" class="app-topbar-who" id="appProfileOpenTop" aria-haspopup="dialog" aria-controls="appProfilePanel" aria-expanded="false">
            <span class="app-topbar-avatar" aria-hidden="true"><?= e($userInitials) ?></span>
            <span>
              <strong><?= e($userName) ?></strong>
              <small><?= e($userRoleLabel) ?></small>
            </span>
          </button>
        </div>
      <?php endif; ?>
    </header>
    <div class="app-content">
