<?php
/**
 * Import / Export — location master data.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csv_import.php';

auth_require_perm('import_export');

$cfg = levels();
$result = null;
$counts = [];

try {
    $pdo = db();
    foreach ($cfg['tables'] as $level => $table) {
        $counts[$level] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
    }
} catch (Throwable $e) {
    $counts = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (!isset($_FILES['excel']) || $_FILES['excel']['error'] !== UPLOAD_ERR_OK) {
        $result = ['ok' => false, 'sheets' => [], 'errors' => ['Excel upload failed']];
    } else {
        $name = (string) ($_FILES['excel']['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            $result = [
                'ok' => false,
                'sheets' => [],
                'errors' => ['Only .xlsx supported (Excel → Save As → Excel Workbook *.xlsx).'],
            ];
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
  <title>Import / Export — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Import / Export'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <div class="page-hero">
      <h1>Import / Export</h1>
      <p class="muted">Excel import (.xlsx) · Master data export (CSV)</p>
    </div>

    <div class="nav" style="margin-bottom:14px">
      <a class="btn secondary" href="location.php">← Location</a>
      <a class="btn" href="#import">Import</a>
      <a class="btn secondary" href="#export">Export</a>
    </div>

    <section class="ux-panel" id="import">
      <div class="ux-panel-head">
        <h2>1) Import</h2>
        <span class="muted">एक .xlsx → सर्व sheets</span>
      </div>
      <div style="padding:16px">
        <div class="alert ok" style="margin:0 0 14px">
          <p><strong>Sheet names:</strong> region, loksabha, district, vidhansabha, taluka, panchayat_samiti, zp_circle, gram_panchayat, village</p>
          <p>पहिली row = headers. Format: <code>.xlsx</code></p>
        </div>

        <form class="cascade" method="post" enctype="multipart/form-data" style="padding:0;border:0;box-shadow:none;background:transparent">
          <?= csrf_field() ?>
          <div class="field">
            <label for="excel">Hub Excel (.xlsx)</label>
            <input type="file" name="excel" id="excel" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
          </div>
          <button class="btn" type="submit">Import</button>
        </form>

        <?php if ($result): ?>
          <div class="alert <?= !empty($result['ok']) ? 'ok' : 'err' ?>" style="margin-top:18px">
            <p><?= !empty($result['ok']) ? 'Import finished.' : 'Import failed or no sheet imported.' ?></p>
            <?php if (!empty($result['errors'])): ?>
              <ul>
                <?php foreach (array_slice($result['errors'], 0, 10) as $err): ?>
                  <li><?= e($err) ?></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>

          <?php if (!empty($result['sheets'])): ?>
            <div class="table-scroll" style="margin-top:14px">
              <table class="table">
                <thead>
                  <tr>
                    <th>Sheet</th>
                    <th>Level</th>
                    <th>Matched / Expected</th>
                    <th>Rows</th>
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
                      <td>
                        <?= (int) ($s['matched_headers'] ?? 0) ?>
                        /
                        <?= (int) ($s['expected_headers'] ?? 0) ?>
                      </td>
                      <td><?= (int) ($s['excel_rows'] ?? 0) ?></td>
                      <td><?= (int) ($s['inserted'] ?? 0) ?></td>
                      <td><?= (int) ($s['updated'] ?? 0) ?></td>
                      <td><?= (int) ($s['skipped'] ?? 0) ?></td>
                      <td><span class="pill"><?= e($s['status'] ?? '') ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <p style="margin-top:14px"><a class="btn" href="location.php">Location dropdowns पहा</a></p>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>

    <section class="ux-panel" id="export">
      <div class="ux-panel-head">
        <h2>2) Export</h2>
        <span class="muted">Current master → CSV download</span>
      </div>
      <div style="padding:16px">
        <div class="alert ok" style="margin:0 0 14px">
          <p>Har level ka <strong>existing data</strong> CSV mein export. Blank template chahiye ho to bhi yahi headers use hote hain.</p>
        </div>
        <div class="table-scroll">
          <table class="table" style="margin:0;border:0;box-shadow:none">
            <thead>
              <tr>
                <th>#</th>
                <th>Level</th>
                <th>Records</th>
                <th>Export</th>
                <th>Blank template</th>
              </tr>
            </thead>
            <tbody>
              <?php $i = 1; foreach ($cfg['order'] as $level): ?>
                <tr>
                  <td><?= $i++ ?></td>
                  <td>
                    <?= e($cfg['labels'][$level]) ?>
                    <span class="pill"><?= e($level) ?></span>
                  </td>
                  <td><strong><?= number_format((int) ($counts[$level] ?? 0)) ?></strong></td>
                  <td>
                    <a class="btn" href="download_export.php?level=<?= e(urlencode($level)) ?>">Export CSV</a>
                  </td>
                  <td>
                    <a class="btn secondary" href="download_template.php?level=<?= e(urlencode($level)) ?>">Blank CSV</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
