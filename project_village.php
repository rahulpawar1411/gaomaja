<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/project.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/uploads.php';

$me = auth_require();
$pdo = db();
ensure_project_schema($pdo);
uploads_ensure_dirs();

$lgd = trim((string) ($_GET['lgd'] ?? $_POST['village_lgd'] ?? ''));
if ($lgd === '') {
    http_response_code(400);
    echo 'गाव LGD आवश्यक';
    exit;
}

$vname = project_village_name($pdo, $lgd);
$gs = project_gs_for_village($pdo, $lgd);
$canEdit = project_can_edit_beneficiary($me);
$flash = '';
$flashErr = '';
$bankStages = project_bank_stages();
$shedStages = project_shed_stages();
$bizList = biz_list($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'add' && $canEdit) {
            $res = project_add_beneficiary($pdo, $me, [
                'name' => $_POST['name'] ?? '',
                'mobile' => $_POST['mobile'] ?? '',
                'role_code' => $_POST['role_code'] ?? 'US',
                'village_lgd' => $lgd,
                'village_name' => $vname,
                'biz_code' => $_POST['biz_code'] ?? '',
                'gender' => $_POST['gender'] ?? '',
                'bank_stage' => $_POST['bank_stage'] ?? 'B1',
                'shed_status' => $_POST['shed_status'] ?? '',
                'partner_id' => $_POST['partner_id'] ?? 0,
            ]);
            if ($res['ok']) {
                $pid = (int) $res['id'];
                if (!empty($_FILES['photo']) && is_array($_FILES['photo'])) {
                    $up = save_people_photo($_FILES['photo'], $pid);
                    if ($up['ok'] && !empty($up['path'])) {
                        $pdo->prepare('UPDATE people SET photo_path = ? WHERE id = ?')
                            ->execute([$up['path'], $pid]);
                    } elseif (!$up['ok'] && !empty($up['error'])) {
                        $flashErr = 'नोंद झाली; फोटो: ' . $up['error'];
                    }
                }
                if ($flashErr === '') {
                    $flash = 'लाभार्थी जोडला';
                }
            } else {
                $flashErr = $res['error'] ?? 'त्रुटी';
            }
        } elseif ($action === 'stage' && $canEdit) {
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
}

