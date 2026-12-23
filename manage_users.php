<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ui.php';
header('Cache-Control: no-store');  // this page can display passwords
$me = auth_require(true);           // Super IT only
$pdo = get_db();
$shown = null;      // temporary password, shown once after create / reset
$revealed = null;   // current password, shown after "Show password"

/** Load an IT account (super_it or it_staff) or fail. */
function load_it_account(PDO $pdo, int $uid): array {
    $st = $pdo->prepare("SELECT id, username, email, full_name, job_title, role, active, password_enc FROM users WHERE id = ? AND role IN ('super_it','it_staff')");
    $st->execute([$uid]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if (!$u) throw new InvalidArgumentException('Account not found.');
    return $u;
}

function count_other_active_supers(PDO $pdo, int $excludeId): int {
    $st = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'super_it' AND active = 1 AND id <> ?");
    $st->execute([$excludeId]);
    return (int)$st->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            // Keep the username exactly as typed (capitals included). Login ignores case, and duplicates are checked case-insensitively.
            $username = trim((string)($_POST['username'] ?? ''));
            $full = trim((string)($_POST['full_name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $title = trim((string)($_POST['job_title'] ?? ''));
            if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) throw new InvalidArgumentException('Username: 3–40 characters, letters/numbers/._- only.');
            if ($full === '') throw new InvalidArgumentException('Full name is required.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email.');
            $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = ? OR LOWER(email) = LOWER(?)');
            $dup->execute([$username, $email]);
            if ($dup->fetch()) throw new InvalidArgumentException('That username or email is already in use.');
            $temp = generate_temp_password();
            $pdo->prepare('INSERT INTO users (username, email, password_hash, password_enc, password_changed_at, role, full_name, job_title, active, must_change_password) VALUES (?,?,?,?,NOW(),?,?,?,1,1)')
                ->execute([$username, $email, password_hash($temp, PASSWORD_BCRYPT), vault_encrypt($temp), ROLE_STAFF, mb_substr($full, 0, 120), mb_substr($title, 0, 120) ?: null]);
            $shown = ['username' => $username, 'password' => $temp, 'what' => 'New account'];
            flash('success', "IT staff account $username created.");

        } elseif ($action === 'edit') {
            $u = load_it_account($pdo, (int)($_POST['user_id'] ?? 0));
            $full = trim((string)($_POST['full_name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $title = trim((string)($_POST['job_title'] ?? ''));
            if ($full === '') throw new InvalidArgumentException('Full name is required.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email.');
            $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ?');
            $dup->execute([$email, $u['id']]);
            if ($dup->fetch()) throw new InvalidArgumentException('That email is already used by another account.');
            $pdo->prepare('UPDATE users SET full_name = ?, email = ?, job_title = ? WHERE id = ?')
                ->execute([mb_substr($full, 0, 120), $email, mb_substr($title, 0, 120) ?: null, $u['id']]);
            flash('success', "Details of {$u['username']} updated.");

        } elseif ($action === 'reveal') {
            $u = load_it_account($pdo, (int)($_POST['user_id'] ?? 0));
            $plain = vault_decrypt($u['password_enc']);
            if ($plain === null) throw new InvalidArgumentException('No stored copy for this account. Reset the password to make it viewable.');
            $revealed = ['username' => $u['username'], 'password' => $plain];

        } elseif ($action === 'reset') {
            $u = load_it_account($pdo, (int)($_POST['user_id'] ?? 0));
            $temp = generate_temp_password();
            set_user_password($pdo, (int)$u['id'], $temp, true);
            $shown = ['username' => $u['username'], 'password' => $temp, 'what' => 'Password reset'];

        } elseif ($action === 'toggle') {
            $u = load_it_account($pdo, (int)($_POST['user_id'] ?? 0));
            if ((int)$u['id'] === (int)$me['id']) throw new InvalidArgumentException('You cannot deactivate your own account.');
            $new = $u['active'] ? 0 : 1;
            if (!$new && $u['role'] === ROLE_SUPER && count_other_active_supers($pdo, (int)$u['id']) < 1) {
                throw new InvalidArgumentException('There must be at least one active Super IT.');
            }
            $pdo->prepare('UPDATE users SET active = ? WHERE id = ?')->execute([$new, $u['id']]);
            flash('success', $u['username'] . ($new ? ' has been activated.' : ' has been deactivated.'));

        } elseif ($action === 'delete') {
            $u = load_it_account($pdo, (int)($_POST['user_id'] ?? 0));
            if ((int)$u['id'] === (int)$me['id']) throw new InvalidArgumentException('You cannot delete your own account.');
            if ($u['role'] === ROLE_SUPER && (int)$u['active'] === 1 && count_other_active_supers($pdo, (int)$u['id']) < 1) {
                throw new InvalidArgumentException('There must be at least one active Super IT.');
            }
            // Tickets store the username as text, so their history is kept after the account is removed.
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$u['id']]);
            flash('success', "Account {$u['username']} deleted.");
        }
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('manage_users: ' . $e->getMessage());
        flash('error', 'The action could not be completed. Please try again.');
    }
    if ($shown === null && $revealed === null) { header('Location: manage_users.php'); exit; }
}

$users = $pdo->query("SELECT id, username, email, full_name, job_title, role, active, must_change_password,
                             (password_enc IS NOT NULL AND password_enc <> '') AS has_copy,
                             password_changed_at, created_at
                      FROM users WHERE role IN ('super_it','it_staff') ORDER BY role = 'super_it' DESC, username")
              ->fetchAll(PDO::FETCH_ASSOC);

ui_head('IT accounts', 'users');
?>
<h1>IT accounts</h1>
<small>Super IT creates, edits, and deletes IT staff accounts here. New and reset passwords are temporary and must be changed on first login.</small>

<?php if ($shown): ?>
<div class="card" style="border-color:var(--primary)">
    <h2><?= h($shown['what']) ?>: <?= h($shown['username']) ?></h2>
    <p>Temporary password (give it to the person privately):</p>
    <p style="font-size:1.5rem;font-family:Consolas,monospace;letter-spacing:.06em"><strong><?= h($shown['password']) ?></strong></p>
    <small>They will be asked to change the password on first login.</small>
</div>
<?php endif; ?>

<?php if ($revealed): ?>
<div class="card" style="border-color:var(--primary)">
    <h2>Current password: <?= h($revealed['username']) ?></h2>
    <p style="font-size:1.5rem;font-family:Consolas,monospace;letter-spacing:.06em"><strong><?= h($revealed['password']) ?></strong></p>
    <small>Shown because you are Super IT. Do not share it, and leave this page once you are done.</small>
</div>
<?php endif; ?>

<form method="post" class="card" autocomplete="off" style="margin-top:14px">
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <h2>Create IT staff account</h2>
    <div class="grid grid4">
        <div><label for="username">Username *</label><input id="username" name="username" required pattern="[A-Za-z0-9._-]{3,40}" placeholder="e.g. JDelaCruz"></div>
        <div><label for="full_name">Full name *</label><input id="full_name" name="full_name" required></div>
        <div><label for="job_title">Position</label><input id="job_title" name="job_title" placeholder="IT Support"></div>
        <div><label for="email">Email *</label><input id="email" type="email" name="email" required></div>
    </div>
    <div class="actions" style="margin-top:14px"><button class="btn" type="submit">Create account</button></div>
</form>

<div class="card">
    <h2>Accounts (<?= count($users) ?>)</h2>
    <table>
        <thead><tr><th>Username</th><th>Name / Position</th><th>Email</th><th>Role</th><th>Status</th><th>Password</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($users as $u): $isMe = (int)$u['id'] === (int)$me['id']; ?>
            <tr>
                <td data-l="Username"><strong><?= h($u['username']) ?></strong><?= $isMe ? ' <small>(you)</small>' : '' ?></td>
                <td data-l="Name"><?= h($u['full_name'] ?: '—') ?><br><small><?= h($u['job_title'] ?: '') ?></small></td>
                <td data-l="Email"><?= h($u['email']) ?></td>
                <td data-l="Role"><?= $u['role'] === ROLE_SUPER ? 'Super IT' : 'IT Staff' ?></td>
                <td data-l="Status"><?= $u['active'] ? ui_badge('Active', 'resolved') : ui_badge('Deactivated', 'closed') ?><?= $u['must_change_password'] ? '<br><small>Temporary password</small>' : '' ?></td>
                <td data-l="Password">
                    <?php if ($u['has_copy']): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reveal"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><button class="btn ghost sm">Show password</button></form>
                        <small>Changed: <?= h($u['password_changed_at'] ? substr($u['password_changed_at'], 0, 16) : '—') ?></small>
                    <?php else: ?>
                        <small>Not stored. Reset to make it viewable.</small>
                    <?php endif; ?>
                </td>
                <td data-l="Actions">
                    <div class="actions">
                        <details>
                            <summary class="btn ghost sm">Edit</summary>
                            <form method="post" style="margin-top:8px">
                                <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                <label>Full name</label><input name="full_name" required value="<?= h($u['full_name']) ?>">
                                <label>Position</label><input name="job_title" value="<?= h($u['job_title']) ?>">
                                <label>Email</label><input type="email" name="email" required value="<?= h($u['email']) ?>">
                                <small>The username cannot be changed.</small>
                                <div class="actions" style="margin-top:8px"><button class="btn sm">Save</button></div>
                            </form>
                        </details>
                        <form method="post" onsubmit="return confirm('Reset the password of <?= h($u['username']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><button class="btn ghost sm">Reset password</button></form>
                        <?php if (!$isMe): ?>
                        <form method="post" onsubmit="return confirm('<?= $u['active'] ? 'Deactivate' : 'Activate' ?> <?= h($u['username']) ?>?')"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><button class="btn sm <?= $u['active'] ? 'danger' : '' ?>"><?= $u['active'] ? 'Deactivate' : 'Activate' ?></button></form>
                        <form method="post" onsubmit="return confirm('DELETE account <?= h($u['username']) ?> permanently? Their login will be removed. Their tickets stay.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>"><button class="btn danger sm">Delete</button></form>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php ui_foot();
