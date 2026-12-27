<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/location_save.php';

auth_require_access('location.read');
$isAdmin = auth_is_admin();
$canAddLocation = auth_can('location.create');
$canImport = auth_can('import_export.read');

$cfg = levels();
$dbOk = true;
$dbError = '';
$flash = '';
$flashErr = '';
$addLevel = trim((string) ($_GET['level'] ?? $_POST['level'] ?? 'village'));
if (!in_array($addLevel, $cfg['order'], true)) {
    $addLevel = 'village';
}

try {
    $pdo = db();
} catch (Throwable $ex) {
    $dbOk = false;
    $dbError = $ex->getMessage();
    $pdo = null;
}

if ($dbOk && $canAddLocation && $_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'add_location') {
    csrf_require();
    $res = location_manual_add($pdo, [
        'level' => (string) ($_POST['level'] ?? ''),
        'name_mr' => (string) ($_POST['name_mr'] ?? ''),
        'name_en' => (string) ($_POST['name_en'] ?? ''),
        'eci_no' => (string) ($_POST['eci_no'] ?? ''),
        'headquarters' => (string) ($_POST['headquarters'] ?? ''),
        'region' => (string) ($_POST['region'] ?? ''),
        'loksabha' => (string) ($_POST['loksabha'] ?? ''),
        'district' => (string) ($_POST['district'] ?? ''),
        'vidhansabha' => (string) ($_POST['vidhansabha'] ?? ''),
        'taluka' => (string) ($_POST['taluka'] ?? ''),
        'panchayat_samiti' => (string) ($_POST['panchayat_samiti'] ?? ''),
        'zp_circle' => (string) ($_POST['zp_circle'] ?? ''),
        'gram_panchayat' => (string) ($_POST['gram_panchayat'] ?? ''),
    ]);
    if (!empty($res['ok'])) {
        header('Location: location.php?added=1&level=' . urlencode((string) $res['level']) . '&code=' . urlencode((string) $res['code']) . '#add-location');
        exit;
    }
    $flashErr = $res['error'] ?? 'Add failed';
    $addLevel = trim((string) ($_POST['level'] ?? $addLevel));
}

if (isset($_GET['added'])) {
    $addedCode = trim((string) ($_GET['code'] ?? ''));
    $flash = 'Location added to the master.';
    if ($addedCode !== '') {
        $flash .= ' Code: ' . $addedCode;
    }
}

