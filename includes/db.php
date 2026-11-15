<?php

require_once __DIR__ . '/boot.php';
app_boot_errors();

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = app_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'] ?? '127.0.0.1',
        $cfg['port'] ?? '3306',
        $cfg['name'] ?? 'gaomaja',
        $cfg['charset'] ?? 'utf8mb4'
    );

    $pdo = new PDO($dsn, (string) ($cfg['user'] ?? ''), (string) ($cfg['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ]);

    return $pdo;
}

function levels(): array
{
    static $levels = null;
    if ($levels === null) {
        $levels = require __DIR__ . '/levels.php';
    }
    return $levels;
}

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
