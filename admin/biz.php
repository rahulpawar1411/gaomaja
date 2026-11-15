<?php
require_once __DIR__ . '/../includes/admin_guard.php';
require_once __DIR__ . '/../includes/biz.php';

$pdo = db();
ensure_biz_schema($pdo);
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $action = $_POST['action'] ?? 'add';
    if ($action === 'add') {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', trim((string) ($_POST['code'] ?? ''))));
        $nameMr = trim((string) ($_POST['name_mr'] ?? ''));
        $nameEn = trim((string) ($_POST['name_en'] ?? ''));
        if ($code === '' || $nameMr === '') {
            $err = 'कोड आणि मराठी नाव आवश्यक';
        } else {
            try {
                $pdo->prepare(
                    "INSERT INTO biz_master (code, name_mr, name_en, sort_order, status)
                     VALUES (?, ?, ?, ?, 'active')
                     ON DUPLICATE KEY UPDATE
                       name_mr = VALUES(name_mr),
                       name_en = VALUES(name_en),
                       status = 'active'"
                )->execute([
                    $code,
                    $nameMr,
                    $nameEn !== '' ? $nameEn : null,
                    (int) ($_POST['sort_order'] ?? 100),
                ]);
                $msg = 'व्यवसाय श्रेणी save झाली: ' . $code;
            } catch (Throwable $ex) {
                $err = $ex->getMessage();
            }
        }
    }
    if ($action === 'toggle') {
        $code = trim((string) ($_POST['code'] ?? ''));
        $st = trim((string) ($_POST['status'] ?? 'active'));
        $new = $st === 'active' ? 'inactive' : 'active';
        $pdo->prepare('UPDATE biz_master SET status = ? WHERE code = ?')->execute([$new, $code]);
        $msg = $code . ' → ' . $new;
    }
}

$rows = $pdo->query('SELECT * FROM biz_master ORDER BY sort_order, code')->fetchAll();
?>
<!DOCTYPE html>
<html lang="mr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>व्यवसाय श्रेणी Master — GaoMaja</title>
  <?php $assetBase = '../'; require __DIR__ . '/../includes/assets.php'; ?>
</head>
<body>
  <?php $base = '../'; require __DIR__ . '/../includes/topbar.php'; ?>
  <main class="wrap wrap-wide">
    <header class="admin-hero">
      <div>
        <p class="admin-eyebrow">Master</p>
        <h1>व्यवसाय श्रेणी</h1>
        <p class="muted" style="margin:0">पद नाही — शेळी / कुक्कुट / दुग्ध / शॉपी इथे जोडा किंवा बंद करा. User form वर dropdown मध्ये येईल.</p>
      </div>
    </header>
    <div class="nav">
      <a class="btn secondary" href="index.php">← Admin</a>
    </div>

    <?php if ($msg): ?><div class="alert ok"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert err"><?= e($err) ?></div><?php endif; ?>

    <h2 style="font-size:1.1rem;margin:0 0 10px">नवीन / अपडेट</h2>
    <form method="post" class="cascade" style="margin-bottom:20px">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="grid-2">
        <div class="field">
          <label for="code">कोड *</label>
          <input id="code" name="code" required maxlength="32" placeholder="GOAT">
        </div>
        <div class="field">
          <label for="sort_order">क्रम</label>
          <input id="sort_order" name="sort_order" type="number" value="100">
        </div>
        <div class="field">
          <label for="name_mr">मराठी नाव *</label>
          <input id="name_mr" name="name_mr" required maxlength="191" placeholder="शेळीपालन">
        </div>
        <div class="field">
          <label for="name_en">English</label>
          <input id="name_en" name="name_en" maxlength="191" placeholder="Goat">
        </div>
      </div>
      <button class="btn" type="submit" style="margin-top:12px">Save</button>
    </form>

    <table class="table">
      <thead>
        <tr>
          <th>कोड</th>
          <th>मराठी</th>
          <th>English</th>
          <th>क्रम</th>
          <th>स्थिती</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><code><?= e($r['code']) ?></code></td>
            <td><?= e($r['name_mr']) ?></td>
            <td><?= e($r['name_en'] ?? '') ?></td>
            <td><?= (int) $r['sort_order'] ?></td>
            <td><?= e($r['status']) ?></td>
            <td>
              <form method="post" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="code" value="<?= e($r['code']) ?>">
                <input type="hidden" name="status" value="<?= e($r['status']) ?>">
                <button class="btn secondary" type="submit" style="padding:6px 10px;font-size:0.85rem">
                  <?= $r['status'] === 'active' ? 'बंद' : 'चालू' ?>
                </button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </main>
  <?php require __DIR__ . '/../includes/app_end.php'; ?>
</body>
</html>
