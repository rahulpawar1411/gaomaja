<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/tasks.php';
require_once __DIR__ . '/includes/biz.php';
require_once __DIR__ . '/includes/location.php';

$me = auth_require();
ensure_people_schema(db());
ensure_biz_schema(db());
$pdo = db();
$isAdmin = auth_is_admin($me);

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id < 1) {
    header('Location: users.php');
    exit;
}

$st = $pdo->prepare('SELECT * FROM people WHERE id = ? LIMIT 1');
$st->execute([$id]);
$person = $st->fetch();
if (!$person) {
    http_response_code(404);
    echo 'User सापडला नाही';
    exit;
}

if (!can_manage_person($me, $person)) {
    http_response_code(403);
    echo 'या user ला edit करण्याची परवानगी नाही';
    exit;
}

$msg = '';
$err = '';
$bizList = biz_list($pdo);
$roles = role_list();

// Eligible reporting seniors: same village or any active with parent role / MD for top
$parentRole = role_parent_code((string) $person['role_code']);
$seniors = [];
if ($parentRole) {
    $sst = $pdo->prepare(
        "SELECT id, name, role_code, village_name FROM people
         WHERE status = 'active' AND role_code = ? AND id <> ?
         ORDER BY name LIMIT 300"
    );
    $sst->execute([$parentRole, $id]);
    $seniors = $sst->fetchAll();
}
// Also allow MD as senior for CC/PD/ED chain flexibility for admin
if ($isAdmin && $parentRole !== 'MD') {
    $md = $pdo->query(
        "SELECT id, name, role_code, village_name FROM people
         WHERE status = 'active' AND role_code = 'MD' ORDER BY name LIMIT 50"
    )->fetchAll();
    $seen = array_column($seniors, 'id');
    foreach ($md as $m) {
        if (!in_array((int) $m['id'], array_map('intval', $seen), true)) {
            $seniors[] = $m;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = trim((string) ($_POST['action'] ?? 'save'));

    if ($action === 'toggle_status') {
        if ((int) $me['id'] === (int) $person['id']) {
            $err = 'स्वतःची स्थिती बदलता येत नाही';
        } elseif (($person['role_code'] ?? '') === 'ADMIN') {
            $err = 'ADMIN स्थिती बदलता येत नाही';
        } else {
            $new = ($person['status'] ?? '') === 'active' ? 'inactive' : 'active';
            $pdo->prepare('UPDATE people SET status = ? WHERE id = ?')->execute([$new, $id]);
            header('Location: user_edit.php?id=' . $id . '&ok=1');
            exit;
        }
    } else {
        $name = trim((string) ($_POST['name'] ?? ''));
        $mobile = preg_replace('/\D+/', '', (string) ($_POST['mobile'] ?? ''));
        $gender = trim((string) ($_POST['gender'] ?? ''));
        $biz = trim((string) ($_POST['biz_code'] ?? ''));
        $address = trim((string) ($_POST['address'] ?? ''));
        $seniorId = (int) ($_POST['reporting_senior_id'] ?? 0);
        $role = trim((string) ($_POST['role_code'] ?? $person['role_code']));

        if ($name === '') {
            $err = 'नाव आवश्यक';
        } elseif (strlen($mobile) !== 10) {
            $err = 'मोबाईल ठीक 10 अंकी असावा';
        } elseif ($biz !== '' && !in_array($biz, biz_codes(), true)) {
            $err = 'अवैध व्यवसाय श्रेणी';
        } elseif ($role === 'ADMIN') {
            $err = 'ADMIN पद बदलता येत नाही';
        } elseif (!in_array($role, role_codes(), true)) {
            $err = 'अवैध पद';
        }

        if ($err === '') {
            $dup = $pdo->prepare("SELECT id FROM people WHERE mobile = ? AND id <> ? AND status = 'active' LIMIT 1");
            $dup->execute([$mobile, $id]);
            if ($dup->fetch()) {
                $err = 'हा मोबाईल दुसऱ्या active user कडे आहे';
            }
        }

        if ($err === '' && $seniorId > 0) {
            $chk = $pdo->prepare("SELECT id, role_code FROM people WHERE id = ? AND status = 'active' LIMIT 1");
            $chk->execute([$seniorId]);
            $sen = $chk->fetch();
            if (!$sen) {
                $err = 'वरिष्ठ user सापडला नाही';
            } elseif ((int) $sen['id'] === $id) {
                $err = 'स्वतःला वरिष्ठ ठेवता येत नाही';
            }
        }

        // Non-admin cannot change role of others freely beyond children set — keep role if not admin
        if ($err === '' && !$isAdmin) {
            $role = (string) $person['role_code'];
        }

        if ($err === '') {
            $pdo->prepare(
                "UPDATE people SET
                   name = ?, mobile = ?, gender = ?, biz_code = ?, address = ?,
                   reporting_senior_id = ?, role_code = ?
                 WHERE id = ?"
            )->execute([
                $name,
                $mobile,
                $gender !== '' ? $gender : null,
                $biz !== '' ? $biz : null,
                $address !== '' ? $address : null,
                $seniorId > 0 ? $seniorId : null,
                $role,
                $id,
            ]);
            header('Location: user_edit.php?id=' . $id . '&ok=1');
            exit;
        }
    }

    // refresh person after failed post values
    $person['name'] = $_POST['name'] ?? $person['name'];
    $person['mobile'] = $_POST['mobile'] ?? $person['mobile'];
    $person['gender'] = $_POST['gender'] ?? $person['gender'];
    $person['biz_code'] = $_POST['biz_code'] ?? $person['biz_code'];
    $person['address'] = $_POST['address'] ?? $person['address'];
    $person['reporting_senior_id'] = $_POST['reporting_senior_id'] ?? $person['reporting_senior_id'];
    $person['role_code'] = $_POST['role_code'] ?? $person['role_code'];
}

if (isset($_GET['ok'])) {
    $msg = 'Save झाले';
    $st->execute([$id]);
    $person = $st->fetch() ?: $person;
}

$geoDisplay = person_location_display($pdo, $person);
$pathParts = [];
foreach ($geoDisplay as $g) {
    if (($g['name'] ?? '') !== '' && $g['name'] !== '—') {
        $pathParts[] = $g['name'];
    }
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Edit — <?= e($person['name']) ?> — GaoMaja</title>
  <?php $assetBase = ''; require __DIR__ . '/includes/assets.php'; ?>
</head>
<body>
  <?php $pageTitle = 'Settings / Edit'; require __DIR__ . '/includes/topbar.php'; ?>
  <main class="wrap">
    <div class="nav">
      <a class="btn secondary" href="users.php">← Users</a>
      <a class="btn secondary" href="profile.php?id=<?= (int) $id ?>">Profile</a>
    </div>

    <div class="page-hero">
      <h1>User Edit</h1>
      <p class="muted"><?= e($person['name']) ?> · <?= e($person['role_code']) ?></p>
      <?php if ($pathParts): ?>
        <div class="geo-path" style="margin-top:10px">
          <?php foreach ($pathParts as $i => $part): ?>
            <?php if ($i > 0): ?><span class="geo-path-sep">→</span><?php endif; ?>
            <span class="geo-path-part"><?= e($part) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert err"><?= e($err) ?></div><?php endif; ?>

    <form method="post" class="cascade">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $id ?>">
      <input type="hidden" name="action" value="save">
      <div class="grid-2">
        <div class="field">
          <label for="name">पूर्ण नाव *</label>
          <input type="text" id="name" name="name" required maxlength="191"
                 value="<?= e($person['name'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="mobile">मोबाईल (10 अंक) *</label>
          <input type="tel" id="mobile" name="mobile" required maxlength="10" pattern="[0-9]{10}"
                 value="<?= e($person['mobile'] ?? '') ?>">
        </div>
        <div class="field">
          <label for="role_code">पद</label>
          <?php if ($isAdmin && ($person['role_code'] ?? '') !== 'ADMIN'): ?>
            <select id="role_code" name="role_code">
              <?php foreach ($roles as $r): ?>
                <option value="<?= e($r['code']) ?>" <?= ($person['role_code'] ?? '') === $r['code'] ? 'selected' : '' ?>>
                  <?= e($r['name_full'] ?? $r['code']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          <?php else: ?>
            <input type="text" value="<?= e($person['role_code']) ?>" disabled>
            <input type="hidden" name="role_code" value="<?= e($person['role_code']) ?>">
          <?php endif; ?>
        </div>
        <div class="field">
          <label for="biz_code">व्यवसाय श्रेणी</label>
          <select id="biz_code" name="biz_code">
            <option value="">-- नाही --</option>
            <?php foreach ($bizList as $b): ?>
              <option value="<?= e($b['code']) ?>" <?= ($person['biz_code'] ?? '') === $b['code'] ? 'selected' : '' ?>>
                <?= e($b['name_mr']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="gender">लिंग</label>
          <select id="gender" name="gender">
            <option value="">--</option>
            <option value="F" <?= ($person['gender'] ?? '') === 'F' ? 'selected' : '' ?>>स्त्री</option>
            <option value="M" <?= ($person['gender'] ?? '') === 'M' ? 'selected' : '' ?>>पुरुष</option>
          </select>
        </div>
        <div class="field">
          <label for="reporting_senior_id">Reporting Senior (वरिष्ठ)</label>
          <select id="reporting_senior_id" name="reporting_senior_id">
            <option value="0">-- निवडा --</option>
            <?php foreach ($seniors as $s): ?>
              <option value="<?= (int) $s['id'] ?>"
                <?= (int) ($person['reporting_senior_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>>
                <?= e($s['name']) ?> · <?= e($s['role_code']) ?>
                <?= !empty($s['village_name']) ? ' · ' . e($s['village_name']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
          <?php if ($parentRole): ?>
            <p class="muted" style="margin:6px 0 0;font-size:0.85rem">सुचवलेले पद: <?= e($parentRole) ?></p>
          <?php endif; ?>
        </div>
        <div class="field" style="grid-column:1/-1">
          <label for="address">पत्ता</label>
          <input type="text" id="address" name="address" maxlength="255"
                 value="<?= e($person['address'] ?? '') ?>" placeholder="घर / वस्ती / रस्ता">
        </div>
      </div>
      <button class="btn" type="submit" style="margin-top:8px">जतन करा</button>
    </form>

    <?php if ((int) $me['id'] !== (int) $id && ($person['role_code'] ?? '') !== 'ADMIN'): ?>
      <form method="post" class="cascade" style="margin-top:16px"
            onsubmit="return confirm('स्थिती बदलणार का?');">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <input type="hidden" name="action" value="toggle_status">
        <p class="muted" style="margin:0 0 10px">
          सध्या: <strong><?= e($person['status'] ?? 'active') ?></strong>
        </p>
        <button class="btn secondary" type="submit">
          <?= ($person['status'] ?? '') === 'active' ? 'Deactivate (बंद)' : 'Activate (चालू)' ?>
        </button>
      </form>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/includes/app_end.php'; ?>
</body>
</html>
