<?php
require_once __DIR__ . '/../app/config.php';
if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "Activez l’extension pdo_sqlite dans PHP.\n"); exit(1); }
$pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
echo "Base SQLite initialisée : " . DB_PATH . PHP_EOL;
