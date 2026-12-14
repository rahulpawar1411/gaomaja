<?php
/**
 * Active = LOCAL WAMP (C:\wamp64).
 * Live cPanel pe deploy karte time LOCAL comment karke LIVE uncomment karo.
 */
return [
    // ===== LOCAL WAMP (active) =====
    'host'    => '127.0.0.1',
    'port'    => '3306',
    'name'    => 'gaomaja',
    'user'    => 'root',
    'pass'    => '',
    'charset' => 'utf8mb4',
    'debug'   => false,
    // Only set true temporarily to run install.php, then set false again.
    'allow_install' => false,

    // Default admin (mobile + password). Seeded into task_users on first run.
    'admin_name'   => 'Admin',
    'admin_mobile' => '9999999999',
    'admin_pass'   => 'admin123',

    // ===== LIVE cPanel (deploy) =====
    // 'host'    => 'localhost',
    // 'port'    => '3306',
    // 'name'    => 'gaonmajha_tasksmanager',
    // 'user'    => 'gaonmajha_YOURUSER',
    // 'pass'    => 'YOUR_DB_PASSWORD',
    // 'charset' => 'utf8mb4',
    // 'debug'   => false,
    // 'allow_install' => false,
];
// restore_assets.php chalate hi .js.txt → .js ban jata hai, phir translator dikhega.