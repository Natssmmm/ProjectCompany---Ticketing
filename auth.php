<?php
/**
 * auth.php -- accounts and roles for the IT Asset system.
 * Roles:  super_it  = can create and manage IT staff accounts
 *         it_staff  = regular IT staff (tickets, assets, forms)
 */
require_once __DIR__ . '/config.php';

// Set to false once every IT user has their own account, so the old login stops working
// the old shared "IT" login (hardcoded in landing_page.php).
if (!defined('LEGACY_IT_LOGIN')) define('LEGACY_IT_LOGIN', true);

// Super IT can view staff passwords. Passwords are kept as an encrypted copy (AES-256-GCM)
// next to the bcrypt hash used for login. CHANGE this key to your own long random secret
// BEFORE going live. If the key is changed later, previously stored passwords cannot be
// decrypted anymore and must be reset again.
if (!defined('PASSWORD_VAULT_KEY')) define('PASSWORD_VAULT_KEY', getenv('PASSWORD_VAULT_KEY') ?: 'CHANGE-ME-to-a-long-random-secret-key');

const ROLE_SUPER = 'super_it';
const ROLE_STAFF = 'it_staff';

function auth_has_column(PDO $pdo, string $table, string $col): bool {
    $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $st->execute([$col]);
    return (bool)$st->fetch();
}

/** Creates the Super IT account from config when it does not exist yet. Nothing is created if SUPER_IT_PASSWORD is empty. */
function seed_super_it_account(PDO $pdo): void {
    if (SUPER_IT_PASSWORD === '') return;
    $st = $pdo->prepare('SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1');
    $st->execute([SUPER_IT_USERNAME]);
    if ($st->fetchColumn()) return;
    $pdo->prepare("INSERT INTO users (username, email, password_hash, role, active, must_change_password) VALUES (?, ?, ?, 'super_it', 1, 0)")
        ->execute([SUPER_IT_USERNAME, SUPER_IT_EMAIL, password_hash(SUPER_IT_PASSWORD, PASSWORD_BCRYPT)]);
}

/** Add the new columns to the users table (runs once per request). */
function auth_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    if (DB_TYPE !== 'mysql') return;
    try {
        $pdo = get_db();
        $cols = [
            'full_name'             => "VARCHAR(120) NULL",
            'job_title'             => "VARCHAR(120) NULL",
            'active'                => "TINYINT(1) NOT NULL DEFAULT 1",
            'must_change_password'  => "TINYINT(1) NOT NULL DEFAULT 0",
            'password_enc'          => "TEXT NULL",
            'password_changed_at'   => "DATETIME NULL",
            'avatar_path'           => "VARCHAR(255) NULL",
        ];
        foreach ($cols as $name => $def) {
            if (!auth_has_column($pdo, 'users', $name)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN `$name` $def");
            }
        }
        // The old 'admin' (itadmin) becomes Super IT
        $pdo->exec("UPDATE users SET role = 'super_it' WHERE role = 'admin'");
        seed_super_it_account($pdo);
    } catch (Throwable $e) {
        error_log('auth_schema: ' . $e->getMessage());
    }
}

function auth_login(string $username, string $password): ?array {
    auth_schema();
    $st = get_db()->prepare(
        "SELECT * FROM users
          WHERE (LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?))
            AND active = 1 AND role IN ('super_it','it_staff') LIMIT 1");
    $st->execute([$username, $username]);
    $u = $st->fetch(PDO::FETCH_ASSOC);
    if ($u && password_verify($password, $u['password_hash'])) {
        return $u;
    }
    return null;
}

function auth_start_session(array $u): void {
    session_regenerate_id(true);
    $_SESSION['portal_user']  = 'IT';
    $_SESSION['portal_role']  = 'IT';
    $_SESSION['username']     = $u['username'];
    // Compatibility: index.php filters requests by created_by = user_id
    // (always 1 before). Left as-is so existing requests stay visible.
    $_SESSION['user_id']      = 1;
    $_SESSION['account_id']   = (int)$u['id'];
    $_SESSION['account_role'] = $u['role'];
}

/** @return array{id:int,username:string,name:string,role:string,legacy:bool}|null */
function auth_current(): ?array {
    if (empty($_SESSION['portal_user']) || $_SESSION['portal_user'] !== 'IT') {
        return null;
    }
    if (!empty($_SESSION['account_id'])) {
        return [
            'id'       => (int)$_SESSION['account_id'],
            'username' => (string)($_SESSION['username'] ?? ''),
            'name'     => (string)($_SESSION['account_name'] ?? $_SESSION['username'] ?? ''),
            'role'     => (string)($_SESSION['account_role'] ?? ROLE_STAFF),
            'legacy'   => false,
        ];
    }
    // Old shared "IT" login: treated as it_staff
    return ['id' => 0, 'username' => 'IT', 'name' => 'IT (shared login)', 'role' => ROLE_STAFF, 'legacy' => true];
}

function auth_is_super(?array $u = null): bool {
    $u = $u ?? auth_current();
    return $u && $u['role'] === ROLE_SUPER;
}

function logoutUser(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}

/**
 * Place at the top of every protected page.
 * - redirects to login when there is no session
 * - 403 when the page is for Super IT only
 * - takes effect immediately when the account is deactivated
 * - forces a password change while the password is temporary
 */
