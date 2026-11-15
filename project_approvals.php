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

if (!project_can_manage($me) && !auth_is_admin($me)) {
    http_response_code(403);
    echo 'मंजुरी फक्त वरिष्ठ पदे / Admin';
    exit;
}

$filter = trim((string) ($_GET['filter'] ?? 'proposed'));
if (!in_array($filter, ['proposed', 'approved', 'rejected', 'all'], true)) {
    $filter = 'proposed';
}
$flash = '';
$flashErr = '';
$labels = project_approval_labels();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी';
    } else {
        $res = project_set_approval(
            $pdo,
            $me,
            (int) ($_POST['person_id'] ?? 0),
            (string) ($_POST['decision'] ?? '')
        );
        if ($res['ok']) {
            $flash = 'मंजुरी अपडेट';
        } else {
            $flashErr = $res['error'] ?? 'त्रुटी';
        }
    }
}

[$page, $perPage] = page_request(20);
$doExport = trim((string) ($_GET['export'] ?? '')) === 'csv';
$counts = project_approval_counts($pdo);

if ($doExport) {
    $exportAppr = project_approvals_list($pdo, $filter, 5000, 0);
    $out = [];
    foreach ($exportAppr['rows'] as $p) {
        $ap = (string) ($p['approval_status'] ?? 'approved');
        $out[] = [
            $p['id'],
            $p['name'],
            format_mobile($p['mobile'] ?? null, ''),
            $p['role_code'] ?? '',
            $p['village_name'] ?? '',
            $labels[$ap] ?? $ap,
            $p['proposer_name'] ?? '',
        ];
    }
    csv_download('gaomaja_approvals_' . date('Ymd_His') . '.csv', [
        'ID', 'नाव', 'मोबाइल', 'पद', 'गाव', 'स्थिती', 'प्रस्तावक',
    ], $out);
}

$apprList = project_approvals_list($pdo, $filter, $perPage, 0);
$listTotal = (int) ($apprList['total'] ?? 0);
$meta = page_meta($listTotal, $page, $perPage);
$page = $meta['page'];
$pages = $meta['pages'];
if ($meta['offset'] > 0) {
    $apprList = project_approvals_list($pdo, $filter, $perPage, $meta['offset']);
}
$rows = $apprList['rows'];
$apprQuery = ['filter' => $filter, 'per_page' => $perPage];
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>मंजुरी — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'मंजुरी'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="ux-actions" style="margin-bottom:10px">
      <a class="btn secondary" href="project.php">← प्रकल्प</a>
      <a class="btn secondary" href="project_bank.php">बँक बोर्ड</a>
    </div>
    <div class="page-hero">
      <h1>मंजुरी (Approval)</h1>
      <p class="muted" style="margin:0">प्रस्तावित → मंजूर / नाकारले · UGL नोंदी प्रस्तावित येतात</p>
    </div>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="stats-row" style="grid-template-columns:repeat(3,minmax(0,1fr))">
      <div class="stat warn"><b><?= (int) ($counts['proposed'] ?? 0) ?></b><span>प्रस्तावित</span></div>
      <div class="stat"><b><?= (int) ($counts['approved'] ?? 0) ?></b><span>मंजूर</span></div>
      <div class="stat"><b><?= (int) ($counts['rejected'] ?? 0) ?></b><span>नाकारले</span></div>
    </div>

    <?php
      $apprFilterActive = filter_active_count(['filter' => $filter], ['filter' => 'proposed']);
      $apprOptions = ['proposed' => 'प्रस्तावित', 'approved' => 'मंजूर', 'rejected' => 'नाकारले', 'all' => 'सर्व'];
    ?>
    <div class="toolbar-row">
      <?php filter_toolbar('fdApprovals', $apprFilterActive, 'project_approvals.php'); ?>
    </div>
    <div class="stage-bar" style="grid-template-columns:repeat(4,minmax(0,1fr))">
      <?php foreach ($apprOptions as $k => $lab): ?>
        <a class="<?= $filter === $k ? 'is-on' : '' ?>" href="?filter=<?= e($k) ?>"><?= e($lab) ?></a>
      <?php endforeach; ?>
    </div>
    <?php filter_drawer_begin('fdApprovals', 'मंजुरी फिल्टर'); ?>
    <form method="get" class="filter-drawer-form">
      <div class="filter-drawer-fields">
        <div class="field">
          <label for="filter">स्थिती</label>
          <select id="filter" name="filter">
            <?php foreach ($apprOptions as $k => $lab): ?>
              <option value="<?= e($k) ?>" <?= $filter === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="filter-drawer-actions">
        <button class="btn" type="submit">लागू करा</button>
        <a class="btn secondary" href="project_approvals.php">Reset</a>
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
        <strong>यादी रिकामी</strong>
        <span>प्रस्तावित लाभार्थी इथे दिसतील.</span>
      </div>
    <?php else: ?>
      <?php
        render_list_bar(
            page_range_label($listTotal, $page, $perPage) . ' · पृष्ठ ' . $page . '/' . $pages,
            'project_approvals.php?' . page_qs($apprQuery, ['export' => 'csv'])
        );
      ?>
      <div class="xsheet-meta"><strong>Sheet · मंजुरी</strong><span>Filter: <?= e($filter) ?> · Page <?= (int) $page ?></span></div>
      <div class="xsheet-wrap">
        <table class="table xsheet">
          <thead>
            <tr>
              <th>A · नाव</th>
              <th>B · पद</th>
              <th>C · गाव</th>
              <th>D · स्थिती</th>
              <th>E · प्रस्तावक</th>
              <th>F · क्रिया</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $p): ?>
              <?php $ap = (string) ($p['approval_status'] ?? 'approved'); ?>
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
                <td>
                  <span class="pill <?= $ap === 'proposed' ? 'pill-warn' : ($ap === 'rejected' ? '' : 'pill-ok') ?>">
                    <?= e($labels[$ap] ?? $ap) ?>
                  </span>
                </td>
                <td><?= e($p['proposer_name'] ?? '—') ?></td>
                <td style="white-space:nowrap">
                  <?php if ($ap !== 'approved'): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="decision" value="approved">
                      <button class="btn btn-sm" type="submit">मंजूर</button>
                    </form>
                  <?php endif; ?>
                  <?php if ($ap !== 'rejected'): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="decision" value="rejected">
                      <button class="btn btn-sm secondary" type="submit">नाकार</button>
                    </form>
                  <?php endif; ?>
                  <?php if ($ap !== 'proposed'): ?>
                    <form method="post" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                      <input type="hidden" name="decision" value="proposed">
                      <button class="btn btn-sm secondary" type="submit">पुन्हा प्रस्तावित</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pager('project_approvals.php', $apprQuery, $page, $pages); ?>
    <?php endif; ?>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
