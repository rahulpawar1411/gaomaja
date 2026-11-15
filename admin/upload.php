<?php
require_once __DIR__ . '/../includes/admin_guard.php';
require_once __DIR__ . '/../includes/csv_import.php';

$cfg = levels();
$level = $_GET['level'] ?? $_POST['level'] ?? 'region';
if (!isset($cfg['csv_map'][$level])) {
    $level = 'region';
}

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
        $result = ['ok' => false, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['File upload failed']];
    } else {
        $result = import_csv_for_level($level, $_FILES['csv']['tmp_name']);
    }
}

$expectedHeaders = array_keys($cfg['csv_map'][$level]);
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CSV Upload — <?= htmlspecialchars($cfg['labels'][$level]) ?></title>
  <?php $assetBase = '../'; require __DIR__ . '/../includes/assets.php'; ?>
</head>
<body>
  <?php $base = '../'; require __DIR__ . '/../includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="admin-hero">
      <div>
        <p class="admin-eyebrow">Import · Level-wise</p>
        <h1>CSV Upload — <?= e($cfg['labels'][$level]) ?></h1>
        <p class="muted" style="margin:0">एक level निवडा → template सारखा CSV upload करा. क्रम: रिजन ते गाव.</p>
      </div>
    </header>
    <div class="nav">
      <a class="btn secondary" href="index.php">← Admin</a>
      <a class="btn secondary" href="templates.php">Templates</a>
    </div>

    <form method="get" class="cascade" style="margin-bottom:16px">
      <div class="field">
        <label for="level">Level निवडा</label>
        <select name="level" id="level" onchange="this.form.submit()">
          <?php foreach ($cfg['order'] as $lv): ?>
            <option value="<?= e($lv) ?>" <?= $lv === $level ? 'selected' : '' ?>>
              <?= e($cfg['labels'][$lv]) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </form>

    <?php if ($result): ?>
      <div class="alert <?= !empty($result['ok']) ? 'ok' : 'err' ?>">
        <p>
          Inserted: <?= (int) $result['inserted'] ?>,
          Updated: <?= (int) $result['updated'] ?>,
          Skipped: <?= (int) $result['skipped'] ?>
        </p>
        <?php if (!empty($result['errors'])): ?>
          <ul>
            <?php foreach (array_slice($result['errors'], 0, 20) as $err): ?>
              <li><?= e($err) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <form class="cascade" method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="level" value="<?= e($level) ?>">
      <div class="field">
        <label for="csv">CSV file (UTF-8)</label>
        <input type="file" name="csv" id="csv" accept=".csv,text/csv" required>
      </div>
      <button class="btn" type="submit">Upload &amp; Import</button>
    </form>

    <h2 style="margin-top:28px;font-size:1.1rem">Expected headers</h2>
    <p class="muted">Excel → Save As → CSV UTF-8. First row must match these names ( जितके columns हों उतने OK ) :</p>
    <div class="result-box">
      <?= e(implode(' , ', $expectedHeaders)) ?>
    </div>
    <p class="muted">Unique key column: <code><?= e($cfg['unique'][$level]) ?></code> (mapped from your master code column). Same code again = update.</p>
  </main>
  <?php require __DIR__ . '/../includes/app_end.php'; ?>
</body>
</html>
