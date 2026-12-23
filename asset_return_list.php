<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
auth_require();

if (isset($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];
    $pdo = pdo();
    $stmt = $pdo->prepare('DELETE FROM asset_return_forms WHERE id = :id');
    $stmt->execute([':id' => $deleteId]);
    header('Location: asset_return_list.php');
    exit;
}

$forms = loadAssetReturnForms();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Asset Return Forms - IT Asset Monitoring Management</title>
    <style>
        :root { color-scheme: dark; --bg:#0f1a14; --surface:rgba(11,24,42,0.95); --surface-2:rgba(15,33,68,0.88); --text:#eef8f1; --muted:#a9c3b3; --primary:#34b35a; --border:rgba(120,190,140,0.16); --danger:#ff5f78; --shadow:0 24px 70px rgba(10,35,20,0.45); }
        [data-theme="light"] { color-scheme: light; --bg:#F7F8F4; --surface:#F7F8F4; --surface-2:#F1F3ED; --text:#1f3326; --muted:#5f7467; --primary:#218838; --border:#d8e6da; --danger:#c73d4d; --shadow:0 20px 60px rgba(33,136,56,0.12); }
        * { box-sizing:border-box; }
        body { margin:0; font-family:"Segoe UI",Tahoma,Geneva,Verdana,sans-serif; background:var(--bg); color:var(--text); }
        .container { max-width:1180px; margin:24px auto; padding:20px; background:var(--surface); border:1px solid var(--border); border-radius:18px; box-shadow:var(--shadow); }
        .toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:20px; }
        .toolbar a, .ghost-btn, .btn { color:white; background:var(--primary); padding:10px 14px; border-radius:999px; text-decoration:none; border:none; cursor:pointer; font-weight:700; }
        .ghost-btn { background:rgba(255,255,255,0.08); color:var(--text); border:1px solid var(--border); }
        [data-theme="light"] .ghost-btn { background:rgba(33,136,56,0.08); }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:12px; border-bottom:1px solid var(--border); text-align:left; }
        th { background:var(--surface-2); }
        .actions { display:flex; gap:8px; flex-wrap:wrap; }
        .btn-danger { background:var(--danger); }
        .empty { color:var(--muted); margin-top:16px; }
    </style>
</head>
<body>
<div class="container">
    <?php if (!empty($_GET['saved'])): ?><div class="msg-ok" style="background:rgba(52,211,153,.14);border:1px solid rgba(52,211,153,.5);padding:12px 14px;border-radius:12px;margin-bottom:14px;">Asset return form #<?= (int)$_GET['saved'] ?> saved.</div><?php endif; ?>
    <div class="toolbar">
        <h1>Asset Return Submissions</h1>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <button type="button" class="ghost-btn" id="themeToggle">☀️ Light mode</button>
            <a href="asset_return_form.php" class="btn">+ New asset return</a><a href="index.php#asset-return">Back</a>
        </div>
    </div>
    <?php if (empty($forms)): ?>
        <p class="empty">No asset return forms recorded yet.</p>
    <?php else: ?>
        <table>
            <thead><tr><th>ID</th><th>Employee</th><th>Item</th><th>Company</th><th>Date Returned</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($forms as $form): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($form['id'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($form['employee_name'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($form['item_description'] ?? '')) ?><?php $__n = count(json_decode((string)($form['items'] ?? ''), true) ?: []); if ($__n > 1): ?> <small>(+<?= $__n - 1 ?> more)</small><?php endif; ?></td>
                        <td><?= htmlspecialchars((string)($form['company'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($form['return_date'] ?? '')) ?></td>
                        <td><div class="actions"><a class="btn" href="asset_return_view.php?id=<?= (int)$form['id'] ?>" target="_blank">View</a><a class="btn" href="asset_return_view.php?id=<?= (int)$form['id'] ?>" onclick="window.open(this.href);return false;">Print</a><a class="btn" href="asset_return_form.php?id=<?= (int)$form['id'] ?>">Edit</a><a class="btn btn-danger" href="?delete=<?= (int)$form['id'] ?>" onclick="return confirm('Delete this asset return form?');">Delete</a></div></td>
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