function auth_require(bool $superOnly = false): array {
    auth_schema();
    $u = auth_current();
    if (!$u) {
        header('Location: landing_page.php');
        exit;
    }
    if (!$u['legacy']) {
        $st = get_db()->prepare('SELECT username, full_name, role, active, must_change_password FROM users WHERE id = ?');
        $st->execute([$u['id']]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || (int)$row['active'] !== 1 || !in_array($row['role'], [ROLE_SUPER, ROLE_STAFF], true)) {
            logoutUser();
            header('Location: landing_page.php');
            exit;
        }
        $u['role'] = $row['role'];
        $u['username'] = $row['username'];
        $u['name'] = trim((string)$row['full_name']) !== '' ? $row['full_name'] : $row['username'];
        $_SESSION['account_role'] = $u['role'];
        $_SESSION['account_name'] = $u['name'];
        $u['must_change'] = (int)$row['must_change_password'] === 1;
        if ($u['must_change'] && basename($_SERVER['SCRIPT_NAME']) !== 'account_settings.php') {
            header('Location: account_settings.php?force=1');
            exit;
        }
    }
    if ($superOnly && $u['role'] !== ROLE_SUPER) {
        http_response_code(403);
        echo '<!doctype html><meta charset="utf-8"><body style="font-family:sans-serif;padding:40px"><h2>403 – This page is for Super IT only.</h2><p><a href="monitoring_index.php">Back to dashboard</a></p>';
        exit;
    }
    return $u;
}

// ---------- CSRF ----------
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}
function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES) . '">';
}
function csrf_verify(): void {
    $sent = (string)($_POST['csrf'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Invalid or expired form token. Go back and refresh the page.');
    }
}

function password_problem(string $pw): ?string {
    if (strlen($pw) < 8) return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Password must contain letters and numbers.';
    return null;
}

function generate_temp_password(int $len = 10): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out . random_int(2, 9);
}

/** Encrypt a password for the Super IT viewer (AES-256-GCM). Returns base64(iv . tag . ciphertext). */
function vault_encrypt(string $plain): string {
    $key = hash('sha256', PASSWORD_VAULT_KEY, true);
    $iv = random_bytes(12);
    $tag = '';
    $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

/** Decrypt a stored copy. Returns null when there is no copy or it cannot be decrypted. */
function vault_decrypt(?string $blob): ?string {
    if ($blob === null || $blob === '') return null;
    $raw = base64_decode($blob, true);
    if ($raw === false || strlen($raw) < 29) return null;
    $key = hash('sha256', PASSWORD_VAULT_KEY, true);
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? null : $plain;
}

/** Folder where profile pictures are stored (inside the project). */
function avatar_dir(): string {
    return __DIR__ . '/uploads/avatars';
}

/** Delete a stored profile picture. Only files inside uploads/avatars are touched. */
function avatar_delete(?string $rel): void {
    if (!$rel) return;
    $file = avatar_dir() . '/' . basename($rel);
    if (is_file($file)) @unlink($file);
}

/** Name and profile picture of the logged-in IT account (cached per request). */
function auth_profile(): array {
    static $p = null;
    if ($p !== null) return $p;
    $p = [
        'id'     => (int)($_SESSION['account_id'] ?? 0),
        'name'   => (string)($_SESSION['account_name'] ?? $_SESSION['username'] ?? 'IT'),
        'avatar' => null,
    ];
    if ($p['id'] > 0) {
        try {
            auth_schema();
            $st = get_db()->prepare('SELECT full_name, username, avatar_path FROM users WHERE id = ?');
            $st->execute([$p['id']]);
            if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $p['name'] = trim((string)$r['full_name']) !== '' ? (string)$r['full_name'] : (string)$r['username'];
                $p['avatar'] = $r['avatar_path'] ?: null;
            }
        } catch (Throwable $e) {
            error_log('auth_profile: ' . $e->getMessage());
        }
    }
    return $p;
}

/** Round profile picture, or the initials when no picture was uploaded. */
function avatar_visual(int $px = 36): string {
    $p = auth_profile();
    $style = "width:{$px}px;height:{$px}px;font-size:" . max(12, (int)round($px * 0.38)) . "px";
    if (!empty($p['avatar']) && is_file(__DIR__ . '/' . $p['avatar'])) {
        return '<img class="av-img" style="' . $style . '" src="' . htmlspecialchars($p['avatar'], ENT_QUOTES) . '" alt="">';
    }
    $initials = '';
    foreach (array_slice(preg_split('/\s+/', trim($p['name'])) ?: [], 0, 2) as $w) {
        $initials .= mb_strtoupper(mb_substr($w, 0, 1));
    }
    return '<span class="av-init" style="' . $style . '">' . htmlspecialchars($initials ?: '?') . '</span>';
}

/** Header block: picture + name. Clicking it opens Account settings. Styles are emitted once. */
function avatar_block(string $href = 'account_settings.php'): string {
    static $styled = false;
    $css = '';
    if (!$styled) {
        $styled = true;
        $css = '<style>.av-link{display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:inherit;font-weight:700;vertical-align:middle}'
             . '.av-link:hover .av-name{text-decoration:underline}'
             . '.av-img,.av-init{border-radius:50%;object-fit:cover;flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;font-weight:800;color:#fff;background:linear-gradient(135deg,#34b35a,#218838);border:2px solid rgba(52,179,90,.55)}</style>';
    }
    $p = auth_profile();
    return $css . '<a class="av-link" href="' . htmlspecialchars($href, ENT_QUOTES) . '" title="Open your account settings">'
         . avatar_visual(36) . '<span class="av-name">' . htmlspecialchars($p['name']) . '</span></a>';
}

/** Set a user's password: stores the bcrypt hash (login) and the encrypted copy (Super IT view). */
function set_user_password(PDO $pdo, int $userId, string $plain, bool $mustChange): void {
    $pdo->prepare('UPDATE users SET password_hash = ?, password_enc = ?, password_changed_at = NOW(), must_change_password = ? WHERE id = ?')
        ->execute([password_hash($plain, PASSWORD_BCRYPT), vault_encrypt($plain), $mustChange ? 1 : 0, $userId]);
}
