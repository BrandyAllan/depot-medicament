<?php
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/repositories/UserRepository.php';
if ($argc < 4) { fwrite(STDERR, "Usage : php database/create_admin.php \"Nom complet\" email@example.com \"MotDePasseFort\"\n"); exit(1); }
$pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys=ON');
$st = $pdo->prepare("INSERT INTO users(full_name,email,password_hash,role) VALUES(?,?,?,'administrateur')");
$st->execute([$argv[1], $argv[2], password_hash($argv[3], PASSWORD_DEFAULT)]);
$userId = (int) $pdo->lastInsertId();
$token = bin2hex(random_bytes(32));
$repository = new app\repositories\UserRepository($pdo);
$repository->createEmailVerification(
    $userId,
    $argv[2],
    'register',
    hash('sha256', $token),
    gmdate('Y-m-d H:i:s', time() + 3600)
);
$url = rtrim(APP_BASE_URL, '/') . '/verifier-e-mail?token=' . rawurlencode($token);
error_log('[SIMULATION E-MAIL VERIFICATION] Destinataire: ' . $argv[2] . ' | Lien: ' . $url);
echo "Compte administrateur créé pour " . $argv[2] . PHP_EOL;
