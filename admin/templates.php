<?php
require_once __DIR__ . '/../includes/admin_guard.php';
$cfg = levels();
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>CSV Templates — GaoMaja</title>
  <?php $assetBase = '../'; require __DIR__ . '/../includes/assets.php'; ?>
</head>
<body>
  <?php $base = '../'; require __DIR__ . '/../includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="admin-hero">
      <div>
        <p class="admin-eyebrow">Templates</p>
        <h1>CSV Templates</h1>
        <p class="muted" style="margin:0">Download → Excel मध्ये भरा → Save As CSV UTF-8 → CSV Upload. Header row बदलू नका.</p>
      </div>
    </header>
    <div class="nav">
      <a class="btn secondary" href="index.php">← Admin</a>
      <a class="btn" href="upload.php">CSV Upload</a>
    </div>

    <div class="alert ok">
      <p><strong>Order:</strong> 1 रिजन → 2 लोकसभा → 3 जिला → 4 विधानसभा → 5 तालुका → 6 पंचायत_समिति → 7 सर्कल → 8 ग्रामपंचायत → 9 गाँव</p>
      <p>पहली row header मत बदलो। Code columns (LGD / रिजन कोड) खाली मत छोड़ो।</p>
    </div>

    <table class="table">
      <thead>
        <tr>
          <th>#</th>
          <th>Level</th>
          <th>Columns</th>
          <th>Download</th>
        </tr>
      </thead>
      <tbody>
        <?php $i = 1; foreach ($cfg['order'] as $level): ?>
          <?php $cols = count($cfg['csv_map'][$level]); ?>
          <tr>
            <td><?= $i++ ?></td>
            <td><?= e($cfg['labels'][$level]) ?> <span class="pill"><?= e($level) ?></span></td>
            <td><?= $cols ?></td>
            <td>
              <a class="btn" href="download_template.php?level=<?= e(urlencode($level)) ?>">Download CSV</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <p class="muted" style="margin-top:18px">
      Files also on disk: <code>samples/templates/*_template.csv</code>
    </p>
  </main>
  <?php require __DIR__ . '/../includes/app_end.php'; ?>
</body>
</html>