$people = project_people_in_village($pdo, $lgd);
$farmers = array_values(array_filter($people, static function ($p) {
    return ($p['role_code'] ?? '') === 'FARMER';
}));
$counts = ['UGL' => 0, 'FARMER' => 0, 'US' => 0, 'other' => 0];
foreach ($people as $p) {
    $r = (string) ($p['role_code'] ?? '');
    if (isset($counts[$r])) {
        $counts[$r]++;
    } else {
        $counts['other']++;
    }
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($vname) ?> — प्रकल्प</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'गाव बोर्ड'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="ux-actions" style="margin-bottom:10px">
      <a class="btn secondary" href="project.php">← प्रकल्प</a>
      <?php if ($gs): ?>
        <a class="btn secondary" href="project_gs.php?id=<?= (int) $gs['id'] ?>"><?= e($gs['name']) ?></a>
      <?php endif; ?>
      <a class="btn secondary" href="project_bank.php">बँक बोर्ड</a>
    </div>

    <div class="page-hero">
      <h1><?= e($vname) ?></h1>
      <p class="muted" style="margin:0">
        LGD <?= e($lgd) ?>
        <?php if ($gs): ?>
          · <?= e($gs['name']) ?> · <?= e($gs['circle_name'] ?? '') ?>
        <?php else: ?>
          · <span class="pill pill-warn">ग्रामसंघात नाही</span>
        <?php endif; ?>
      </p>
    </div>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <div class="stats-row" style="grid-template-columns:repeat(4,minmax(0,1fr))">
      <div class="stat"><b><?= (int) $counts['UGL'] ?></b><span>UGL</span></div>
      <div class="stat"><b><?= (int) $counts['FARMER'] ?></b><span>शेतकरी</span></div>
      <div class="stat"><b><?= (int) $counts['US'] ?></b><span>सखी</span></div>
      <div class="stat"><b><?= count($people) ?></b><span>एकूण</span></div>
    </div>

    <div class="ux-split">
    <?php if ($canEdit): ?>
      <section class="ux-panel">
        <div class="ux-panel-head"><h2>लाभार्थी जोडा</h2></div>
        <form method="post" enctype="multipart/form-data" class="cascade ux-form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="village_lgd" value="<?= e($lgd) ?>">
          <div class="field">
            <label for="name">नाव</label>
            <input id="name" name="name" required maxlength="191">
          </div>
          <div class="field">
            <label for="mobile">मोबाइल (+91)</label>
            <?= mobile_input('mobile', 'mobile', '', ['placeholder' => '10 अंक']) ?>
          </div>
          <div class="field">
            <label for="role_code">पद</label>
            <select id="role_code" name="role_code">
              <option value="US">उद्योग सखी (US)</option>
              <option value="FARMER">शेतकरी (FARMER)</option>
              <option value="UGL">UGL</option>
            </select>
          </div>
          <div class="field">
            <label for="gender">लिंग</label>
            <select id="gender" name="gender">
              <option value="">—</option>
              <option value="F">स्त्री</option>
              <option value="M">पुरुष</option>
            </select>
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
          <div class="field">
            <label for="bank_stage">बँक स्थिती</label>
            <select id="bank_stage" name="bank_stage">
              <?php foreach ($bankStages as $code => $label): ?>
                <option value="<?= e($code) ?>" <?= $code === 'B1' ? 'selected' : '' ?>><?= e($code) ?> — <?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="shed_status">शेड</label>
            <select id="shed_status" name="shed_status">
              <option value="">—</option>
              <?php foreach ($shedStages as $code => $label): ?>
                <option value="<?= e($code) ?>"><?= e($code) ?> — <?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="partner_id">शेतकरी भागीदार (सखी साठी)</label>
            <select id="partner_id" name="partner_id">
              <option value="0">—</option>
              <?php foreach ($farmers as $f): ?>
                <option value="<?= (int) $f['id'] ?>"><?= e($f['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field field-span-2">
            <label for="photo">फोटो (compress · GPS नाही)</label>
            <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp,image/gif">
          </div>
          <div class="form-actions"><button class="btn" type="submit">जोडा</button></div>
        </form>
      </section>
    <?php endif; ?>

    <section class="ux-panel">
    <div class="ux-panel-head">
      <h2>गावातील लोक</h2>
      <span class="muted"><?= count($people) ?></span>
    </div>
    <?php if (!$people): ?>
      <div class="empty-state">
        <strong>अजून नोंद नाही</strong>
        <span>लाभार्थी जोडा — सखी / शेतकरी / UGL.</span>
      </div>
    <?php else: ?>
      <div class="xsheet-meta"><strong>Sheet · गाव लोक</strong><span>LGD <?= e($lgd) ?> · Rows: <?= count($people) ?></span></div>
      <div class="xsheet-wrap">
        <table class="table xsheet">
          <thead>
            <tr>
              <th>A · नाव</th>
              <th>B · पद</th>
              <th>C · व्यवसाय</th>
              <th>D · बँक</th>
              <th>E · शेड</th>
              <th>F · मंजुरी</th>
              <?php if ($canEdit): ?><th>G · अपडेट</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($people as $p): ?>
              <?php
                $photo = upload_public_url($p['photo_path'] ?? null);
                $ap = (string) ($p['approval_status'] ?? 'approved');
              ?>
              <tr>
                <td>
                  <div class="cell-stack">
                    <strong><?= e($p['name']) ?></strong>
                    <?php if (!empty($p['mobile'])): ?><span class="sub mobile-display"><?= e(format_mobile($p['mobile'])) ?></span><?php endif; ?>
                  </div>
                </td>
                <td class="code"><?= e($p['role_code']) ?></td>
                <td><?= e(biz_label((string) ($p['biz_code'] ?? ''), $pdo) ?: '—') ?></td>
                <td class="code"><?= e(($p['bank_stage'] ?? '') !== '' ? $p['bank_stage'] : '—') ?></td>
                <td class="code"><?= e(($p['shed_status'] ?? '') !== '' ? $p['shed_status'] : '—') ?></td>
                <td>
                  <span class="pill <?= $ap === 'proposed' ? 'pill-warn' : ($ap === 'approved' ? 'pill-ok' : '') ?>">
                    <?= e(project_approval_labels()[$ap] ?? $ap) ?>
                  </span>
                </td>
                <?php if ($canEdit): ?>
                  <td>
                    <form method="post" class="inline-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="stage">
                      <input type="hidden" name="person_id" value="<?= (int) $p['id'] ?>">
                      <select name="bank_stage">
                        <option value="">बँक</option>
                        <?php foreach ($bankStages as $code => $label): ?>
                          <option value="<?= e($code) ?>" <?= ($p['bank_stage'] ?? '') === $code ? 'selected' : '' ?>><?= e($code) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <select name="shed_status">
                        <option value="">शेड</option>
                        <?php foreach ($shedStages as $code => $label): ?>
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
    <?php endif; ?>
    </section>
    </div>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
