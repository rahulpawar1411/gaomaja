<?php
/**
 * One-click install for WAMP / shared hosting.
 * Open: http://localhost/gaomaja/install.php
 *
 * Safety: blocked unless config allow_install=true AND config/install.lock is absent.
 * After success, lock file is written — delete install.php on live.
 */

require_once __DIR__ . '/includes/boot.php';

$cfg = app_config();
$lockFile = __DIR__ . '/config/install.lock';
$messages = [];
$ok = false;
$blocked = false;

if (empty($cfg['allow_install'])) {
    $blocked = true;
    $messages[] = 'Install disabled. Set allow_install => true in config/db.php only when you need to install.';
} elseif (is_file($lockFile)) {
    $blocked = true;
    $messages[] = 'Install locked (config/install.lock). Remove that file only if you intentionally reinstall.';
}

if (!$blocked && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $dsn = sprintf('mysql:host=%s;port=%s;charset=%s', $cfg['host'], $cfg['port'], $cfg['charset']);
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $sqlFile = __DIR__ . '/sql/schema.sql';
        if (!is_readable($sqlFile)) {
            throw new RuntimeException('sql/schema.sql not found');
        }

        $sql = file_get_contents($sqlFile);
        $pdo->exec('SET NAMES utf8mb4');
        foreach (split_sql($sql) as $stmt) {
            $pdo->exec($stmt);
        }

        $lockBody = 'installed=' . date('c') . "\n" . 'Do not delete on live unless reinstalling.' . "\n";
        if (@file_put_contents($lockFile, $lockBody) === false) {
            $messages[] = 'Warning: could not write config/install.lock — set allow_install => false manually.';
        }

        $ok = true;
        $messages[] = 'Database created and tables + demo data loaded.';
        $messages[] = 'Open index.php to test cascade. Open admin/ for CSV upload.';
        $messages[] = 'Set allow_install => false and delete install.php on live.';
    } catch (Throwable $ex) {
        $messages[] = 'Error: ' . (app_debug_enabled() ? $ex->getMessage() : 'Install failed — check DB credentials.');
        $messages[] = 'Check config/db.php (host, user, password).';
    }
}

function split_sql(string $sql): array
{
    $sql = preg_replace('/^--.*$/m', '', $sql);
    $parts = preg_split('/;\s*\n/', $sql);
    $out = [];
    foreach ($parts as $p) {
        $p = trim($p);
        if ($p !== '') {
            $out[] = $p;
        }
    }
    return $out;
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GaoMaja Install</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <main class="wrap">
    <h1>GaoMaja Install</h1>
    <p class="muted">Creates MySQL database <code><?= htmlspecialchars((string) ($cfg['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code> and all master tables.</p>
    <?php if ($messages): ?>
      <div class="alert <?= $ok ? 'ok' : 'err' ?>">
        <?php foreach ($messages as $m): ?>
          <p><?= htmlspecialchars($m, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endforeach; ?>
      </div>
      <?php if ($ok): ?>
        <p><a class="btn" href="index.php">Open form</a> <a class="btn secondary" href="admin/">Admin / CSV</a></p>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (!$ok && !$blocked): ?>
      <form method="post">
        <button class="btn" type="submit">Install now</button>
      </form>
      <p class="muted">Edit <code>config/db.php</code> first if MySQL password is not empty.</p>
    <?php endif; ?>
  </main>
</body>
</html>
