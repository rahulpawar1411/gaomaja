<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/project.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/filter_drawer.php';
require_once __DIR__ . '/includes/paging.php';

$me = auth_require();
$pdo = db();
ensure_project_schema($pdo);

$stage = trim((string) ($_GET['stage'] ?? 'all'));
$q = trim((string) ($_GET['q'] ?? ''));
[$page, $perPage] = page_request(20);
$doExport = trim((string) ($_GET['export'] ?? '')) === 'csv';
$flash = '';
$flashErr = '';
$canEdit = project_can_edit_beneficiary($me) || project_can_manage($me);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी';
    } else {
        $res = project_update_person_stages(
            $pdo,
            $me,
            (int) ($_POST['person_id'] ?? 0),
            (string) ($_POST['bank_stage'] ?? ''),
            (string) ($_POST['shed_status'] ?? '')
        );
        if ($res['ok']) {
            $flash = 'स्थिती अपडेट';
        } else {
            $flashErr = $res['error'] ?? 'त्रुटी';
        }
    }
}

$stages = project_bank_stages();
$sheds = project_shed_stages();
$stageKey = $stage === 'all' ? null : $stage;

if ($doExport) {
    $exportBoard = project_bank_board($pdo, $stageKey, $q, 5000, 0);
    $out = [];
    foreach ($exportBoard['rows'] as $r) {
        $out[] = [
            $r['id'],
            $r['name'],
            format_mobile($r['mobile'] ?? null, ''),
            $r['role_full'] ?? $r['role_code'],
            $r['village_name'] ?? $r['village_lgd'] ?? '',
            $r['biz_code'] ?? '',
            $r['bank_stage'] ?? '',
            $r['shed_status'] ?? '',
        ];
    }
    csv_download('gaomaja_bank_' . date('Ymd_His') . '.csv', [
        'ID', 'नाव', 'मोबाइल', 'पद', 'गाव', 'व्यवसाय', 'बँक', 'शेड',
    ], $out);
}

