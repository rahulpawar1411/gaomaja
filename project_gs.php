<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/project.php';
require_once __DIR__ . '/includes/filter_drawer.php';

$me = auth_require();
$pdo = db();
ensure_project_schema($pdo);
$canManage = project_can_manage($me);

$gsId = (int) ($_GET['id'] ?? 0);
$circleFilter = (int) ($_GET['circle_id'] ?? 0);
$flash = '';
$flashErr = '';
$q = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    if (!csrf_validate()) {
        $flashErr = 'CSRF अयशस्वी';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create_gs') {
            $circleId = (int) ($_POST['circle_id'] ?? 0);
            $name = (string) ($_POST['name'] ?? '');
            $lgds = $_POST['village_lgd'] ?? [];
            $names = $_POST['village_name'] ?? [];
            if (!is_array($lgds)) {
                $lgds = [];
            }
            if (!is_array($names)) {
                $names = [];
            }
            $villages = [];
            foreach ($lgds as $i => $lgd) {
                $lgd = trim((string) $lgd);
                if ($lgd === '') {
                    continue;
                }
                $villages[] = [
                    'lgd' => $lgd,
                    'name' => trim((string) ($names[$i] ?? '')),
                ];
            }
            $res = project_create_gs($pdo, $me, $circleId, $name, $villages);
            if ($res['ok']) {
                header('Location: project_gs.php?id=' . (int) $res['id'] . '&ok=1');
                exit;
            }
            $flashErr = $res['error'] ?? 'त्रुटी';
            $circleFilter = $circleId;
        }
    }
}

if (isset($_GET['ok'])) {
    $flash = 'ग्रामसंघ तयार झाला';
}

