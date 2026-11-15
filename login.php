<?php
require_once __DIR__ . '/includes/boot.php';
app_boot_errors();
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
try {
    auth_start();
    ensure_tasks_schema(db());
    ensure_admin_user(db());
} catch (Throwable $e) {
    if (app_debug_enabled()) {
        app_render_fatal($e);
        exit;
    }
    http_response_code(500);
    echo 'Login boot error. Enable debug in config/db.php.';
    exit;
}
if (auth_user()) {
    header('Location: dashboard.php');
    exit;
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $res = auth_login_by_mobile(trim((string) ($_POST['mobile'] ?? '')));
        if ($res['ok']) {
            header('Location: dashboard.php');
            exit;
        }
        $error = $res['error'] ?? 'Login failed';
    } catch (Throwable $e) {
        if (app_debug_enabled()) {
            app_render_fatal($e);
            exit;
        }
        $error = 'Login failed (server error)';
    }
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GaoMaja — Login</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="login-body">
  <div class="login-translate-wrap">
    <?php require __DIR__ . '/includes/google_translate.php'; ?>
  </div>
  <main class="login-page">
    <div class="login-card">
      <div class="login-brand">
        <div class="login-brand-mark">GM</div>
        <h1>GaoMaja</h1>
        <p>ग्रामीण फील्ड व्यवस्थापन · फक्त मोबाईल</p>
      </div>
      <?php if ($error): ?>
        <div class="alert err"><?= e($error) ?></div>
      <?php endif; ?>
      <form method="post" class="cascade" style="box-shadow:none;border:0;padding:0">
        <div class="field">
          <label for="mobile">मोबाईल नंबर *</label>
          <?= mobile_input('mobile', 'mobile', $_POST['mobile'] ?? '', [
              'required' => true,
              'placeholder' => '10 अंकी नंबर',
              'extra' => 'autocomplete="username"',
          ]) ?>
        </div>
        <button class="btn" type="submit" style="width:100%;margin-top:4px">आत जा</button>
      </form>
      <p class="muted" style="margin:16px 0 0;font-size:0.88rem;text-align:center">
        <a class="btn secondary" href="location.php" style="width:100%;text-align:center;box-sizing:border-box">Location / User जोडा</a>
      </p>
      <p class="muted" style="margin-top:14px;font-size:0.85rem;text-align:center">
        Super Admin: <code>+91 1234567890</code>
      </p>
    </div>
  </main>
  <script src="assets/google-translate.js?v=2"></script>
</body>
</html>
