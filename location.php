<?php
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
auth_start();
$me = auth_user();
$cfg = levels();
$dbOk = true;
$dbError = '';
$counts = [];
try {
    $pdo = db();
    ensure_people_schema($pdo);
    ensure_tasks_schema($pdo);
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
  <title>GaoMaja — Location → पद → User</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body data-api="api/children.php" class="page-location">
  <?php $pageTitle = 'Location'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="page-hero">
      <h1>Location → पद → User</h1>
      <p class="muted">क्रमाने निवडा · शेवटी गाव · नंतर पद / user</p>
    </div>

    <?php if (!$me): ?>
      <div class="alert err">
        <p>User जोडण्यासाठी <a href="login.php"><strong>Login</strong></a> आवश्यक. Location cascade पाहू शकता.</p>
      </div>
    <?php endif; ?>

    <?php if (!$dbOk): ?>
      <div class="alert err">
        <p>Database connect नाही<?= app_debug_enabled() ? ': ' . e($dbError) : '' ?>.</p>
      </div>
    <?php else: ?>
      <section class="ux-panel loc-panel">
        <div class="ux-panel-head">
          <h2>1) Location निवड</h2>
          <span class="muted">पूर्ण नाव दिसेल · 3 स्तंभ</span>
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

      <section class="ux-panel people-box is-disabled" id="people_box">
        <div class="ux-panel-head">
          <h2>2) पद / User</h2>
          <span class="muted">गाव निवडल्यावर सक्रिय</span>
        </div>
        <div class="loc-people-grid">
          <div class="field">
            <label class="loc-label" for="sel_role"><span class="loc-label-name">पद</span></label>
            <select id="sel_role" disabled>
              <option value="">-- पद निवडा --</option>
            </select>
          </div>
          <div class="field" id="biz_field">
            <label class="loc-label" for="p_biz"><span class="loc-label-name">व्यवसाय श्रेणी</span></label>
            <select id="p_biz" disabled>
              <option value="">-- निवडा --</option>
            </select>
          </div>
          <div class="field">
            <label class="loc-label" for="sel_person"><span class="loc-label-name">User</span></label>
            <select id="sel_person" disabled>
              <option value="">-- आधी गाव निवडा --</option>
            </select>
          </div>
        </div>

        <p class="muted" id="people_msg">गाव निवडल्यानंतर पद / व्यवसाय / user निवडा किंवा नवीन जोडा</p>
        <div id="existing_users" class="existing-users" hidden></div>

        <div class="ux-panel-head" style="margin-top:10px">
          <h2>नवीन user जोडा</h2>
        </div>
        <form id="form_add_person" class="loc-people-grid">
          <div class="field">
            <label class="loc-label" for="p_name"><span class="loc-label-name">नाव *</span></label>
            <input type="text" id="p_name" disabled required autocomplete="name" placeholder="पूर्ण नाव">
          </div>
            <div class="field">
              <label class="loc-label" for="p_mobile"><span class="loc-label-name">मोबाईल * (login)</span></label>
              <?= mobile_input('p_mobile', 'p_mobile', '', [
                  'required' => true,
                  'disabled' => true,
                  'placeholder' => '10 अंक',
              ]) ?>
            </div>
          <div class="field">
            <label class="loc-label" for="p_gender"><span class="loc-label-name">लिंग</span></label>
            <select id="p_gender" disabled>
              <option value="">--</option>
              <option value="F">स्त्री</option>
              <option value="M">पुरुष</option>
            </select>
          </div>
          <div class="form-actions">
            <button class="btn" type="submit" id="btn_add_person" disabled>Save user</button>
          </div>
        </form>
        <div class="result-box" id="final_selection"></div>
      </section>
    <?php endif; ?>
  </main>
  <?php if ($dbOk): ?>
    <script src="assets/csrf.js?v=1"></script>
    <script src="assets/people.js?v=12"></script>
    <script src="assets/cascade.js?v=8"></script>
  <?php endif; ?>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
