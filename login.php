<?php
/**
 * Login — mobile + password (role from authorization).
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/todos.php';

if (auth_is_logged_in()) {
    $home = auth_home_url();
    if ($home === 'login.php' || $home === 'logout.php') {
        auth_logout();
    } else {
        header('Location: ' . $home);
        exit;
    }
}

$pdo = db();
ensure_todo_schema($pdo);

$err = '';
$next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
if ($next !== '' && (str_contains($next, '://') || str_starts_with($next, '//'))) {
    $next = '';
}
// Don't bounce back into logout/login loops
$nextBase = basename(parse_url($next, PHP_URL_PATH) ?: $next);
if (in_array($nextBase, ['login.php', 'logout.php', ''], true)) {
    $next = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $res = auth_login(
        $pdo,
        (string) ($_POST['mobile'] ?? ''),
        (string) ($_POST['password'] ?? '')
    );
    if (!empty($res['ok'])) {
        $dest = $next !== '' ? $next : auth_home_url();
        if ($dest === 'login.php' || $dest === 'logout.php') {
            $dest = auth_home_url();
        }
        header('Location: ' . $dest);
        exit;
    }
    $err = $res['error'] ?? 'Login failed';
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="gm-login-body">
  <main class="gm-login-wrap">
    <div class="gm-login-card">
      <h1>GaoMaja</h1>
      <p class="muted">Mobile number aur password se login</p>

      <?php if ($err): ?><div class="alert err"><p><?= e($err) ?></p></div><?php endif; ?>

      <form method="post" class="gm-login-form">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($next) ?>">

        <div class="field">
          <label for="mobile">Mobile *</label>
          <?= mobile_input('mobile', 'mobile', null, ['required' => true]) ?>
        </div>

        <div class="field">
          <label for="password">Password *</label>
          <input type="password" id="password" name="password" required autocomplete="current-password">
        </div>

        <button class="btn" type="submit" style="width:100%">Login</button>
      </form>
    </div>
  </main>
</body>
</html>
