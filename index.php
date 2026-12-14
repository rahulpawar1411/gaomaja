<?php
/** Site root → home by auth role. */
require_once __DIR__ . '/includes/auth.php';
header('Location: ' . auth_home_url());
exit;
