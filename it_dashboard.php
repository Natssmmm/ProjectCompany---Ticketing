<?php
require_once 'config.php';

if (empty($_SESSION['portal_user']) || $_SESSION['portal_user'] !== 'IT') {
    header('Location: landing_page.php');
    exit;
}

require_once __DIR__ . '/auth.php';
$me = auth_require();
$username = $me['name'] ?: ($_SESSION['username'] ?? 'IT');
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>IT Portal Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet" />
    <style>
        :root {
            color-scheme: dark;
            --bg: #07111f;
            --panel: rgba(9, 25, 48, 0.92);
            --panel-2: rgba(16, 39, 70, 0.9);
            --text: #f4f8ff;
            --muted: #8ca8c7;
            --accent: #34b35a;
            --accent-2: #6d8cff;
            --border: rgba(52, 179, 90, 0.16);
        }
        [data-theme="light"] {
            color-scheme: light;
            --bg: #f6fbf7;
            --panel: rgba(255, 255, 255, 0.96);
            --panel-2: #f2f8f3;
            --text: #1f3326;
            --muted: #4a6785;
            --accent: #218838;
            --accent-2: #3b5bdb;
            --border: rgba(33, 136, 56, 0.22);
        }
        [data-theme="light"] body { background: linear-gradient(135deg, #f6fbf7 0%, #e2f0fc 100%); }
        [data-theme="light"] .card { box-shadow: 0 20px 60px rgba(33, 136, 56, 0.12); }
        [data-theme="light"] .option:hover { border-color: rgba(33, 136, 56, 0.5); }
        [data-theme="light"] .option { background: #ffffff; }
        [data-theme="light"] .badge { background: rgba(33, 136, 56, 0.12); color: #0b5394; }
        .theme-toggle-fixed {
            position: fixed; top: 14px; right: 14px; z-index: 10;
            padding: 9px 16px; border-radius: 999px; cursor: pointer;
            border: 1px solid var(--border); background: var(--panel-2); color: var(--text);
            font-weight: 700; font-size: 0.88rem; font-family: inherit;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Inter', 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #040917 0%, #07111f 100%);
            color: var(--text);
            display: grid;
            place-items: center;
            padding: 32px;
        }
        .card {
            width: min(900px, 100%);
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 28px;
            padding: 36px;
            box-shadow: 0 28px 90px rgba(0, 0, 0, 0.3);
        }
        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-transform: uppercase;
            letter-spacing: 0.24em;
            font-weight: 700;
            font-size: 0.78rem;
            color: var(--accent);
            margin-bottom: 16px;
        }
        .eyebrow::before {
            content: '';
            width: 28px;
            height: 1px;
            background: var(--accent);
        }
        h1 { margin: 0 0 10px; font-size: 2.4rem; }
        p { margin: 0; color: var(--muted); line-height: 1.7; }
        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-top: 28px;
        }
        .option {
            display: block;
            padding: 24px;
            border-radius: 22px;
            border: 1px solid var(--border);
            background: linear-gradient(135deg, var(--panel-2), rgba(5, 17, 32, 0.95));
            text-decoration: none;
            color: inherit;
            transition: transform 0.2s ease, border-color 0.2s ease;
        }
        .option:hover { transform: translateY(-2px); border-color: rgba(52, 179, 90, 0.4); }
        .option strong { display: block; font-size: 1.05rem; margin-bottom: 8px; }
        .option span { color: var(--muted); font-size: 0.95rem; line-height: 1.65; }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(52, 179, 90, 0.12);
            color: var(--accent);
            font-size: 0.8rem;
            font-weight: 700;
            margin-top: 16px;
        }
        @media (max-width: 720px) {
            .grid { grid-template-columns: 1fr; }
            body { padding: 20px; }
            .card { padding: 24px; }
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="eyebrow">Unified IT Access</div>
        <div style="margin-bottom:12px"><?= avatar_block() ?></div>
        <h1>Welcome back, <?= htmlspecialchars($username) ?></h1>
        <p>Select the workspace you want to open. The IT request portal handles incoming requests, while the monitoring workspace keeps the asset inventory and accountability records synchronized.</p>

        <div class="grid">
            <a class="option" href="index.php">
                <strong>Open IT Asset Request Portal</strong>
                <span>Manage request workflow, approvals, processed requests, and accountability entries for the IT team.</span>
                <div class="badge">IT Requests</div>
            </a>
            <a class="option" href="monitoring_index.php">
                <strong>Open IT Asset Monitoring Management</strong>
                <span>View and manage the shared asset inventory, accountability records, and monitoring dashboard.</span>
                <div class="badge">Asset Monitoring</div>
            </a>
            <a class="option" href="tickets.php">
                <strong>Maintenance Tickets</strong>
                <span>Log complaints, assign IT staff, and track repairs until resolved.</span>
                <div class="badge">Tickets</div>
            </a>
            <a class="option" href="account_settings.php">
                <strong>Account Settings</strong>
                <span>Update your profile and change your password.</span>
                <div class="badge">Account</div>
            </a>
            <?php if (auth_is_super($me)): ?>
            <a class="option" href="manage_users.php">
                <strong>IT Accounts</strong>
                <span>Create and manage accounts for IT staff (Super IT only).</span>
                <div class="badge">Super IT</div>
            </a>
            <?php endif; ?>
            <a class="option" href="logout.php">
                <strong>Sign out</strong>
                <span>End your session on this computer.</span>
                <div class="badge">Logout</div>
            </a>
        </div>
    </div>
    <button id="themeToggle" type="button" class="theme-toggle-fixed">🌙 Dark</button>
    <script>
    (function () {
        var root = document.documentElement;
        var btn = document.getElementById('themeToggle');
        var saved = null;
        try { saved = localStorage.getItem('app-theme'); } catch (e) {}
        function apply(theme) {
            root.setAttribute('data-theme', theme);
            btn.textContent = theme === 'dark' ? '☀️ Light' : '🌙 Dark';
        }
        apply(saved === 'light' ? 'light' : 'dark');
        btn.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            apply(next);
            try { localStorage.setItem('app-theme', next); } catch (e) {}
        });
    })();
    </script>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
