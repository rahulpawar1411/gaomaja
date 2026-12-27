<?php
require_once __DIR__ . '/includes/auth.php';
auth_require_login();
header('Location: ' . auth_home());
exit;