$board = project_bank_board($pdo, $stageKey, $q, $perPage, 0);
$counts = $board['counts'];
$listTotal = (int) ($board['total'] ?? 0);
$meta = page_meta($listTotal, $page, $perPage);
$page = $meta['page'];
$pages = $meta['pages'];
if ($meta['offset'] > 0) {
    $board = project_bank_board($pdo, $stageKey, $q, $perPage, $meta['offset']);
}
$rows = $board['rows'];
$total = array_sum($counts);
$bankQuery = ['stage' => $stage, 'q' => $q, 'per_page' => $perPage];
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>बँक बोर्ड — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'बँक बोर्ड'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="ux-actions" style="margin-bottom:10px">
      <a class="btn secondary" href="project.php">← प्रकल्प</a>
      <a class="btn secondary" href="project_daily.php">D01</a>
      <a class="btn secondary" href="project_approvals.php">मंजुरी</a>
    </div>
    <div class="page-hero">
      <h1>बँक बोर्ड (B1–B9)</h1>
      <p class="muted" style="margin:0">मंजूर लाभार्थी · स्थितीनुसार फिल्टर · एकूण <?= (int) $total ?></p>
    </div>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <?php
      $bankFilterActive = filter_active_count(
          ['stage' => $stage, 'q' => $q],
          ['stage' => 'all', 'q' => '']
      );
    ?>
    <div class="toolbar-row">
      <?php filter_toolbar('fdBank', $bankFilterActive, 'project_bank.php'); ?>
    </div>

    <div class="stage-bar">
      <a class="<?= $stage === 'all' ? 'is-on' : '' ?>" href="?stage=all&q=<?= rawurlencode($q) ?>">सर्व<small><?= (int) $total ?></small></a>
      <?php foreach ($stages as $code => $label): ?>
        <a class="<?= $stage === $code ? 'is-on' : '' ?>"
           href="?stage=<?= e($code) ?>&q=<?= rawurlencode($q) ?>"
           title="<?= e($label) ?>"><?= e($code) ?><small><?= (int) ($counts[$code] ?? 0) ?></small></a>
      <?php endforeach; ?>
      <a class="<?= $stage === 'none' ? 'is-on' : '' ?>" href="?stage=none&q=<?= rawurlencode($q) ?>">रिक्त<small><?= (int) ($counts[''] ?? 0) ?></small></a>
    </div>

    <?php filter_drawer_begin('fdBank', 'बँक फिल्टर'); ?>
    <form method="get" class="filter-drawer-form">
      <div class="filter-drawer-fields">
        <div class="field">
          <label for="stage">B स्थिती</label>
          <select id="stage" name="stage">
            <option value="all" <?= $stage === 'all' ? 'selected' : '' ?>>सर्व</option>
            <?php foreach ($stages as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= $stage === $code ? 'selected' : '' ?>><?= e($code) ?> — <?= e($label) ?></option>
            <?php endforeach; ?>
            <option value="none" <?= $stage === 'none' ? 'selected' : '' ?>>रिक्त</option>
          </select>
        </div>
        <div class="field">
          <label for="q">शोध (नाव / गाव / मोबाइल)</label>
          <input id="q" name="q" value="<?= e($q) ?>" placeholder="नाव / गाव / मोबाइल">
        </div>
      </div>
      <div class="filter-drawer-actions">
        <button class="btn" type="submit">लागू करा</button>
        <a class="btn secondary" href="project_bank.php">Reset</a>
      </div>
    </form>
    <?php filter_drawer_end(); ?>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>यादी</h2>
        <span class="muted"><?= (int) $listTotal ?></span>
      </div>
      <?php if (!$rows): ?>
        <div class="empty-state">
          <strong>या फिल्टरसाठी रेकॉर्ड नाही</strong>
          <span>दुसरी B-स्थिती निवडा किंवा शोध बदला.</span>
        </div>
      <?php else: ?>
        <?php
          render_list_bar(
              page_range_label($listTotal, $page, $perPage) . ' · पृष्ठ ' . $page . '/' . $pages,
              'project_bank.php?' . page_qs($bankQuery, ['export' => 'csv'])
          );
        ?>
        <div class="xsheet-meta"><strong>Sheet · बँक बोर्ड</strong><span>Filter: <?= e($stage) ?> · Page <?= (int) $page ?></span></div>
        <div class="xsheet-wrap">
          <table class="table xsheet">
            <thead>
              <tr>
                <th>A · नाव</th>
                <th>B · पद</th>
                <th>C · गाव</th>
                <th>D · व्यवसाय</th>
                <th>E · बँक</th>
                <th>F · शेड</th>
                <?php if ($canEdit): ?><th>G · अपडेट</th><?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $p): ?>
                <tr>
                  <td>
                    <div class="cell-stack">
                      <strong><?= e($p['name']) ?></strong>
                      <?php if (!empty($p['mobile'])): ?><span class="sub mobile-display"><?= e(format_mobile($p['mobile'])) ?></span><?php endif; ?>
                    </div>
                  </td>
                  <td class="code"><?= e($p['role_code']) ?></td>
                  <td>
                    <div class="cell-stack">
                      <span><?= e($p['village_name'] ?? '') ?></span>
                      <?php if (!empty($p['village_lgd'])): ?>
                        <span class="sub"><a href="project_village.php?lgd=<?= rawurlencode((string) $p['village_lgd']) ?>"><?= e($p['village_lgd']) ?></a></span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td><?= e(biz_label((string) ($p['biz_code'] ?? ''), $pdo) ?: '—') ?></td>
                  <td class="code"><?= e(($p['bank_stage'] ?? '') !== '' ? $p['bank_stage'] : '—') ?></td>
                  <td class="code"><?= e(($p['shed_status'] ?? '') !== '' ? $p['shed_status'] : '—') ?></td>
                  <?php if ($canEdit): ?>
                    <td>
                      <form method="post" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                        <select name="bank_stage">
                          <option value="">—</option>
                          <?php foreach ($stages as $code => $label): ?>
                            <option value="<?= e($code) ?>" <?= ($p['bank_stage'] ?? '') === $code ? 'selected' : '' ?>><?= e($code) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <select name="shed_status">
                          <option value="">शेड</option>
                          <?php foreach ($sheds as $code => $label): ?>
                            <option value="<?= e($code) ?>" <?= ($p['shed_status'] ?? '') === $code ? 'selected' : '' ?>><?= e($code) ?></option>
                          <?php endforeach; ?>
                        </select>
                        <button class="btn btn-sm secondary" type="submit">Save</button>
                      </form>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php render_pager('project_bank.php', $bankQuery, $page, $pages); ?>
      <?php endif; ?>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
