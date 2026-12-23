<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ui.php';
$me = auth_require();
$force = !empty($me['must_change']);

function ensure_admin_audit_table(PDO $pdo): void {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS admin_audit_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            actor_user_id INT NULL,
            actor_username VARCHAR(120) NULL,
            action VARCHAR(80) NOT NULL,
            target_user_id INT NULL,
            target_username VARCHAR(120) NULL,
            details TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS admin_audit_log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                actor_user_id INTEGER NULL,
                actor_username TEXT NULL,
                action TEXT NOT NULL,
                target_user_id INTEGER NULL,
                target_username TEXT NULL,
                details TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )");
        } catch (Throwable $e2) { /* ignore */ }
    }
}

function audit_admin_action(PDO $pdo, array $actor, string $action, $targetId, $targetUsername, string $details): void {
    try {
        ensure_admin_audit_table($pdo);
        $st = $pdo->prepare('INSERT INTO admin_audit_log (actor_user_id, actor_username, action, target_user_id, target_username, details) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute([
            (int)($actor['id'] ?? 0) ?: null,
            (string)($actor['username'] ?? ''),
            $action,
            $targetId ? (int)$targetId : null,
            $targetUsername !== null ? (string)$targetUsername : null,
            mb_substr($details, 0, 1000),
        ]);
    } catch (Throwable $e) { error_log('audit_admin_action: ' . $e->getMessage()); }
}

function count_active_super_admins(PDO $pdo, ?int $excludeId = null): int {
    $sql = "SELECT COUNT(*) FROM users WHERE role = 'super_it' AND active = 1";
    $params = [];
    if ($excludeId) { $sql .= " AND id <> ?"; $params[] = $excludeId; }
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn();
}

