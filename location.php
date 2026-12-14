<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';

auth_require_perm('location');

$cfg = levels();
$dbOk = true;
$dbError = '';
$counts = [];
try {
    $pdo = db();
    foreach ($cfg['tables'] as $level => $table) {
        $counts[$level] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    }
} catch (Throwable $ex) {
    $dbOk = false;
    $dbError = $ex->getMessage();
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GaoMaja — Location Master</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body data-api="api/children.php" class="page-location">
  <?php $pageTitle = 'Location Master'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="page-hero">
      <h1>Location Master</h1>
      <p class="muted">क्रमाने निवडा · Region → … → गाव</p>
    </div>
    <div class="nav" style="margin-bottom:14px">
      <a class="btn" href="templates.php">Import / Export</a>
    </div>

    <?php if (!$dbOk): ?>
      <div class="alert err">
        <p>Database connect नाही<?= app_debug_enabled() ? ': ' . e($dbError) : '' ?>.</p>
      </div>
    <?php else: ?>
      <section class="ux-panel loc-panel">
        <div class="ux-panel-head">
          <h2>Location निवड</h2>
          <span class="muted">पूर्ण नाव दिसेल · master dropdowns</span>
        </div>
        <form class="cascade loc-form" id="cascade_form" onsubmit="return false;">
          <div class="loc-grid">
            <?php foreach ($cfg['order'] as $level): ?>
              <div class="field loc-field">
                <label class="loc-label" for="sel_<?= e($level) ?>">
                  <span class="loc-label-name"><?= e($cfg['labels'][$level]) ?></span>
                  <span class="loc-label-count" title="Master rows"><?= (int) ($counts[$level] ?? 0) ?></span>
                </label>
                <select id="sel_<?= e($level) ?>" name="<?= e($level) ?>" <?= $level === 'region' ? '' : 'disabled' ?>>
                  <option value="">-- <?= e($cfg['labels'][$level]) ?> निवडा --</option>
                </select>
              </div>
            <?php endforeach; ?>
          </div>
        </form>
        <div class="result-box" id="selection_result"></div>
      </section>
    <?php endif; ?>
  </main>
  <?php if ($dbOk): ?>
    <script src="assets/cascade.js?v=8"></script>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