$gs = $gsId ? project_gs_by_id($pdo, $gsId) : null;
$gsVillages = $gs ? project_gs_villages($pdo, $gsId) : [];
$circles = project_circles($pdo);
$searchVillages = $canManage && !$gs ? project_search_villages($pdo, $q, 50) : [];
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ग्रामसंघ — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'ग्रामसंघ'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="nav">
      <a class="btn secondary" href="project.php">← प्रकल्प</a>
    </div>

    <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($flashErr): ?><div class="alert err"><?= e($flashErr) ?></div><?php endif; ?>

    <?php if ($gs): ?>
      <div class="page-hero">
        <h1><?= e($gs['name']) ?></h1>
        <p class="muted" style="margin:0">
          <code><?= e($gs['code']) ?></code> · सर्कल: <?= e($gs['circle_name'] ?? '') ?>
        </p>
      </div>
      <h2 style="font-size:1.05rem">गावे (<?= count($gsVillages) ?>)</h2>
      <?php if (!$gsVillages): ?>
        <p class="muted">गाव जोडलेले नाहीत.</p>
      <?php else: ?>
        <div class="xsheet-meta"><strong>Sheet · ग्रामसंघ गावे</strong><span>Rows: <?= count($gsVillages) ?></span></div>
        <div class="xsheet-wrap">
          <table class="table xsheet">
            <thead>
              <tr>
                <th>A · LGD</th>
                <th>B · गाव</th>
                <th>C · क्रिया</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($gsVillages as $v): ?>
                <tr>
                  <td class="code"><?= e($v['village_lgd']) ?></td>
                  <td><?= e($v['village_name'] ?: $v['village_lgd']) ?></td>
                  <td>
                    <a class="btn btn-sm" href="project_village.php?lgd=<?= rawurlencode($v['village_lgd']) ?>">गाव बोर्ड</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

    <?php elseif ($canManage): ?>
      <div class="page-hero">
        <h1>नवीन ग्रामसंघ</h1>
        <p class="muted" style="margin:0">जास्तीत जास्त 5 गावे · एक गाव एकाच ग्रामसंघात</p>
      </div>

      <form method="post" class="cascade" id="gsForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_gs">
        <div class="field">
          <label for="circle_id">सर्कल</label>
          <select id="circle_id" name="circle_id" required>
            <option value="">— निवडा —</option>
            <?php foreach ($circles as $c): ?>
              <option value="<?= (int) $c['id'] ?>" <?= $circleFilter === (int) $c['id'] ? 'selected' : '' ?>>
                <?= e($c['name']) ?> (<?= e($c['code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="gs_name">ग्रामसंघ नाव</label>
          <input id="gs_name" name="name" required maxlength="191" placeholder="उदा. पानवाडी ग्रामसंघ">
        </div>

        <div class="field">
          <label>निवडलेली गावे (max 5)</label>
          <div id="picked" class="picked-vills" style="display:flex;flex-wrap:wrap;gap:8px;min-height:36px"></div>
          <div id="pickedInputs"></div>
        </div>

        <button class="btn" type="submit">ग्रामसंघ सेव्ह</button>
      </form>

      <?php
        $gsFilterActive = filter_active_count(
            ['q' => $q, 'circle_id' => $circleFilter],
            ['q' => '', 'circle_id' => 0]
        );
      ?>
      <div class="toolbar-row" style="margin-top:16px">
        <h2 style="margin:0">गाव शोधा व जोडा</h2>
        <?php filter_toolbar('fdGsSearch', $gsFilterActive, $circleFilter ? ('project_gs.php?circle_id=' . (int) $circleFilter) : 'project_gs.php'); ?>
      </div>
      <?php filter_drawer_begin('fdGsSearch', 'गाव शोध फिल्टर'); ?>
      <form method="get" class="filter-drawer-form">
        <?php if ($circleFilter): ?>
          <input type="hidden" name="circle_id" value="<?= (int) $circleFilter ?>">
        <?php endif; ?>
        <div class="filter-drawer-fields">
          <div class="field">
            <label for="q">शोध (गाव नाव / LGD)</label>
            <input id="q" name="q" value="<?= e($q) ?>" placeholder="गाव नाव / LGD">
          </div>
        </div>
        <div class="filter-drawer-actions">
          <button class="btn" type="submit">शोधा</button>
          <a class="btn secondary" href="<?= $circleFilter ? ('project_gs.php?circle_id=' . (int) $circleFilter) : 'project_gs.php' ?>">Reset</a>
        </div>
      </form>
      <?php filter_drawer_end(); ?>

      <div class="xsheet-meta"><strong>Sheet · गाव शोध</strong><span>Rows: <?= count($searchVillages) ?></span></div>
      <div class="xsheet-wrap">
        <table class="table xsheet">
          <thead>
            <tr>
              <th>A · LGD</th>
              <th>B · गाव</th>
              <th>C · तालुका</th>
              <th>D · क्रिया</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($searchVillages as $v): ?>
              <?php
                $taken = project_gs_for_village($pdo, (string) $v['lgd_code']);
              ?>
              <tr>
                <td class="code"><?= e($v['lgd_code']) ?></td>
                <td><?= e($v['name_mr']) ?></td>
                <td><?= e($v['taluka_name'] ?? '') ?></td>
                <td>
                  <?php if ($taken): ?>
                    <span class="pill pill-warn">आधीच: <?= e($taken['name']) ?></span>
                  <?php else: ?>
                    <button type="button" class="btn btn-sm secondary pick-vil"
                            data-lgd="<?= e($v['lgd_code']) ?>"
                            data-name="<?= e($v['name_mr']) ?>">जोडा</button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <script>
        (function () {
          var picked = [];
          var box = document.getElementById('picked');
          var inputs = document.getElementById('pickedInputs');
          function render() {
            box.innerHTML = '';
            inputs.innerHTML = '';
            picked.forEach(function (v, i) {
              var chip = document.createElement('span');
              chip.className = 'pill';
              chip.style.cursor = 'pointer';
              chip.textContent = v.name + ' ×';
              chip.title = 'काढा';
              chip.onclick = function () {
                picked.splice(i, 1);
                render();
              };
              box.appendChild(chip);
              var a = document.createElement('input');
              a.type = 'hidden'; a.name = 'village_lgd[]'; a.value = v.lgd;
              var b = document.createElement('input');
              b.type = 'hidden'; b.name = 'village_name[]'; b.value = v.name;
              inputs.appendChild(a); inputs.appendChild(b);
            });
            if (!picked.length) {
              box.innerHTML = '<span class="muted">अजून गाव नाही</span>';
            }
          }
          document.querySelectorAll('.pick-vil').forEach(function (btn) {
            btn.addEventListener('click', function () {
              if (picked.length >= 5) { alert('Max 5 गावे'); return; }
              var lgd = btn.getAttribute('data-lgd');
              if (picked.some(function (x) { return x.lgd === lgd; })) return;
              picked.push({ lgd: lgd, name: btn.getAttribute('data-name') || lgd });
              render();
            });
          });
          render();
        })();
      </script>

    <?php else: ?>
      <p class="muted">ग्रामसंघ तयार करण्याची परवानगी नाही.</p>
      <p><a class="btn secondary" href="project.php">← प्रकल्प</a></p>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