if (!$me['legacy'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $pdo = get_db();
    ensure_admin_audit_table($pdo);
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'profile' && !$force) {
            $full = trim((string)($_POST['full_name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $title = trim((string)($_POST['job_title'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            if ($full === '') throw new InvalidArgumentException('Full name is required.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Invalid email.');
            if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) throw new InvalidArgumentException('Username must be 3-40 characters and use only letters, numbers, dot, underscore, or dash.');

            // Prevent duplicates (case-insensitive), excluding current user.
            $dup = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ? LIMIT 1');
            $dup->execute([$email, $me['id']]);
            if ($dup->fetch()) throw new InvalidArgumentException('That email is already used by another account.');
            $dupU = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id <> ? LIMIT 1');
            $dupU->execute([$username, $me['id']]);
            if ($dupU->fetch()) throw new InvalidArgumentException('That username is already used by another account.');

            $upd = $pdo->prepare('UPDATE users SET username = ?, full_name = ?, email = ?, job_title = ? WHERE id = ?');
            $upd->execute([$username, mb_substr($full, 0, 120), $email, mb_substr($title, 0, 120) ?: null, $me['id']]);

            // Verify the save actually persisted (guards against silent failure / wrong DB state).
            $check = $pdo->prepare('SELECT username, full_name, email, job_title FROM users WHERE id = ? LIMIT 1');
            $check->execute([$me['id']]);
            $saved = $check->fetch(PDO::FETCH_ASSOC);
            if (!$saved || (string)$saved['username'] !== $username) {
                throw new RuntimeException('Profile was not saved to the database. Please try again.');
            }

            $_SESSION['username'] = (string)$saved['username'];
            $_SESSION['account_name'] = (string)$saved['full_name'];
            // Keep session auth shape consistent for any code reading these keys.
            $_SESSION['user']['username'] = (string)$saved['username'];
            $_SESSION['user']['name'] = (string)$saved['full_name'];

            audit_admin_action($pdo, $me, 'profile_update', $me['id'], $username, 'Updated own profile/username.');
            flash('success', 'Profile saved.');
        } elseif ($action === 'password') {
            $cur = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            $conf = (string)($_POST['confirm_password'] ?? '');
            $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $st->execute([$me['id']]);
            if (!password_verify($cur, (string)$st->fetchColumn())) throw new InvalidArgumentException('The current password is incorrect.');
            if ($new !== $conf) throw new InvalidArgumentException('The new passwords do not match.');
            if ($new === $cur) throw new InvalidArgumentException('The new password must be different from the old one.');
            if ($p = password_problem($new)) throw new InvalidArgumentException($p);
            set_user_password($pdo, (int)$me['id'], $new, false);
            session_regenerate_id(true);
            flash('success', 'Password changed.');
            if ($force) { header('Location: it_dashboard.php'); exit; }
        } elseif ($action === 'avatar' && !$force) {
            $f = $_FILES['avatar'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Please choose an image file (up to 2 MB).');
            }
            if ($f['size'] > 2 * 1024 * 1024) throw new InvalidArgumentException('The image must be 2 MB or smaller.');
            $info = @getimagesize($f['tmp_name']);
            $ext = match ($info[2] ?? 0) {
                IMAGETYPE_JPEG => 'jpg',
                IMAGETYPE_PNG  => 'png',
                IMAGETYPE_GIF  => 'gif',
                IMAGETYPE_WEBP => 'webp',
                default        => null,
            };
            if ($ext === null) throw new InvalidArgumentException('Only JPG, PNG, GIF, or WEBP images are allowed.');
            if (!is_dir(avatar_dir())) mkdir(avatar_dir(), 0755, true);
            $fileName = 'u' . (int)$me['id'] . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], avatar_dir() . '/' . $fileName)) {
                throw new RuntimeException('Upload failed.');
            }
            $old = $pdo->prepare('SELECT avatar_path FROM users WHERE id = ?');
            $old->execute([$me['id']]);
            avatar_delete((string)$old->fetchColumn());
            $pdo->prepare('UPDATE users SET avatar_path = ? WHERE id = ?')
                ->execute(['uploads/avatars/' . $fileName, $me['id']]);
            flash('success', 'Profile picture updated.');
        } elseif ($action === 'remove_avatar' && !$force) {
            $old = $pdo->prepare('SELECT avatar_path FROM users WHERE id = ?');
            $old->execute([$me['id']]);
            avatar_delete((string)$old->fetchColumn());
            $pdo->prepare('UPDATE users SET avatar_path = NULL WHERE id = ?')->execute([$me['id']]);
            flash('success', 'Profile picture removed.');
        } elseif (in_array($action, ['super_promote','super_demote','super_deactivate','super_reactivate','super_replace'], true)) {
            // Super IT account management (backend-enforced)
            if (($me['role'] ?? '') !== ROLE_SUPER) throw new InvalidArgumentException('Only Super IT can manage Super IT accounts.');
            if ($force) throw new InvalidArgumentException('Change your temporary password before managing accounts.');

            $targetId = (int)($_POST['target_user_id'] ?? 0);
            $target = null;
            if ($targetId > 0) {
                $st = $pdo->prepare("SELECT id, username, full_name, email, role, active FROM users WHERE id = ? LIMIT 1");
                $st->execute([$targetId]);
                $target = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if ($action === 'super_promote') {
                if (!$target) throw new InvalidArgumentException('Selected account was not found.');
                if (($target['role'] ?? '') === ROLE_SUPER) throw new InvalidArgumentException('That account is already Super IT.');
                if ((int)$target['active'] !== 1) throw new InvalidArgumentException('Only active IT staff accounts can be promoted.');
                $pdo->prepare("UPDATE users SET role = 'super_it' WHERE id = ?")->execute([$targetId]);
                audit_admin_action($pdo, $me, 'super_promote', $targetId, $target['username'] ?? null, 'Promoted IT staff to Super IT.');
                flash('success', 'Account promoted to Super IT.');
            } elseif ($action === 'super_demote') {
                if (!$target) throw new InvalidArgumentException('Selected account was not found.');
                if (($target['role'] ?? '') !== ROLE_SUPER) throw new InvalidArgumentException('Selected account is not a Super IT account.');
                if ((int)$target['id'] === (int)$me['id']) throw new InvalidArgumentException('You cannot demote your own Super IT account.');
                if ((int)$target['active'] === 1 && count_active_super_admins($pdo, $targetId) < 1) {
                    throw new InvalidArgumentException('Cannot demote the last active Super IT account.');
                }
                $pdo->prepare("UPDATE users SET role = 'it_staff' WHERE id = ?")->execute([$targetId]);
                audit_admin_action($pdo, $me, 'super_demote', $targetId, $target['username'] ?? null, 'Demoted Super IT to IT staff (account retained for records).');
                flash('success', 'Super IT account changed to IT Staff (account retained).');
            } elseif ($action === 'super_deactivate') {
                if (!$target) throw new InvalidArgumentException('Selected account was not found.');
                if (($target['role'] ?? '') !== ROLE_SUPER) throw new InvalidArgumentException('Selected account is not a Super IT account.');
                if ((int)$target['id'] === (int)$me['id']) throw new InvalidArgumentException('You cannot deactivate your own Super IT account.');
                if ((int)$target['active'] === 1 && count_active_super_admins($pdo, $targetId) < 1) {
                    throw new InvalidArgumentException('Cannot deactivate the last active Super IT account.');
                }
                $pdo->prepare("UPDATE users SET active = 0 WHERE id = ?")->execute([$targetId]);
                audit_admin_action($pdo, $me, 'super_deactivate', $targetId, $target['username'] ?? null, 'Deactivated Super IT account (records preserved).');
                flash('success', 'Super IT account deactivated. Historical records were preserved.');
            } elseif ($action === 'super_reactivate') {
                if (!$target) throw new InvalidArgumentException('Selected account was not found.');
                if (($target['role'] ?? '') !== ROLE_SUPER) throw new InvalidArgumentException('Selected account is not a Super IT account.');
                $pdo->prepare("UPDATE users SET active = 1 WHERE id = ?")->execute([$targetId]);
                audit_admin_action($pdo, $me, 'super_reactivate', $targetId, $target['username'] ?? null, 'Reactivated Super IT account.');
                flash('success', 'Super IT account reactivated.');
            } elseif ($action === 'super_replace') {
                // Replace an outgoing Super IT: promote/confirm replacement and deactivate outgoing account.
                $replacementId = (int)($_POST['replacement_user_id'] ?? 0);
                if ($targetId <= 0 || $replacementId <= 0) throw new InvalidArgumentException('Select both the outgoing Super IT and the replacement account.');
                if ($targetId === $replacementId) throw new InvalidArgumentException('Outgoing and replacement accounts must be different.');
                if (!$target) throw new InvalidArgumentException('Outgoing Super IT account was not found.');
                if (($target['role'] ?? '') !== ROLE_SUPER) throw new InvalidArgumentException('The outgoing account must be a Super IT account.');
                $st = $pdo->prepare("SELECT id, username, full_name, role, active FROM users WHERE id = ? LIMIT 1");
                $st->execute([$replacementId]);
                $replacement = $st->fetch(PDO::FETCH_ASSOC) ?: null;
                if (!$replacement) throw new InvalidArgumentException('Replacement account was not found.');
                if ((int)$replacement['active'] !== 1) throw new InvalidArgumentException('Replacement account must be active.');
                if ((int)$target['id'] === (int)$me['id']) throw new InvalidArgumentException('You cannot replace/deactivate your own Super IT account from this action.');
                $pdo->beginTransaction();
                try {
                    $pdo->prepare("UPDATE users SET role = 'super_it', active = 1 WHERE id = ?")->execute([$replacementId]);
                    // Re-check: after deactivating outgoing, there must still be another active super.
                    if ((int)$target['active'] === 1 && count_active_super_admins($pdo, $targetId) < 1) {
                        throw new InvalidArgumentException('Cannot complete replacement: this would leave no active Super IT.');
                    }
                    $pdo->prepare("UPDATE users SET active = 0 WHERE id = ?")->execute([$targetId]);
                    $pdo->commit();
                } catch (Throwable $inner) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $inner;
                }
                audit_admin_action($pdo, $me, 'super_replace', $targetId, $target['username'] ?? null, 'Replaced by user ID ' . $replacementId . ' (' . ($replacement['username'] ?? '') . '). Outgoing Super IT deactivated; replacement promoted to Super IT.');
                flash('success', 'Super IT replacement completed. The outgoing account was deactivated and the replacement is now Super IT.');
            }
        }
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('account_settings: ' . $e->getMessage());
        flash('error', 'Not saved. Please try again.');
    }
    header('Location: account_settings.php' . ($force ? '?force=1' : ''));
    exit;
}

