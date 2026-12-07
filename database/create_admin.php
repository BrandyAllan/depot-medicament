<?php
require_once __DIR__ . '/../app/config.php';
if ($argc < 4) { fwrite(STDERR, "Usage : php database/create_admin.php \"Nom complet\" email@example.com \"MotDePasseFort\"\n"); exit(1); }
$pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$st = $pdo->prepare("INSERT INTO users(full_name,email,password_hash,role) VALUES(?,?,?,'administrateur')");
$st->execute([$argv[1], $argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
echo "Compte administrateur créé pour " . $argv[2] . PHP_EOL;
