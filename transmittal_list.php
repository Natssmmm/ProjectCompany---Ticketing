<?php
require_once __DIR__ . '/config.php';

if (isset($_GET['delete'])) {
    deleteTransmittalSlip((int)$_GET['delete']);
    header('Location: transmittal_list.php');
    exit;
}

$slips = loadTransmittalSlips();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transmittal Slips - IT Asset Monitoring Management</title>
    <style>
        :root { color-scheme: dark; --bg:#0f1a14; --surface:rgba(11,24,42,0.95); --surface-2:rgba(15,33,68,0.88); --text:#eef8f1; --muted:#a9c3b3; --primary:#34b35a; --border:rgba(120,190,140,0.16); --danger:#ff5f78; --shadow:0 24px 70px rgba(10,35,20,0.45); }
        [data-theme="light"] { color-scheme: light; --bg:#F7F8F4; --surface:#F7F8F4; --surface-2:#F1F3ED; --text:#1f3326; --muted:#5f7467; --primary:#218838; --border:#d8e6da; --danger:#c73d4d; --shadow:0 20px 60px rgba(33,136,56,0.12); }
        * { box-sizing:border-box; }
        body { margin:0; font-family:"Segoe UI",Tahoma,Geneva,Verdana,sans-serif; background:var(--bg); color:var(--text); }
        .container { max-width:1140px; margin:24px auto; padding:20px; background:var(--surface); border:1px solid var(--border); border-radius:18px; box-shadow:var(--shadow); }
        .toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:20px; }
        .toolbar a, .ghost-btn, .btn { color:white; background:var(--primary); padding:10px 14px; border-radius:999px; text-decoration:none; border:none; cursor:pointer; font-weight:700; }
        .ghost-btn { background:rgba(255,255,255,0.08); color:var(--text); border:1px solid var(--border); }
        [data-theme="light"] .ghost-btn { background:rgba(33,136,56,0.08); }
        table { width:100%; border-collapse:collapse; } th, td { padding:12px; border-bottom:1px solid var(--border); text-align:left; } th { background:var(--surface-2); }
        .actions { display:flex; gap:8px; flex-wrap:wrap; }
        .btn-danger { background:var(--danger); }
        .empty { color:var(--muted); margin-top:16px; }
    </style>
    <script>
    document.addEventListener('click', function (event) {
        const link = event.target.closest('a');
        if (!link) return;
        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('http://') || href.startsWith('https://') || href.startsWith('mailto:') || href.startsWith('#')) {
            return;
        }
        if (href.includes('javascript:')) return;
        sessionStorage.setItem('app_nav_next', '1');
    }, true);
    </script>
</head>
<body>
<div class="container">
    <div class="toolbar">
        <h1>Transmittal Slip Submissions</h1>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <button type="button" class="ghost-btn" id="themeToggle">☀️ Light mode</button>
            <a href="transmittal.php">New Form</a>
            <a href="monitoring_index.php#transmittal" onclick="event.preventDefault(); window.location.href='monitoring_index.php#transmittal';">Back</a>
        </div>
    </div>
    <?php if (empty($slips)): ?>
        <p class="empty">No transmittal slips recorded yet.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>ID</th><th>Transmittal No.</th><th>Company</th><th>Subject</th><th>Date Sent</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($slips as $slip): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($slip['id'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['transmittal_no'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['company'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['subject'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['date_sent'] ?? '')) ?></td>
                        <td><div class="actions"><a class="btn" href="transmittal_view.php?id=<?= (int)$slip['id'] ?>" target="_blank">View</a><a class="btn" href="transmittal_view.php?id=<?= (int)$slip['id'] ?>" onclick="window.open(this.href);return false;">Print</a><a class="btn" href="transmittal.php?edit=<?= (int)$slip['id'] ?>">Edit</a><a class="btn btn-danger" href="?delete=<?= (int)$slip['id'] ?>" onclick="return confirm('Delete this transmittal slip?');">Delete</a></div></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<script>
(function(){
    const root=document.documentElement; const toggle=document.getElementById('themeToggle'); const storedTheme=localStorage.getItem('app-theme'); const initialTheme=storedTheme || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); root.setAttribute('data-theme', initialTheme); const updateToggle=()=>{ toggle.textContent = root.getAttribute('data-theme') === 'dark' ? '☀️ Light mode' : '🌙 Dark mode'; }; updateToggle(); toggle?.addEventListener('click', ()=>{ const next=root.getAttribute('data-theme')==='dark'?'light':'dark'; root.setAttribute('data-theme', next); localStorage.setItem('app-theme', next); updateToggle(); }); })();
</script>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