$row = null;
if (!$me['legacy']) {
    $st = get_db()->prepare('SELECT username, email, full_name, job_title, role, created_at, avatar_path FROM users WHERE id = ?');
    $st->execute([$me['id']]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
}

$GLOBALS['ui_hide_logout'] = true;
ui_head('Account settings', 'account');
?>
<h1>Account settings</h1>
<?php if ($me['legacy']): ?>
    <div class="card">
        <p>You are logged in with the <strong>shared “IT” login</strong>, so there is no personal profile or password to change here.</p>
        <p class="muted">Ask Super IT to create your own account in <em>IT accounts</em>, then log in with that.</p>
    </div>
<?php else: ?>
    <?php if ($force): ?><div class="msg err">Your password is still temporary. Change it before continuing.</div><?php endif; ?>
    <div class="card" style="margin-bottom:14px">
        <h2>Profile picture</h2>
        <div style="display:flex;gap:18px;align-items:center;flex-wrap:wrap">
            <?php $hasAvatar = !empty($row['avatar_path']) && is_file(__DIR__ . '/' . $row['avatar_path']); ?>
            <?php if ($hasAvatar): ?>
                <a href="#" id="avatarZoom" title="Click to view the full picture" style="display:inline-block;border-radius:50%"><?= avatar_visual(96) ?></a>
            <?php else: ?>
                <?= avatar_visual(96) ?>
            <?php endif; ?>
            <div style="flex:1;min-width:220px">
                <form method="post" enctype="multipart/form-data" autocomplete="off">
                    <?= csrf_field() ?><input type="hidden" name="action" value="avatar">
                    <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif" required <?= $force ? 'disabled' : '' ?>>
                    <small>JPG, PNG, GIF, or WEBP. Up to 2 MB.</small>
                    <div class="actions" style="margin-top:10px"><button class="btn" type="submit" <?= $force ? 'disabled' : '' ?>>Upload picture</button></div>
                </form>
                <?php if ($hasAvatar): ?>
                <form method="post" style="margin-top:10px" onsubmit="return confirm('Remove your profile picture?')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="remove_avatar">
                    <button class="btn ghost sm" type="submit" <?= $force ? 'disabled' : '' ?>>Remove picture</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($hasAvatar): ?>
    <div id="avatarViewer" style="display:none;position:fixed;inset:0;background:rgba(2,8,20,.85);z-index:60;align-items:center;justify-content:center;padding:20px;cursor:zoom-out">
        <img src="<?= h($row['avatar_path']) ?>" alt="Profile picture" style="max-width:90vw;max-height:90vh;border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.5)">
    </div>
    <script>
    (function () {
        var zoom = document.getElementById('avatarZoom');
        var viewer = document.getElementById('avatarViewer');
        if (!zoom || !viewer) return;
        function open(e) { e.preventDefault(); viewer.style.display = 'flex'; }
        function close() { viewer.style.display = 'none'; }
        zoom.addEventListener('click', open);
        viewer.addEventListener('click', close);
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    })();
    </script>
    <?php endif; ?>
    <div class="grid">
        <form method="post" class="card" id="profileForm">
            <?= csrf_field() ?><input type="hidden" name="action" value="profile">
            <h2>Profile</h2>
            <div class="grid">
                <div class="full">
                    <label for="username">Username</label>
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                        <input id="username" name="username" required minlength="3" maxlength="40" pattern="[A-Za-z0-9._-]{3,40}" value="<?= h($row['username']) ?>" readonly <?= $force ? 'disabled' : '' ?> style="flex:1;min-width:180px" autocomplete="username" spellcheck="false">
                        <button type="button" class="btn ghost sm" id="editUsernameBtn" <?= $force ? 'disabled' : '' ?>>Edit</button>
                        <button type="button" class="btn ghost sm" id="cancelUsernameBtn" style="display:none">Cancel</button>
                    </div>
                    <small id="usernameHint" class="muted">Click Edit to change your username.</small>
                </div>
                <div class="full"><label>Role</label><input value="<?= $row['role'] === ROLE_SUPER ? 'Super IT' : 'IT Staff' ?>" disabled></div>
                <div class="full"><label for="full_name">Full name</label><input id="full_name" name="full_name" required value="<?= h($row['full_name']) ?>" <?= $force ? 'disabled' : '' ?>></div>
                <div class="full"><label for="job_title">Position</label><input id="job_title" name="job_title" value="<?= h($row['job_title']) ?>" <?= $force ? 'disabled' : '' ?>></div>
                <div class="full"><label for="email">Email</label><input id="email" type="email" name="email" required value="<?= h($row['email']) ?>" <?= $force ? 'disabled' : '' ?>></div>
            </div>
            <div class="actions" style="margin-top:14px">
                <button class="btn" type="submit" <?= $force ? 'disabled' : '' ?>>Save profile</button>
            </div>
        </form>

        <form method="post" class="card" autocomplete="off">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <h2>Change password</h2>
            <div class="grid">
                <div class="full"><label for="cp">Current password</label><input id="cp" type="password" name="current_password" required autocomplete="current-password"></div>
                <div class="full"><label for="np">New password</label><input id="np" type="password" name="new_password" required minlength="8" autocomplete="new-password"><small>At least 8 characters, with letters and numbers.</small></div>
                <div class="full"><label for="cf">Repeat new password</label><input id="cf" type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
                <div class="full"><label style="display:flex;align-items:center;gap:8px;font-weight:400;cursor:pointer"><input type="checkbox" id="showPwFields" style="width:auto;margin:0"> Show passwords</label></div>
            </div>
            <script>
                (function () {
                    const box = document.getElementById('showPwFields');
                    if (!box) return;
                    box.addEventListener('change', function () {
                        ['cp', 'np', 'cf'].forEach(function (id) {
                            const el = document.getElementById(id);
                            if (el) el.type = box.checked ? 'text' : 'password';
                        });
                    });
                })();
            </script>
            <div class="actions" style="margin-top:14px"><button class="btn" type="submit">Change password</button></div>
        </form>
    </div>
    <small>Account created on <?= h(substr($row['created_at'], 0, 10)) ?>.</small>

    <?php if (($me['role'] ?? '') === ROLE_SUPER): ?>
    <?php
        $superUsers = [];
        $itStaffUsers = [];
        $auditRows = [];
        try {
            $mgmtPdo = $pdo ?? get_db(); // reuse existing connection; ensure defined outside POST scope
            ensure_admin_audit_table($mgmtPdo);
            $superUsers = $mgmtPdo->query("SELECT id, username, full_name, email, job_title, role, active, created_at FROM users WHERE role = 'super_it' ORDER BY active DESC, full_name, username")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $itStaffUsers = $mgmtPdo->query("SELECT id, username, full_name, email, job_title, role, active FROM users WHERE role = 'it_staff' AND active = 1 ORDER BY full_name, username")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $auditRows = $mgmtPdo->query("SELECT actor_username, action, target_username, details, created_at FROM admin_audit_log ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            error_log('account_settings super-it management load: ' . $e->getMessage());
            // Fail gracefully (no raw warning); lists remain empty.
        }
        $activeSuperCount = 0;
        foreach ($superUsers as $su) { if ((int)$su['active'] === 1) $activeSuperCount++; }
    ?>
    <div class="card" style="margin-top:18px">
        <h2>Super IT Account Management</h2>
        <p class="muted" style="margin-top:0">Manage Super IT administrator accounts. Actions are permission-checked on the server, logged, and historical records are preserved.</p>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">
            <span class="badge b-open">Active Super IT: <?= (int)$activeSuperCount ?></span>
            <span class="badge b-low">Total Super IT: <?= count($superUsers) ?></span>
        </div>

        <div style="overflow:auto">
            <table>
                <thead><tr><th>Username</th><th>Name / Position</th><th>Email</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($superUsers as $su): $isSelf = (int)$su['id'] === (int)$me['id']; $isActive = (int)$su['active'] === 1; ?>
                    <tr>
                        <td data-l="Username"><strong><?= h($su['username']) ?></strong><?= $isSelf ? ' <small>(you)</small>' : '' ?></td>
                        <td data-l="Name"><?= h($su['full_name'] ?: '—') ?><br><small><?= h($su['job_title'] ?: '') ?></small></td>
                        <td data-l="Email"><?= h($su['email']) ?></td>
                        <td data-l="Status"><?= $isActive ? ui_badge('Active', 'resolved') : ui_badge('Deactivated', 'closed') ?></td>
                        <td data-l="Actions">
                            <div class="actions">
                                <?php if (!$isSelf): ?>
                                    <?php if ($isActive): ?>
                                        <form method="post" onsubmit="return confirm('Deactivate Super IT account <?= h($su['username']) ?>? This will disable access but keep records.')">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="super_deactivate"><input type="hidden" name="target_user_id" value="<?= (int)$su['id'] ?>">
                                            <button class="btn sm danger" type="submit" <?= ($activeSuperCount <= 1) ? 'disabled title="Cannot deactivate the last active Super IT"' : '' ?>>Deactivate</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" onsubmit="return confirm('Reactivate Super IT account <?= h($su['username']) ?>?')">
                                            <?= csrf_field() ?><input type="hidden" name="action" value="super_reactivate"><input type="hidden" name="target_user_id" value="<?= (int)$su['id'] ?>">
                                            <button class="btn sm" type="submit">Reactivate</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" onsubmit="return confirm('Change <?= h($su['username']) ?> from Super IT to IT Staff? This keeps the account and records.')">
                                        <?= csrf_field() ?><input type="hidden" name="action" value="super_demote"><input type="hidden" name="target_user_id" value="<?= (int)$su['id'] ?>">
                                        <button class="btn sm ghost" type="submit" <?= ($isActive && $activeSuperCount <= 1) ? 'disabled title="Cannot demote the last active Super IT"' : '' ?>>Remove Super IT role</button>
                                    </form>
                                <?php else: ?>
                                    <small class="muted">Current account</small>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="grid" style="margin-top:16px">
            <form method="post" class="card" style="margin:0" onsubmit="return confirm('Replace the selected Super IT? The outgoing account will be deactivated and the replacement will become Super IT.')">
                <?= csrf_field() ?><input type="hidden" name="action" value="super_replace">
                <h3 style="margin-top:0">Replace Super IT (Resignation / Handover)</h3>
                <div class="grid">
                    <div class="full">
                        <label for="outgoing_super">Outgoing Super IT account</label>
                        <select id="outgoing_super" name="target_user_id" required>
                            <option value="">Select outgoing Super IT</option>
                            <?php foreach ($superUsers as $su): if ((int)$su['id'] === (int)$me['id']) continue; ?>
                                <option value="<?= (int)$su['id'] ?>"><?= h($su['username']) ?><?= $su['full_name'] ? ' - ' . h($su['full_name']) : '' ?><?= ((int)$su['active']===1?' (active)':' (inactive)') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="full">
                        <label for="replacement_super">Replacement account (active IT staff)</label>
                        <select id="replacement_super" name="replacement_user_id" required>
                            <option value="">Select replacement IT staff</option>
                            <?php foreach ($itStaffUsers as $u): ?>
                                <option value="<?= (int)$u['id'] ?>"><?= h($u['username']) ?><?= $u['full_name'] ? ' - ' . h($u['full_name']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small>The replacement account will be promoted to Super IT and activated. The outgoing account will be deactivated (not deleted) to preserve history.</small>
                    </div>
                </div>
                <div class="actions" style="margin-top:12px"><button class="btn" type="submit">Replace Super IT</button></div>
            </form>

            <form method="post" class="card" style="margin:0" onsubmit="return confirm('Promote the selected IT staff account to Super IT? This grants administrative permissions.')">
                <?= csrf_field() ?><input type="hidden" name="action" value="super_promote">
                <h3 style="margin-top:0">Add / Promote Super IT</h3>
                <div class="grid">
                    <div class="full">
                        <label for="promote_user">Active IT staff account</label>
                        <select id="promote_user" name="target_user_id" required>
                            <option value="">Select IT staff account</option>
                            <?php foreach ($itStaffUsers as $u): ?>
                                <option value="<?= (int)$u['id'] ?>"><?= h($u['username']) ?><?= $u['full_name'] ? ' - ' . h($u['full_name']) : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small>Only existing IT staff accounts can be promoted here. To create a brand new account first, use IT Accounts.</small>
                    </div>
                </div>
                <div class="actions" style="margin-top:12px"><button class="btn" type="submit">Promote to Super IT</button></div>
            </form>
        </div>

        <details style="margin-top:14px">
            <summary class="btn ghost sm">View recent admin audit log</summary>
            <div style="overflow:auto;margin-top:10px">
                <table>
                    <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Target</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php if (empty($auditRows)): ?>
                        <tr><td colspan="5" class="muted">No audit entries yet.</td></tr>
                    <?php else: foreach ($auditRows as $ar): ?>
                        <tr>
                            <td data-l="When"><?= h(substr((string)$ar['created_at'], 0, 19)) ?></td>
                            <td data-l="Actor"><?= h($ar['actor_username'] ?? '') ?></td>
                            <td data-l="Action"><?= h($ar['action'] ?? '') ?></td>
                            <td data-l="Target"><?= h($ar['target_username'] ?? '') ?></td>
                            <td data-l="Details"><?= h($ar['details'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <p class="muted" style="margin-top:12px;margin-bottom:0"><small>Security note: regular IT staff cannot access these actions (server-side role checks). Super IT role is managed only here / IT Accounts, not by the “Checked By” dropdown.</small></p>
    </div>
    <?php endif; ?>

    <script>
    (function(){
        const btn = document.getElementById('editUsernameBtn');
        const cancel = document.getElementById('cancelUsernameBtn');
        const input = document.getElementById('username');
        const form = document.getElementById('profileForm');
        const hint = document.getElementById('usernameHint');
        if (!btn || !cancel || !input || !form) return;
        const original = input.value;
        let submitting = false;

        function setHint(msg, isError) {
            if (!hint) return;
            hint.textContent = msg;
            hint.style.color = isError ? '#b91c1c' : '';
        }

        btn.addEventListener('click', function(){
            if (submitting) return;
            input.readOnly = false;
            input.focus();
            input.select();
            btn.style.display = 'none';
            cancel.style.display = 'inline-block';
            setHint('3-40 characters. Letters, numbers, dot, underscore, or dash.', false);
        });
        cancel.addEventListener('click', function(){
            if (submitting) return;
            input.value = original;
            input.readOnly = true;
            input.setCustomValidity('');
            cancel.style.display = 'none';
            btn.style.display = 'inline-block';
            setHint('Click Edit to change your username.', false);
        });

        // Do not nag while typing; clear stale custom validity as user edits.
        input.addEventListener('input', function(){
            input.setCustomValidity('');
            if (!input.readOnly) {
                const val = input.value.trim();
                if (val.length > 0 && val.length < 3) setHint('Username must be at least 3 characters.', false);
                else setHint('3-40 characters. Letters, numbers, dot, underscore, or dash.', false);
            }
        });

        form.addEventListener('submit', function(e){
            if (submitting) { e.preventDefault(); return; }
            input.setCustomValidity('');

            // Trim spaces before validation/save. (Read-only means unchanged username.)
            if (!input.readOnly) input.value = input.value.trim();
            const val = input.value;

            // Validate only when appropriate (on submit / actual save attempt).
            if (!val) {
                input.setCustomValidity('Username is required.');
                setHint('Username is required.', true);
                input.reportValidity();
                e.preventDefault();
                return;
            }
            if (val.length < 3) {
                input.setCustomValidity('Username must be at least 3 characters.');
                setHint('Username must be at least 3 characters.', true);
                input.reportValidity();
                e.preventDefault();
                return;
            }
            if (!/^[A-Za-z0-9._-]{3,40}$/.test(val)) {
                input.setCustomValidity('Username must be 3-40 characters and use only letters, numbers, dot, underscore, or dash.');
                setHint('Use only letters, numbers, dot, underscore, or dash (3-40 chars).', true);
                input.reportValidity();
                e.preventDefault();
                return;
            }

            // Only confirm when username actually changed.
            if (!input.readOnly && val !== original) {
                if (!confirm('Save new username "' + val + '"? This will update how you log in/display across the system.')) {
                    e.preventDefault();
                    return;
                }
            } else {
                // No username change; keep it read-only and let profile save proceed normally.
                input.readOnly = true;
            }

            submitting = true;
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) { submitBtn.disabled = true; submitBtn.textContent = 'Saving...'; }
            btn.disabled = true;
            cancel.disabled = true;
        });
    })();
    </script>
<?php endif; ?>
<div style="margin-top:18px"><a class="btn ghost" href="logout.php">Logout</a></div>
<?php ui_foot();
