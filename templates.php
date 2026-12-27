<?php
/**
 * Import / Export — location master data.
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csv_import.php';

auth_require_access('import_export.read');
$canImport = auth_can('import_export.create');

$cfg = levels();
$result = null;

try {
    $pdo = db();
} catch (Throwable $e) {
    $pdo = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (!$canImport) {
        $result = ['ok' => false, 'sheets' => [], 'errors' => ['You do not have permission to import location data.']];
    } else {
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
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Import / Export — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body class="page-templates" data-counts-api="api/location_counts.php">
  <?php $pageTitle = 'Import / Export'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Location data</p>
        <h2 class="gm-page-title">Import / Export</h2>
        <p class="gm-page-desc">Import bulk location data from Excel. Use Export to download the current Location Master as CSV.</p>
      </div>
      <div class="gm-page-head-actions">
        <a class="btn secondary" href="location.php">Location</a>
        <?php if ($canImport): ?>
        <a class="btn secondary" href="#import">Import</a>
        <?php endif; ?>
        <a class="btn" href="#export">Export</a>
      </div>
    </header>

    <?php if ($canImport): ?>
    <section class="ux-panel" id="import">
      <div class="ux-panel-head">
        <h2>Import</h2>
        <span class="muted">One .xlsx file, all sheets</span>
      </div>
      <div class="ux-panel-body">
        <div class="sheet-help">
          <p>Each Excel sheet name must match one of these location types. The first row must contain headers. File format: <code>.xlsx</code></p>
          <div class="sheet-chips">
            <?php foreach ($cfg['order'] as $level): ?>
              <span class="pill"><?= e($cfg['labels'][$level]) ?></span>
            <?php endforeach; ?>
          </div>
        </div>

        <form class="cascade import-form" method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <label class="file-drop" for="excel">
            <span class="file-drop-title">Select Excel file</span>
            <span class="muted" id="excel_name">Choose an .xlsx file</span>
            <input type="file" name="excel" id="excel" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
          </label>
          <div class="import-actions">
            <button class="btn" type="submit">Import</button>
          </div>
        </form>

        <?php if ($result): ?>
          <div class="alert <?= !empty($result['ok']) ? 'ok' : 'err' ?>">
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
            <div class="table-scroll">
              <table class="table">
                <thead>
                  <tr>
                    <th>Sheet</th>
                    <th>Location</th>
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
            <p class="after-import"><a class="btn" href="location.php">View location dropdowns</a></p>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="ux-panel" id="export">
      <div class="ux-panel-head">
        <h2>Export</h2>
        <span class="muted">Current master → CSV</span>
      </div>
      <div class="ux-panel-body">
        <p class="muted export-help">Download the current data for each location type as CSV. Use Blank CSV when preparing new records.</p>
        <div class="table-scroll">
          <table class="table export-table">
            <thead>
              <tr>
                <th>#</th>
                <th>Location</th>
                <th>Records</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php $i = 1; foreach ($cfg['order'] as $level): ?>
                <tr>
                  <td class="muted"><?= $i++ ?></td>
                  <td>
                    <strong><?= e($cfg['labels'][$level]) ?></strong>
                    <span class="pill"><?= e($level) ?></span>
                  </td>
                  <td><strong data-count-level="<?= e($level) ?>">…</strong></td>
                  <td class="export-actions">
                    <a class="btn" href="download_export.php?level=<?= e(urlencode($level)) ?>">Export CSV</a>
                    <?php if ($canImport): ?>
                    <a class="btn secondary" href="download_template.php?level=<?= e(urlencode($level)) ?>">Blank CSV</a>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </main>
  <script>
    (function () {
      var input = document.getElementById('excel');
      var name = document.getElementById('excel_name');
      if (!input || !name) return;
      input.addEventListener('change', function () {
        name.textContent = (input.files && input.files[0]) ? input.files[0].name : 'Choose an .xlsx file';
      });
    })();
  </script>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
