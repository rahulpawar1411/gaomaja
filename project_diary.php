<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/project.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/filter_drawer.php';
require_once __DIR__ . '/includes/paging.php';

$me = auth_require();
$pdo = db();
ensure_project_schema($pdo);
uploads_ensure_dirs();

$flash = '';
$flashErr = '';
$filter = trim((string) ($_GET['filter'] ?? 'mine'));
if ($filter !== 'all') {
    $filter = 'mine';
}
$types = project_diary_types();
[$page, $perPage] = page_request(20);
$doExport = trim((string) ($_GET['export'] ?? '')) === 'csv';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी';
    } else {
        $action = (string) ($_POST['action'] ?? 'add');
        if ($action === 'status') {
            $res = project_diary_set_status(
                $pdo,
                $me,
                (int) ($_POST['id'] ?? 0),
                (string) ($_POST['status'] ?? 'done')
            );
            if ($res['ok']) {
                $flash = 'स्थिती अपडेट';
            } else {
                $flashErr = $res['error'] ?? 'त्रुटी';
            }
        } else {
            $res = project_save_diary($pdo, $me, [
                'visit_date' => $_POST['visit_date'] ?? date('Y-m-d'),
                'visit_type' => $_POST['visit_type'] ?? 'other',
                'title' => $_POST['title'] ?? '',
                'village_lgd' => $_POST['village_lgd'] ?? '',
                'village_name' => $_POST['village_name'] ?? '',
                'note' => $_POST['note'] ?? '',
                'follow_up_date' => $_POST['follow_up_date'] ?? '',
                'person_id' => $_POST['person_id'] ?? 0,
                'photo_path' => '',
            ]);
            if ($res['ok']) {
                $vid = (int) $res['id'];
                if (!empty($_FILES['photo']) && is_array($_FILES['photo'])) {
                    $up = save_diary_photo($_FILES['photo'], $vid);
                    if ($up['ok'] && !empty($up['path'])) {
                        $pdo->prepare('UPDATE gmuf_diary_visits SET photo_path=? WHERE id=?')
                            ->execute([$up['path'], $vid]);
                    } elseif (!$up['ok'] && !empty($up['error'])) {
                        $flashErr = 'नोंद OK; फोटो: ' . $up['error'];
                    }
                }
                if ($flashErr === '') {
                    $flash = 'भेट नोंद सेव्ह';
                }
            } else {
                $flashErr = $res['error'] ?? 'त्रुटी';
            }
        }
    }
}

$canAll = project_can_manage($me);
if ($doExport) {
    $exportDiary = project_diary_list($pdo, $me, $filter, 5000, 0);
    $out = [];
    foreach ($exportDiary['rows'] as $r) {
        $out[] = [
            $r['visit_date'],
            $types[$r['visit_type']] ?? $r['visit_type'],
            $r['title'] ?? '',
            $r['note'] ?? '',
            $r['village_name'] ?? '',
            ($r['status'] ?? '') === 'done' ? 'पूर्ण' : 'खुले',
            $r['creator_name'] ?? '',
        ];
    }
    csv_download('gaomaja_diary_' . date('Ymd_His') . '.csv', [
        'दिनांक', 'प्रकार', 'शीर्षक', 'नोट', 'गाव', 'स्थिती', 'नोंद करणारे',
    ], $out);
}