$formNameMr = (string) ($_POST['name_mr'] ?? '');
$formNameEn = (string) ($_POST['name_en'] ?? '');
$formEci = (string) ($_POST['eci_no'] ?? '');
$formHq = (string) ($_POST['headquarters'] ?? '');
$step = 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GaoMaja — Location Master</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body data-api="api/children.php" data-counts-api="api/location_counts.php" class="page-location">
  <?php $pageTitle = 'Location Master'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <header class="gm-page-head">
      <div class="gm-page-head-main">
        <p class="gm-page-kicker">Location data</p>
        <h2 class="gm-page-title">Location Master</h2>
        <p class="gm-page-desc">Select locations from top to bottom: Region → Lok Sabha → District → Village.<?= $canAddLocation ? ' Use Add data below to add a missing village, taluka, or other level.' : '' ?></p>
      </div>
      <?php if ($canAddLocation || $canImport): ?>
      <div class="gm-page-head-actions">
        <?php if ($canAddLocation): ?>
          <a class="btn" href="#add-location">Add data</a>
        <?php endif; ?>
        <?php if ($canImport): ?>
          <a class="btn secondary" href="templates.php">Import / Export</a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </header>

    <div class="gm-howto gm-howto-2">
      <div class="gm-howto-step"><b>1</b><strong>Select a location</strong><span>Start with Region. Each dropdown below opens in sequence through Village.</span></div>
      <?php if ($canAddLocation): ?>
      <div class="gm-howto-step"><b>2</b><strong>Add missing data</strong><span>If a village, taluka, or district is missing, add it manually in the form below.</span></div>
      <?php else: ?>
      <div class="gm-howto-step"><b>2</b><strong>Review the selection</strong><span>The selected location path appears below the dropdowns.</span></div>
      <?php endif; ?>
    </div>

    <?php if ($flash): ?><div class="alert ok"><p><?= e($flash) ?></p></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><p><?= e($flashErr) ?></p></div><?php endif; ?>

    <?php if (!$dbOk): ?>
      <div class="alert err">
        <p>Database connection failed<?= app_debug_enabled() ? ': ' . e($dbError) : '' ?>.</p>
      </div>
    <?php else: ?>
      <section class="ux-panel loc-panel">
        <div class="ux-panel-head">
          <h2>Location selection</h2>
          <div class="loc-head-actions">
            <span class="muted" id="loc_progress">0 / 9</span>
            <button type="button" class="btn secondary" id="loc_reset">Reset</button>
          </div>
        </div>
        <form class="cascade loc-form" id="cascade_form" onsubmit="return false;">
          <div class="loc-grid">
            <?php foreach ($cfg['order'] as $level): ?>
              <?php $step++; ?>
              <div class="field loc-field<?= $level === 'region' ? ' is-current' : ' is-wait' ?>" data-level="<?= e($level) ?>">
                <label class="loc-label" for="sel_<?= e($level) ?>">
                  <span class="loc-step"><?= $step ?></span>
                  <span class="loc-label-name"><?= e($cfg['labels'][$level]) ?></span>
                  <span class="loc-label-count" data-count-level="<?= e($level) ?>" title="Master rows">…</span>
                </label>
                <select id="sel_<?= e($level) ?>" name="<?= e($level) ?>" <?= $level === 'region' ? '' : 'disabled' ?>>
                  <option value="">-- Select <?= e($cfg['labels'][$level]) ?> --</option>
                </select>
              </div>
            <?php endforeach; ?>
          </div>
        </form>
        <div class="result-box" id="selection_result"></div>
      </section>

      <?php if ($canAddLocation): ?>
      <section class="ux-panel" id="add-location">
        <div class="ux-panel-head">
          <h2>Add location</h2>
          <span class="muted">Village, taluka, district...</span>
        </div>
        <div class="ux-panel-body">
          <p class="muted loc-add-help">1) Select the parent location above. 2) Choose what to add. 3) Enter the name. The code is generated automatically. 4) Select Add location.</p>
          <form method="post" class="cascade loc-form loc-add-form" id="loc_add_form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_location">
            <?php foreach ($cfg['order'] as $level): ?>
              <input type="hidden" name="<?= e($level) ?>" id="add_parent_<?= e($level) ?>" value="">
            <?php endforeach; ?>

            <div class="loc-grid">
              <div class="field">
                <label for="add_level">What to add *</label>
                <select id="add_level" name="level" required>
                  <?php foreach ($cfg['order'] as $level): ?>
                    <option value="<?= e($level) ?>"<?= $addLevel === $level ? ' selected' : '' ?>><?= e($cfg['labels'][$level]) ?></option>
                  <?php endforeach; ?>
                </select>
                <p class="loc-level-help">Select <strong>गाव</strong> to add a village, or <strong>तालुका</strong> to add a taluka.</p>
              </div>
              <div class="field">
                <label for="add_name_mr">Name (Marathi) *</label>
                <input type="text" id="add_name_mr" name="name_mr" required maxlength="191" value="<?= e($formNameMr) ?>">
              </div>
              <div class="field">
                <label for="add_name_en">Name (English)</label>
                <input type="text" id="add_name_en" name="name_en" maxlength="191" value="<?= e($formNameEn) ?>">
              </div>
              <div class="field" id="add_eci_wrap" hidden>
                <label for="add_eci">ECI number</label>
                <input type="text" id="add_eci" name="eci_no" maxlength="32" value="<?= e($formEci) ?>">
              </div>
              <div class="field" id="add_hq_wrap" hidden>
                <label for="add_hq">Headquarters</label>
                <input type="text" id="add_hq" name="headquarters" maxlength="191" value="<?= e($formHq) ?>">
              </div>
            </div>

            <div class="loc-add-parents">
              <div class="loc-add-parents-head">
                <strong>This record will be added under</strong>
                <button type="button" class="btn secondary" id="add_use_selection">Use current selection</button>
              </div>
              <div id="add_parent_summary"></div>
            </div>

            <div class="gm-task-form-actions">
              <button class="btn" type="submit">Add location</button>
            </div>
          </form>
        </div>
      </section>
      <?php endif; ?>
    <?php endif; ?>
  </main>
  <?php if ($dbOk): ?>
    <script src="assets/cascade.js?v=12"></script>
    <?php if ($canAddLocation): ?>
      <script src="assets/location-add.js?v=4"></script>
    <?php endif; ?>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
