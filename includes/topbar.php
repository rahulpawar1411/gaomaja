<?php
/**
 * App shell: left sidebar + top header + content open.
 * For admin/* pages set: $base = '../';
 * Optional: $pageTitle (string)
 * Close with: require app_end.php before </body>
 */
if (!isset($me) && function_exists('auth_user')) {
    $me = auth_user();
}
$base = $base ?? '';
$logoutHref = $base . 'logout.php';
$loginHref = $base . 'login.php';
$dashHref = $base . 'dashboard.php';
$usersHref = $base . 'users.php';
$reportsHref = $base . 'reports.php';
$tasksHref = $base . 'tasks.php';
$projectHref = $base . 'project.php';
$projectDailyHref = $base . 'project_daily.php';
$projectBankHref = $base . 'project_bank.php';
$projectDiaryHref = $base . 'project_diary.php';
$projectApproveHref = $base . 'project_approvals.php';
$indexHref = $base . 'location.php';
$locationHref = $indexHref;
$settingsHref = $base . 'settings.php';
$profileSelfHref = $base . 'profile.php?id=' . (int) ($me['id'] ?? 0);
$adminHref = ($base === '../') ? 'index.php' : 'admin/';

$script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$inAdmin = (strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/admin/') !== false);
$isAdminUser = !empty($me) && function_exists('auth_is_admin') && auth_is_admin($me);
$pageTitle = $pageTitle ?? '';

$navOn = static function (array $files) use ($script, $inAdmin): string {
    if (in_array('__admin__', $files, true) && $inAdmin) {
        return ' is-on';
    }
    return in_array($script, $files, true) ? ' is-on' : '';
};

if (function_exists('csrf_token')) {
    $csrfTok = csrf_token();
} else {
    $csrfTok = '';
}

/* Field workers: simplified menu */
$isFieldLite = !empty($me)
    && !$isAdminUser
    && in_array((string) ($me['role_code'] ?? ''), ['FARMER', 'US'], true);

$initial = 'U';
if (!empty($me)) {
    $initial = (string) ($me['name'] ?? 'U');
    $initial = function_exists('mb_substr')
        ? mb_substr($initial, 0, 1, 'UTF-8')
        : substr($initial, 0, 1);
}
?>
<meta name="csrf-token" content="<?= e($csrfTok) ?>">
<script>window.GM_CSRF = <?= json_encode($csrfTok, JSON_UNESCAPED_UNICODE) ?>;</script>

<div class="app-shell">
  <aside class="app-sidebar" id="appSidebar" aria-label="Main menu">
    <div class="app-sidebar-brand">
      <a href="<?= e(!empty($me) ? $dashHref : $loginHref) ?>">GaoMaja</a>
      <button type="button" class="app-sidebar-close d-lg-none" id="sidebarClose" aria-label="Close">×</button>
    </div>

    <?php if (!empty($me)): ?>
      <nav class="app-side-nav">
        <div class="app-nav-group">
          <div class="app-nav-label">मुख्य</div>
          <a class="app-side-link<?= $navOn(['dashboard.php', 'home.php']) ?>" href="<?= e($dashHref) ?>">
            <span class="app-side-ico">▣</span>
            <span class="app-side-text">Dashboard</span>
          </a>
        </div>

        <?php if (!$isFieldLite): ?>
          <div class="app-nav-group">
            <div class="app-nav-label">व्यवस्थापन</div>
            <?php if ($isAdminUser): ?>
              <a class="app-side-link<?= $navOn(['__admin__']) ?>" href="<?= e($adminHref) ?>">
                <span class="app-side-ico">⚙</span>
                <span class="app-side-text">Admin</span>
              </a>
            <?php endif; ?>
            <a class="app-side-link<?= (!$inAdmin && in_array($script, ['location.php', 'index.php'], true)) ? ' is-on' : '' ?>" href="<?= e($locationHref) ?>">
              <span class="app-side-ico">⌖</span>
              <span class="app-side-text">Location</span>
            </a>
            <a class="app-side-link<?= $navOn(['users.php', 'user_edit.php']) ?>" href="<?= e($usersHref) ?>">
              <span class="app-side-ico">☺</span>
              <span class="app-side-text">Users</span>
            </a>
          </div>
        <?php endif; ?>

        <div class="app-nav-group">
          <div class="app-nav-label">काम</div>
          <a class="app-side-link<?= $navOn(['project.php', 'project_gs.php', 'project_village.php']) ?>" href="<?= e($projectHref) ?>">
            <span class="app-side-ico">⌂</span>
            <span class="app-side-text">प्रकल्प</span>
          </a>
          <a class="app-side-link<?= $navOn(['project_daily.php']) ?>" href="<?= e($projectDailyHref) ?>">
            <span class="app-side-ico">◎</span>
            <span class="app-side-text">D01 दैनंदिन</span>
          </a>
          <a class="app-side-link<?= $navOn(['project_bank.php']) ?>" href="<?= e($projectBankHref) ?>">
            <span class="app-side-ico">₹</span>
            <span class="app-side-text">बँक बोर्ड</span>
          </a>
          <a class="app-side-link<?= $navOn(['project_diary.php']) ?>" href="<?= e($projectDiaryHref) ?>">
            <span class="app-side-ico">✎</span>
            <span class="app-side-text">डायरी</span>
          </a>
          <?php if ($isAdminUser || (!$isFieldLite && in_array((string) ($me['role_code'] ?? ''), ['MD', 'ED', 'CC', 'PD', 'FD', 'ADMIN'], true))): ?>
            <a class="app-side-link<?= $navOn(['project_approvals.php']) ?>" href="<?= e($projectApproveHref) ?>">
              <span class="app-side-ico">✓</span>
              <span class="app-side-text">मंजुरी</span>
            </a>
          <?php endif; ?>
          <a class="app-side-link<?= $navOn(['tasks.php', 'task.php']) ?>" href="<?= e($tasksHref) ?>">
            <span class="app-side-ico">☑</span>
            <span class="app-side-text">Tasks</span>
          </a>
          <?php if (!$isFieldLite || $isAdminUser): ?>
            <a class="app-side-link<?= $navOn(['reports.php']) ?>" href="<?= e($reportsHref) ?>">
              <span class="app-side-ico">▤</span>
              <span class="app-side-text">Reports</span>
            </a>
          <?php endif; ?>
        </div>

        <div class="app-nav-group">
          <div class="app-nav-label">खाते</div>
          <a class="app-side-link<?= $navOn(['profile.php']) ?>" href="<?= e($profileSelfHref) ?>">
            <span class="app-side-ico">◉</span>
            <span class="app-side-text">Profile</span>
          </a>
          <a class="app-side-link<?= $navOn(['settings.php']) ?>" href="<?= e($settingsHref) ?>">
            <span class="app-side-ico">☰</span>
            <span class="app-side-text">Settings</span>
          </a>
        </div>
      </nav>

      <div class="app-sidebar-bottom">
        <a class="app-side-link app-side-logout" href="<?= e($logoutHref) ?>">
          <span class="app-side-ico">⇦</span>
          <span class="app-side-text">Logout</span>
        </a>
        <div class="app-sidebar-foot">GMUF · Rural Field</div>
      </div>

    <?php else: ?>
      <nav class="app-side-nav">
        <div class="app-nav-group">
          <div class="app-nav-label">प्रवेश</div>
          <a class="app-side-link<?= $script === 'login.php' ? ' is-on' : '' ?>" href="<?= e($loginHref) ?>">
            <span class="app-side-ico">⇢</span>
            <span class="app-side-text">Login</span>
          </a>
          <a class="app-side-link<?= in_array($script, ['location.php', 'index.php'], true) ? ' is-on' : '' ?>" href="<?= e($locationHref) ?>">
            <span class="app-side-ico">⌖</span>
            <span class="app-side-text">Location</span>
          </a>
        </div>
      </nav>
      <div class="app-sidebar-bottom">
        <div class="app-sidebar-foot">GMUF · Rural Field</div>
      </div>
    <?php endif; ?>
  </aside>

  <div class="app-overlay d-lg-none" id="sidebarOverlay" hidden></div>

  <div class="app-main">
    <header class="app-topbar">
      <button type="button" class="app-menu-btn d-lg-none" id="sidebarOpen" aria-label="Menu">☰</button>
      <div class="app-topbar-title">
        <?php if ($pageTitle !== ''): ?>
          <h1><?= e($pageTitle) ?></h1>
        <?php else: ?>
          <h1>GaoMaja</h1>
        <?php endif; ?>
      </div>
      <div class="app-topbar-right">
        <?php require __DIR__ . '/google_translate.php'; ?>
        <?php if (!empty($me)): ?>
          <span class="app-topbar-who d-none d-sm-inline"><?= e($me['name'] ?? '') ?> · <?= e($me['role_code'] ?? '') ?></span>
          <a class="app-topbar-avatar" href="<?= e($profileSelfHref) ?>" title="Profile"><?= e($initial) ?></a>
        <?php else: ?>
          <a class="btn btn-sm" href="<?= e($loginHref) ?>" style="padding:6px 12px">Login</a>
        <?php endif; ?>
      </div>
    </header>
    <div class="app-content">