$diaryList = project_diary_list($pdo, $me, $filter, $perPage, 0);
$listTotal = (int) ($diaryList['total'] ?? 0);
$meta = page_meta($listTotal, $page, $perPage);
$page = $meta['page'];
$pages = $meta['pages'];
if ($meta['offset'] > 0) {
    $diaryList = project_diary_list($pdo, $me, $filter, $perPage, $meta['offset']);
}
$rows = $diaryList['rows'];
$diaryQuery = ['filter' => $filter, 'per_page' => $perPage];
$villageHint = (string) ($me['village_lgd'] ?? '');
$villageNameHint = (string) ($me['village_name'] ?? '');
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>डायरी भेटी — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'डायरी'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <?php
      $diaryFilterActive = filter_active_count(['filter' => $filter], ['filter' => 'mine']);
    ?>
    <div class="ux-actions" style="margin-bottom:10px">
      <a class="btn secondary" href="project.php">← प्रकल्प</a>
      <a class="btn secondary" href="project_daily.php">D01</a>
    </div>
    <div class="page-hero">
      <h1>डायरी / भेट नोंदी</h1>
      <p class="muted" style="margin:0">बँक · शेड · शेती · कॉल · मीटिंग — GPS नाही · फोटो compress</p>
    </div>
    <?php if ($canAll): ?>
      <div class="toolbar-row">
        <?php filter_toolbar('fdDiary', $diaryFilterActive, 'project_diary.php'); ?>
      </div>
      <?php filter_drawer_begin('fdDiary', 'डायरी फिल्टर'); ?>
      <form method="get" class="filter-drawer-form">
        <div class="filter-drawer-fields">
          <div class="field">
            <label for="filter">नोंदी</label>
            <select id="filter" name="filter">
              <option value="mine" <?= $filter === 'mine' ? 'selected' : '' ?>>माझ्या नोंदी</option>
              <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>सर्व नोंदी</option>
            </select>
          </div>
        </div>
        <div class="filter-drawer-actions">
          <button class="btn" type="submit">लागू करा</button>
          <a class="btn secondary" href="project_diary.php">Reset</a>
        </div>
      </form>
      <?php filter_drawer_end(); ?>
    <?php endif; ?>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="ux-split">
    <section class="ux-panel">
      <div class="ux-panel-head"><h2>नवीन नोंद</h2></div>
      <form method="post" enctype="multipart/form-data" class="cascade ux-form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="field">
          <label for="visit_date">दिनांक</label>
          <input type="date" id="visit_date" name="visit_date" value="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <div class="field">
          <label for="visit_type">प्रकार</label>
          <select id="visit_type" name="visit_type">
            <?php foreach ($types as $code => $label): ?>
              <option value="<?= e($code) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field field-span-2">
          <label for="title">शीर्षक</label>
          <input id="title" name="title" maxlength="191" placeholder="उदा. शाखा भेट — SBI काटोल">
        </div>
        <div class="field">
          <label for="village_lgd">गाव LGD</label>
          <input id="village_lgd" name="village_lgd" value="<?= e($villageHint) ?>" maxlength="32">
        </div>
        <div class="field">
          <label for="village_name">गाव नाव</label>
          <input id="village_name" name="village_name" value="<?= e($villageNameHint) ?>" maxlength="191">
        </div>
        <div class="field">
          <label for="follow_up_date">फॉलो-अप</label>
          <input type="date" id="follow_up_date" name="follow_up_date">
        </div>
        <div class="field">
          <label for="photo">फोटो</label>
          <input type="file" id="photo" name="photo" accept="image/*">
        </div>
        <div class="field field-span-2">
          <label for="note">काय झाले / नोट</label>
          <textarea id="note" name="note" rows="3" required></textarea>
        </div>
        <div class="form-actions"><button class="btn" type="submit">सेव्ह</button></div>
      </form>
    </section>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>नोंदी</h2>
        <span class="muted"><?= (int) $listTotal ?></span>
      </div>
    <?php if (!$rows): ?>
      <div class="empty-state">
        <strong>अजून डायरी नोंद नाही</strong>
        <span>डावीकडे भेट / कॉल नोंद करा.</span>
      </div>
    <?php else: ?>
      <?php
        render_list_bar(
            page_range_label($listTotal, $page, $perPage) . ' · पृष्ठ ' . $page . '/' . $pages,
            'project_diary.php?' . page_qs($diaryQuery, ['export' => 'csv'])
        );
      ?>
      <div class="xsheet-meta"><strong>Sheet · डायरी</strong><span>Page <?= (int) $page ?></span></div>
      <div class="xsheet-wrap">
        <table class="table xsheet">
          <thead>
            <tr>
              <th>A · दिनांक</th>
              <th>B · प्रकार</th>
              <th>C · शीर्षक / नोट</th>
              <th>D · गाव</th>
              <th>E · स्थिती</th>
              <th>F · क्रिया</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php $ph = upload_public_url($r['photo_path'] ?? null); ?>
              <tr>
                <td class="code"><?= e($r['visit_date']) ?></td>
                <td><?= e($types[$r['visit_type']] ?? $r['visit_type']) ?></td>
                <td>
                  <strong><?= e($r['title']) ?></strong>
                  <?php if (!empty($r['note'])): ?>
                    <?php
                      $noteShort = (string) $r['note'];
                      if (function_exists('mb_substr')) {
                          $noteShort = mb_strlen($noteShort, 'UTF-8') > 120
                              ? mb_substr($noteShort, 0, 120, 'UTF-8') . '…'
                              : $noteShort;
                      } elseif (strlen($noteShort) > 120) {
                          $noteShort = substr($noteShort, 0, 120) . '…';
                      }
                    ?>
                    <div class="muted" style="font-size:.85rem;white-space:pre-wrap"><?= e($noteShort) ?></div>
                  <?php endif; ?>
                  <?php if ($ph): ?><div><a href="<?= e($ph) ?>" target="_blank">फोटो</a></div><?php endif; ?>
                </td>
                <td><?= e($r['village_name'] ?? '—') ?></td>
                <td>
                  <span class="pill <?= ($r['status'] ?? '') === 'done' ? 'pill-ok' : 'pill-warn' ?>">
                    <?= ($r['status'] ?? '') === 'done' ? 'पूर्ण' : 'खुले' ?>
                  </span>
                </td>
                <td>
                  <?php if (($r['status'] ?? '') !== 'done'): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="status">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="status" value="done">
                      <button class="btn btn-sm secondary" type="submit">पूर्ण</button>
                    </form>
                  <?php else: ?>
                    —
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pager('project_diary.php', $diaryQuery, $page, $pages); ?>
    <?php endif; ?>
    </section>
    </div>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
