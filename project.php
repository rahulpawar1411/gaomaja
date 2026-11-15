<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/project.php';
require_once __DIR__ . '/includes/biz.php';

$me = auth_require();
$pdo = db();
ensure_project_schema($pdo);
$canManage = project_can_manage($me);
$flash = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी — पुन्हा प्रयत्न करा';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create_circle') {
            $res = project_create_circle(
                $pdo,
                $me,
                (string) ($_POST['name'] ?? ''),
                trim((string) ($_POST['vidhansabha_code'] ?? '')) ?: null,
                trim((string) ($_POST['vidhansabha_name'] ?? '')) ?: null
            );
            if ($res['ok']) {
                $flash = 'सर्कल तयार: ' . ($res['code'] ?? '');
            } else {
                $flashErr = $res['error'] ?? 'त्रुटी';
            }
        }
    }
}

$summary = project_summary($pdo);
$circles = project_circles($pdo);
$gsList = project_gramsanghs($pdo);
$approvalCounts = project_approval_counts($pdo);

$vsOpts = [];
try {
    $vsOpts = $pdo->query(
        'SELECT lgd_code, name_mr FROM vidhansabhas ORDER BY name_mr LIMIT 400'
    )->fetchAll() ?: [];
} catch (Throwable $e) {
    $vsOpts = [];
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>प्रकल्प — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'प्रकल्प'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="page-hero">
      <h1>प्रकल्प</h1>
      <p class="muted" style="margin:0">सर्कल → ग्रामसंघ → गाव · D01 · बँक · डायरी · मंजुरी</p>
    </div>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="stats-row">
      <div class="stat"><b><?= (int) $summary['circles'] ?></b><span>सर्कल</span></div>
      <div class="stat"><b><?= (int) $summary['gs'] ?></b><span>ग्रामसंघ</span></div>
      <div class="stat"><b><?= (int) $summary['villages'] ?></b><span>गावे</span></div>
      <div class="stat"><b><?= (int) $summary['ben'] ?></b><span>लाभार्थी</span></div>
      <div class="stat warn"><b><?= (int) $summary['bankPending'] ?></b><span>बँक बाकी</span></div>
    </div>

    <div class="ux-actions">
      <a class="btn" href="project_daily.php">D01 दैनंदिन</a>
      <a class="btn secondary" href="project_bank.php">बँक बोर्ड</a>
      <a class="btn secondary" href="project_diary.php">डायरी</a>
      <?php if ($canManage): ?>
        <a class="btn secondary" href="project_approvals.php">मंजुरी (<?= (int) ($approvalCounts['proposed'] ?? 0) ?>)</a>
        <a class="btn secondary" href="project_gs.php">+ ग्रामसंघ</a>
      <?php endif; ?>
    </div>

    <div class="ux-split">
      <?php if ($canManage): ?>
        <section class="ux-panel">
          <div class="ux-panel-head"><h2>नवीन सर्कल</h2></div>
          <form method="post" class="cascade ux-form-grid">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_circle">
            <div class="field field-span-2">
              <label for="cname">नाव</label>
              <input id="cname" name="name" required maxlength="191" placeholder="उदा. सर्कल 1 · मेंढेपठार">
            </div>
            <div class="field field-span-2">
              <label for="vs">विधानसभा (ऐच्छिक)</label>
              <select id="vs" name="vidhansabha_code">
                <option value="">— निवडा —</option>
                <?php foreach ($vsOpts as $vs): ?>
                  <option value="<?= e($vs['lgd_code']) ?>"><?= e($vs['name_mr']) ?> (<?= e($vs['lgd_code']) ?>)</option>
                <?php endforeach; ?>
              </select>
              <input type="hidden" name="vidhansabha_name" id="vs_name" value="">
            </div>
            <div class="form-actions">
              <button class="btn" type="submit">सर्कल तयार</button>
              <a class="btn secondary" href="project_gs.php">ग्रामसंघ जोडा</a>
            </div>
          </form>
        </section>
      <?php else: ?>
        <section class="ux-panel">
          <div class="ux-panel-head"><h2>त्वरित माहिती</h2></div>
          <p class="muted" style="margin:0">प्रस्तावित मंजुरी: <strong><?= (int) ($approvalCounts['proposed'] ?? 0) ?></strong></p>
          <p class="muted">मंजूर: <strong><?= (int) ($approvalCounts['approved'] ?? 0) ?></strong></p>
        </section>
      <?php endif; ?>

      <section class="ux-panel">
        <div class="ux-panel-head">
          <h2>सर्कल यादी</h2>
          <span class="muted"><?= count($circles) ?> नोंदी</span>
        </div>
        <?php if (!$circles): ?>
          <div class="empty-state">
            <strong>अजून सर्कल नाही</strong>
            <span><?= $canManage ? 'डावीकडे फॉर्मने पहिला सर्कल तयार करा.' : 'Admin / MD कडून सर्कल तयार होईल.' ?></span>
          </div>
        <?php else: ?>
          <div class="xsheet-meta"><strong>Sheet · सर्कल</strong><span>Rows: <?= count($circles) ?></span></div>
          <div class="xsheet-wrap">
            <table class="table xsheet">
              <thead>
                <tr>
                  <th>A · कोड</th>
                  <th>B · नाव</th>
                  <th>C · विधानसभा</th>
                  <th class="num">D · GS</th>
                  <th class="num">E · गावे</th>
                  <th>F · क्रिया</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($circles as $c): ?>
                  <tr>
                    <td class="code"><?= e($c['code']) ?></td>
                    <td><?= e($c['name']) ?></td>
                    <td><?= e($c['vidhansabha_name'] ?: '—') ?></td>
                    <td class="num"><?= (int) $c['gs_cnt'] ?></td>
                    <td class="num"><?= (int) $c['village_cnt'] ?></td>
                    <td><a class="btn secondary btn-sm" href="project_gs.php?circle_id=<?= (int) $c['id'] ?>">उघडा</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>

    <section class="ux-panel">
      <div class="ux-panel-head">
        <h2>ग्रामसंघ</h2>
        <span class="muted"><?= count($gsList) ?> नोंदी</span>
      </div>
      <?php if (!$gsList): ?>
        <div class="empty-state">
          <strong>अजून ग्रामसंघ नाही</strong>
          <span>सर्कल नंतर 1–5 गावे जोडून ग्रामसंघ तयार करा.</span>
          <?php if ($canManage): ?><a class="btn" href="project_gs.php">ग्रामसंघ तयार</a><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="xsheet-meta"><strong>Sheet · ग्रामसंघ</strong><span>Rows: <?= count($gsList) ?></span></div>
        <div class="xsheet-wrap">
          <table class="table xsheet">
            <thead>
              <tr>
                <th>A · कोड</th>
                <th>B · नाव</th>
                <th>C · सर्कल</th>
                <th class="num">D · गावे</th>
                <th>E · क्रिया</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($gsList as $g): ?>
                <tr>
                  <td class="code"><?= e($g['code']) ?></td>
                  <td><?= e($g['name']) ?></td>
                  <td><?= e($g['circle_name'] ?? '') ?></td>
                  <td class="num"><?= (int) ($g['village_cnt'] ?? 0) ?></td>
                  <td><a class="btn secondary btn-sm" href="project_gs.php?id=<?= (int) $g['id'] ?>">गावे</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
  <script>
    (function () {
      var sel = document.getElementById('vs');
      var hidden = document.getElementById('vs_name');
      if (!sel || !hidden) return;
      sel.addEventListener('change', function () {
        var opt = sel.options[sel.selectedIndex];
        hidden.value = opt && opt.value ? opt.textContent.replace(/\s*\([^)]*\)\s*$/, '').trim() : '';
      });
    })();
  </script>
</body>
</html>
