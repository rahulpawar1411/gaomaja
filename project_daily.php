<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/project.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/filter_drawer.php';
require_once __DIR__ . '/includes/paging.php';

$me = auth_require();
$pdo = db();
ensure_project_schema($pdo);
uploads_ensure_dirs();

$flash = '';
$flashErr = '';
$today = date('Y-m-d');
$from = trim((string) ($_GET['from'] ?? date('Y-m-d', strtotime('-7 days'))));
$to = trim((string) ($_GET['to'] ?? $today));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $from = date('Y-m-d', strtotime('-7 days'));
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $to = $today;
}
[$page, $perPage] = page_request(20);
$doExport = trim((string) ($_GET['export'] ?? '')) === 'csv';

$peopleOpts = project_daily_person_options($pdo, $me);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी';
    } else {
        $data = [
            'person_id' => (int) ($_POST['person_id'] ?? 0),
            'report_date' => (string) ($_POST['report_date'] ?? $today),
            'biz_code' => (string) ($_POST['biz_code'] ?? ''),
            'animals' => (int) ($_POST['animals'] ?? 0),
            'births' => (int) ($_POST['births'] ?? 0),
            'deaths' => (int) ($_POST['deaths'] ?? 0),
            'sick' => (int) ($_POST['sick'] ?? 0),
            'death_reason' => (string) ($_POST['death_reason'] ?? ''),
            'feed_kg' => $_POST['feed_kg'] ?? '',
            'medicine_note' => (string) ($_POST['medicine_note'] ?? ''),
            'milk_liters' => $_POST['milk_liters'] ?? '',
            'eggs_count' => $_POST['eggs_count'] ?? '',
            'remark' => (string) ($_POST['remark'] ?? ''),
            'photo_path' => '',
        ];
        $res = project_save_daily_report($pdo, $me, $data);
        if ($res['ok']) {
            $rid = (int) $res['id'];
            if (!empty($_FILES['photo']) && is_array($_FILES['photo'])) {
                $up = save_daily_photo($_FILES['photo'], $rid);
                if ($up['ok'] && !empty($up['path'])) {
                    $pdo->prepare('UPDATE gmuf_daily_reports SET photo_path=? WHERE id=?')
                        ->execute([$up['path'], $rid]);
                } elseif (!$up['ok'] && !empty($up['error'])) {
                    $flashErr = 'नोंद OK; फोटो: ' . $up['error'];
                }
            }
            if ($flashErr === '') {
                $flash = 'D01 सेव्ह झाले';
            }
        } else {
            $flashErr = $res['error'] ?? 'त्रुटी';
        }
    }
}

if ($doExport) {
    $exportDaily = project_daily_list($pdo, $from, $to, null, 5000, 0);
    $out = [];
    foreach ($exportDaily['rows'] as $r) {
        $out[] = [
            $r['report_date'],
            $r['person_name'] ?? '',
            $r['role_code'] ?? '',
            $r['village_name'] ?? '',
            $r['animals'] ?? 0,
            $r['births'] ?? 0,
            $r['deaths'] ?? 0,
            $r['sick'] ?? 0,
            $r['feed_kg'] ?? '',
            $r['milk_liters'] ?? '',
            $r['eggs_count'] ?? '',
            $r['remark'] ?? '',
        ];
    }
    csv_download('gaomaja_d01_' . date('Ymd_His') . '.csv', [
        'दिनांक', 'नाव', 'पद', 'गाव', 'जनावरे', 'जन्म', 'मृत्यू', 'आजारी', 'चारा', 'दूध', 'अंडी', 'शेरा',
    ], $out);
}

