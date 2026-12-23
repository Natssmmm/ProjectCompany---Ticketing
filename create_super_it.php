<?php
// TEMPORARY CLI tool. Creates or resets a Super IT account. Delete after use.
// Usage: php create_super_it.php <username> "<password>" [email]
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

if (PHP_SAPI !== 'cli') { exit("Run from command line only.\n"); }
$username = trim($argv[1] ?? '');
$password = (string)($argv[2] ?? '');
$email    = trim($argv[3] ?? ($username . '@company.com'));
if ($username === '' || strlen($password) < 8) {
    exit("Usage: php create_super_it.php <username> \"<password, at least 8 chars>\" [email]\n");
}

auth_schema();
$pdo = get_db();
$hash = password_hash($password, PASSWORD_BCRYPT);
$st = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1');
$st->execute([$username]);
$id = $st->fetchColumn();

if ($id) {
    $pdo->prepare("UPDATE users SET password_hash = ?, role = 'super_it', active = 1, must_change_password = 0 WHERE id = ?")
        ->execute([$hash, $id]);
    echo "Reset '$username' as super_it (id $id).\n";
} else {
    $pdo->prepare("INSERT INTO users (username, email, password_hash, role, active, must_change_password) VALUES (?, ?, ?, 'super_it', 1, 0)")
        ->execute([$username, $email, $hash]);
    echo "Super IT account '$username' created.\n";
}
echo "Test login: " . (auth_login($username, $password) ? 'OK' : 'BIGO') . "\n";
