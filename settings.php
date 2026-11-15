<?php
require_once __DIR__ . '/includes/auth.php';
$me = auth_require();
ensure_people_schema(db());

// Prefer edit form; fall back to profile if blocked
$id = (int) $me['id'];
if (can_manage_person($me, $me)) {
    header('Location: user_edit.php?id=' . $id);
    exit;
}
header('Location: profile.php?id=' . $id);
exit;