$dailyList = project_daily_list($pdo, $from, $to, null, $perPage, 0);
$listTotal = (int) ($dailyList['total'] ?? 0);
$meta = page_meta($listTotal, $page, $perPage);
$page = $meta['page'];
$pages = $meta['pages'];
if ($meta['offset'] > 0) {
    $dailyList = project_daily_list($pdo, $from, $to, null, $perPage, $meta['offset']);
}
$rows = $dailyList['rows'];
$dailyQuery = ['from' => $from, 'to' => $to, 'per_page' => $perPage];
$bizList = biz_list($pdo);
$defaultPerson = (int) ($me['id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>दैनंदिन अहवाल D01 — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'D01 दैनंदिन'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="ux-actions" style="margin-bottom:10px">
      <a class="btn secondary" href="project.php">← प्रकल्प</a>
      <a class="btn secondary" href="project_bank.php">बँक बोर्ड</a>
      <a class="btn secondary" href="project_diary.php">डायरी</a>
    </div>
    <div class="page-hero">
      <h1>दैनंदिन अहवाल (D01)</h1>
      <p class="muted" style="margin:0">पशुधन · चारा · दूध / अंडी · मृत्यू — फोटो compress, GPS नाही</p>
    </div>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="ux-split">
      <section class="ux-panel">
        <div class="ux-panel-head"><h2>आजची नोंद</h2></div>
        <form method="post" enctype="multipart/form-data" class="cascade ux-form-grid">
          <?= csrf_field() ?>
          <div class="field">
            <label for="report_date">दिनांक</label>
            <input type="date" id="report_date" name="report_date" value="<?= e($today) ?>" required>
          </div>
          <div class="field">
            <label for="biz_code">व्यवसाय</label>
            <select id="biz_code" name="biz_code">
              <option value="">—</option>
              <?php foreach ($bizList as $b): ?>
                <option value="<?= e($b['code']) ?>"><?= e($b['name_mr']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field field-span-2">
            <label for="person_id">व्यक्ती (शेतकरी / सखी / UGL)</label>
            <select id="person_id" name="person_id" required>
              <option value="">— निवडा —</option>
              <?php foreach ($peopleOpts as $p): ?>
                <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $defaultPerson ? 'selected' : '' ?>>
                  <?= e($p['name']) ?> · <?= e($p['role_code']) ?> · <?= e($p['village_name'] ?? '') ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field"><label for="animals">पशुधन (आज)</label><input type="number" min="0" id="animals" name="animals" value="0"></div>
          <div class="field"><label for="births">जन्म</label><input type="number" min="0" id="births" name="births" value="0"></div>
          <div class="field"><label for="deaths">मृत्यू</label><input type="number" min="0" id="deaths" name="deaths" value="0"></div>
          <div class="field"><label for="sick">आजारी</label><input type="number" min="0" id="sick" name="sick" value="0"></div>
          <div class="field field-span-2"><label for="death_reason">मृत्यू / आजार कारण</label><input id="death_reason" name="death_reason" maxlength="255"></div>
          <div class="field"><label for="feed_kg">चारा (किलो)</label><input type="number" step="0.01" min="0" id="feed_kg" name="feed_kg"></div>
          <div class="field"><label for="medicine_note">औषध / लसीकरण</label><input id="medicine_note" name="medicine_note" maxlength="255"></div>
          <div class="field"><label for="milk_liters">दूध (लिटर)</label><input type="number" step="0.01" min="0" id="milk_liters" name="milk_liters"></div>
          <div class="field"><label for="eggs_count">अंडी (नग)</label><input type="number" min="0" id="eggs_count" name="eggs_count"></div>
          <div class="field field-span-2"><label for="remark">शेरा</label><textarea id="remark" name="remark" rows="2"></textarea></div>
          <div class="field field-span-2"><label for="photo">फोटो (ऐच्छिक)</label><input type="file" id="photo" name="photo" accept="image/*"></div>
          <div class="form-actions"><button class="btn" type="submit">D01 सेव्ह</button></div>
        </form>
      </section>

      <section class="ux-panel">
        <?php
          $defaultFrom = date('Y-m-d', strtotime('-7 days'));
          $dailyFilterActive = filter_active_count(
              ['from' => $from, 'to' => $to],
              ['from' => $defaultFrom, 'to' => $today]
          );
        ?>
        <div class="ux-panel-head">
          <h2>अलीकडील नोंदी</h2>
          <div style="display:flex;align-items:center;gap:8px">
            <span class="muted"><?= count($rows) ?></span>
            <?php filter_toolbar('fdDaily', $dailyFilterActive, 'project_daily.php'); ?>
          </div>
        </div>
        <?php filter_drawer_begin('fdDaily', 'D01 तारीख फिल्टर'); ?>
        <form method="get" class="filter-drawer-form">
          <div class="filter-drawer-fields">
            <div class="field">
              <label for="from">पासून</label>
              <input type="date" id="from" name="from" value="<?= e($from) ?>">
            </div>
            <div class="field">
              <label for="to">पर्यंत</label>
              <input type="date" id="to" name="to" value="<?= e($to) ?>">
            </div>
          </div>
          <div class="filter-drawer-actions">
            <button class="btn" type="submit">लागू करा</button>
            <a class="btn secondary" href="project_daily.php">Reset</a>
          </div>
        </form>
        <?php filter_drawer_end(); ?>
        <?php if (!$rows): ?>
          <div class="empty-state">
            <strong>नोंद नाही</strong>
            <span>डावीकडे फॉर्म भरा — आजची D01 सेव्ह करा.</span>
          </div>
        <?php else: ?>
          <?php
            render_list_bar(
                page_range_label($listTotal, $page, $perPage) . ' · पृष्ठ ' . $page . '/' . $pages,
                'project_daily.php?' . page_qs($dailyQuery, ['export' => 'csv'])
            );
          ?>
          <div class="xsheet-meta"><strong>Sheet · D01</strong><span><?= e($from) ?> → <?= e($to) ?> · Page <?= (int) $page ?></span></div>
          <div class="xsheet-wrap">
            <table class="table xsheet">
              <thead>
                <tr>
                  <th>A · दिनांक</th>
                  <th>B · नाव</th>
                  <th>C · गाव</th>
                  <th class="num">D · जनावरे</th>
                  <th class="num">E · मृत्यू</th>
                  <th class="num">F · दूध</th>
                  <th class="num">G · अंडी</th>
                  <th>H · फोटो</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($rows as $r): ?>
                  <?php $ph = upload_public_url($r['photo_path'] ?? null); ?>
                  <tr>
                    <td class="code"><?= e($r['report_date']) ?></td>
                    <td>
                      <div class="cell-stack">
                        <strong><?= e($r['person_name']) ?></strong>
                        <span class="sub"><?= e($r['role_code']) ?></span>
                      </div>
                    </td>
                    <td><?= e($r['village_name'] ?? '') ?></td>
                    <td class="num"><?= (int) ($r['animals'] ?? 0) ?></td>
                    <td class="num"><?= (int) ($r['deaths'] ?? 0) ?></td>
                    <td class="num"><?= e((string) ($r['milk_liters'] ?? '—')) ?></td>
                    <td class="num"><?= e((string) ($r['eggs_count'] ?? '—')) ?></td>
                    <td><?php if ($ph): ?><a href="<?= e($ph) ?>" target="_blank">पहा</a><?php else: ?>—<?php endif; ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php render_pager('project_daily.php', $dailyQuery, $page, $pages); ?>
        <?php endif; ?>
      </section>
    </div>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
