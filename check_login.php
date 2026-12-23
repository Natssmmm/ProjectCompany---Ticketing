<?php
// TEMPORARY diagnostic. Run from command line, then DELETE this file.
// Usage: php check_login.php itadmin "Admin123!"
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

if (PHP_SAPI !== 'cli') { exit("Run from command line only.\n"); }
$u = trim($argv[1] ?? '');
$p = trim($argv[2] ?? '');

echo "Database: " . MYSQL_DATABASE . " @ " . DB_HOST . ":" . DB_PORT . "\n";
auth_schema();
$st = get_db()->prepare("SELECT id, username, role, active, must_change_password, password_hash FROM users WHERE LOWER(username) = LOWER(?)");
$st->execute([$u]);
$r = $st->fetch(PDO::FETCH_ASSOC);
if (!$r) {
    echo "No user named '$u' in the database. Check that the database name above is correct.\n";
    exit;
}
echo "User found: id={$r['id']} username={$r['username']} role={$r['role']} active={$r['active']}\n";
echo "Hash length: " . strlen($r['password_hash']) . " (dapat 60)\n";
echo "Password verify: " . (password_verify($p, $r['password_hash']) ? 'OK' : 'MALI') . "\n";
echo "auth_login(): " . (auth_login($u, $p) ? 'OK' : 'BIGO') . "\n";
