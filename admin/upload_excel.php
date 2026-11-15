<?php
require_once __DIR__ . '/../includes/admin_guard.php';
require_once __DIR__ . '/../includes/csv_import.php';

$cfg = levels();
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (!isset($_FILES['excel']) || $_FILES['excel']['error'] !== UPLOAD_ERR_OK) {
        $result = ['ok' => false, 'sheets' => [], 'errors' => ['Excel upload failed']];
    } else {
        $name = (string) ($_FILES['excel']['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            $result = ['ok' => false, 'sheets' => [], 'errors' => ['Only .xlsx supported (Excel → Save As → Excel Workbook *.xlsx). Old .xls not supported.']];
        } else {
            $result = import_hub_xlsx($_FILES['excel']['tmp_name']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Hub Excel Import — GaoMaja</title>
  <?php $assetBase = '../'; require __DIR__ . '/../includes/assets.php'; ?>
</head>
<body>
  <?php $base = '../'; require __DIR__ . '/../includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="admin-hero">
      <div>
        <p class="admin-eyebrow">Import</p>
        <h1>Hub Excel Import</h1>
        <p class="muted" style="margin:0">एक .xlsx मध्ये सर्व master sheets → एकदाच import. CSV नको असल्यास हा मार्ग वापरा.</p>
      </div>
    </header>
    <div class="nav">
      <a class="btn secondary" href="index.php">← Admin</a>
      <a class="btn secondary" href="templates.php">CSV Templates</a>
      <a class="btn secondary" href="upload.php">Single CSV</a>
    </div>

    <div class="alert ok">
      <p><strong>Sheet names</strong> (कोई भी करीब नाम चल सकता है):</p>
      <p>
        रिजन / region,
        लोकसभा / loksabha,
        जिला / district,
        विधानसभा / vidhansabha,
        तालुका / taluka,
        पंचायत समिती / panchayat_samiti,
        सर्कल / zp_circle,
        ग्रामपंचायत / gram_panchayat,
        गाँव / village
      </p>
      <p>पहली row = headers (template जैसे). File format: <code>.xlsx</code></p>
    </div>

    <form class="cascade" method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <div class="field">
        <label for="excel">Hub Excel (.xlsx)</label>
        <input type="file" name="excel" id="excel" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
      </div>
      <button class="btn" type="submit">Fetch all sheets &amp; Import</button>
    </form>

    <?php if ($result): ?>
      <div class="alert <?= !empty($result['ok']) ? 'ok' : 'err' ?>" style="margin-top:18px">
        <p><?= !empty($result['ok']) ? 'Import finished (see sheet-wise details).' : 'Import failed or no sheet imported.' ?></p>
        <?php if (!empty($result['errors'])): ?>
          <ul>
            <?php foreach (array_slice($result['errors'], 0, 10) as $err): ?>
              <li><?= e($err) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <?php if (!empty($result['sheets'])): ?>
        <table class="table" style="margin-top:14px">
          <thead>
            <tr>
              <th>Excel sheet</th>
              <th>Level</th>
              <th>Excel headers</th>
              <th>Matched / Expected</th>
              <th>Excel rows</th>
              <th>Inserted</th>
              <th>Updated</th>
              <th>Skipped</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($result['sheets'] as $s): ?>
              <tr>
                <td><?= e($s['sheet'] ?? '') ?></td>
                <td>
                  <?php if (!empty($s['level'])): ?>
                    <?= e($cfg['labels'][$s['level']] ?? $s['level']) ?>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
                <td><?= (int) ($s['excel_headers'] ?? 0) ?></td>
                <td>
                  <?= (int) ($s['matched_headers'] ?? 0) ?>
                  /
                  <?= (int) ($s['expected_headers'] ?? 0) ?>
                </td>
                <td><?= (int) ($s['excel_rows'] ?? 0) ?></td>
                <td><?= (int) ($s['inserted'] ?? 0) ?></td>
                <td><?= (int) ($s['updated'] ?? 0) ?></td>
                <td><?= (int) ($s['skipped'] ?? 0) ?></td>
                <td>
                  <span class="pill"><?= e($s['status'] ?? '') ?></span>
                  <?php if (!empty($s['errors'])): ?>
                    <div class="muted" style="font-size:0.85rem;margin-top:4px">
                      <?= e(implode(' | ', array_slice($s['errors'], 0, 2))) ?>
                    </div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p style="margin-top:14px"><a class="btn" href="index.php">Admin counts देखो</a></p>
      <?php endif; ?>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/../includes/app_end.php'; ?>
</body>
</html>
