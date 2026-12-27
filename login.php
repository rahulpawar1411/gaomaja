<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';

auth_boot();
auth_refresh();
if (auth_is_logged_in()) {
    header('Location: ' . auth_home());
    exit;
}

$error = '';
$mobile = '';
$next = trim((string) ($_GET['next'] ?? $_POST['next'] ?? 'location.php'));
$allowed = ['location.php', 'templates.php', 'users.php', 'roles.php', 'tasks.php', 'task_view.php', 'projects.php', 'project_view.php'];
if (!in_array($next, $allowed, true)) {
    $next = 'location.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $mobile = normalize_mobile((string) ($_POST['mobile'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if (auth_login($mobile, $password)) {
        $nextPermission = [
            'users.php' => 'users',
            'roles.php' => 'roles',
            'templates.php' => 'import_export',
            'location.php' => 'location',
            'projects.php' => 'projects',
            'project_view.php' => 'projects',
            'tasks.php' => 'projects',
            'task_view.php' => 'projects',
        ];
        $needed = $nextPermission[$next] ?? '';
        if ($needed !== '' && auth_can($needed)) {
            header('Location: ' . $next);
        } else {
            header('Location: ' . auth_home());
        }
        exit;
    }
    $error = 'Invalid mobile number or password.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="login-body login-page">
  <div class="login-shell">
    <section class="login-hero">
      <div class="login-hero-brand">
        <span class="login-brand-mark" aria-hidden="true">G</span>
        <span>GaoMaja CRM</span>
      </div>
      <h2>Projects, tasks, and daily updates in one workspace.</h2>
      <p>Assign work with To and CC, track location, and review the latest update first.</p>
      <ul class="login-points">
        <li>Project and task records</li>
        <li>Team assignment and status</li>
        <li>Daily updates with files</li>
      </ul>
    </section>
    <main class="login-card ux-panel">
      <div class="login-brand">
        <div class="login-brand-mark" aria-hidden="true">G</div>
        <h1>Sign in</h1>
        <p>Enter your 10-digit mobile number and password</p>
      </div>
      <?php if ($error): ?><div class="alert err"><p><?= e($error) ?></p></div><?php endif; ?>
      <form method="post" class="login-form">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <div class="field">
          <label for="login_mobile">Mobile number</label>
          <?= mobile_input('login_mobile', 'mobile', $mobile, ['required' => true, 'placeholder' => '10-digit mobile']) ?>
        </div>
        <div class="field">
          <label for="login_password">Password</label>
          <input type="password" id="login_password" name="password" required autocomplete="current-password">
        </div>
        <button class="btn" type="submit">Login</button>
      </form>
    </main>
  </div>
</body>
</html>
