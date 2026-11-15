<?php
/**
 * Site root `/` → Login (guest) or Dashboard (logged in).
 * Location page: location.php
 */
require_once __DIR__ . '/includes/auth.php';
auth_start();
if (auth_user()) {
    header('Location: dashboard.php');
    exit;
}
header('Location: login.php');
exit;
