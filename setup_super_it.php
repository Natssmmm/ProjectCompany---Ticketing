<?php
// TEMPORARY setup page. Creates or resets a Super IT account from the browser.
// Only accessible while logged in with the shared IT login.
// DELETE this file after use.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';

if (empty($_SESSION['portal_user']) || $_SESSION['portal_user'] !== 'IT') {
    echo '<p style="font-family:sans-serif">Log in first at the <a href="landing_page.php">landing page</a> using IT / ItDEPT2026@! before opening this page.</p>';
    exit;
}

$msg = '';
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $email    = trim((string)($_POST['email'] ?? ''));
    if ($email === '') $email = $username . '@company.com';

    if ($username === '' || strlen($password) < 8) {
        $msg = 'Username and password are required (at least 8 characters).';
    } else {
        try {
            auth_schema();
            $pdo = get_db();
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $st = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1');
            $st->execute([$username]);
            $id = $st->fetchColumn();
            if ($id) {
                $pdo->prepare("UPDATE users SET password_hash = ?, role = 'super_it', active = 1, must_change_password = 0 WHERE id = ?")
                    ->execute([$hash, $id]);
                $msg = "Reset '$username' as Super IT. You can log in now.";
            } else {
                $pdo->prepare("INSERT INTO users (username, email, password_hash, role, active, must_change_password) VALUES (?, ?, ?, 'super_it', 1, 0)")
                    ->execute([$username, $email, $hash]);
                $msg = "Super IT account '$username' created. You can log in now.";
            }
            $ok = true;
        } catch (Throwable $e) {
            error_log('setup_super_it: ' . $e->getMessage());
            $msg = 'Not saved: ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Setup Super IT</title>
<style>
  body { font-family: Inter, Segoe UI, sans-serif; background:#0f1a14; color:#eef8f1; margin:0; padding:24px; }
  .card { max-width:460px; margin:40px auto; background:#0b182a; border:1px solid rgba(120,190,140,.2); border-radius:14px; padding:24px; }
  h1 { font-size:1.3rem; margin:0 0 14px; }
  label { display:block; margin:12px 0 4px; font-weight:600; }
  input { width:100%; padding:11px 12px; border-radius:10px; border:1px solid rgba(120,190,140,.25); background:#0f2144; color:#eef8f1; }
  button { margin-top:18px; width:100%; padding:12px; border:none; border-radius:999px; background:#34b35a; color:#020617; font-weight:800; cursor:pointer; }
  .msg { padding:12px; border-radius:10px; margin-bottom:12px; background:rgba(105,220,143,.12); color:#69dc8f; }
  .err { background:rgba(255,95,120,.12); color:#ffb4c4; }
  small { color:#a9c3b3; }
</style>
</head>
<body>
<div class="card">
  <h1>Create / reset Super IT account</h1>
  <?php if ($msg): ?><div class="msg<?= $ok ? '' : ' err' ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="username">Username</label>
    <input id="username" name="username" required value="superit">
    <label for="password">Password (at least 8 characters)</label>
    <input id="password" name="password" type="text" required minlength="8" value="MySuperPass1!">
    <label for="email">Email (optional)</label>
    <input id="email" name="email" placeholder="superit@company.com">
    <button type="submit">Save</button>
  </form>
  <p><small>After creating it, log out and log in via "IT Staff / Super IT Login" with the new account. Delete setup_super_it.php afterwards.</small></p>
</div>
</body>
</html>
