<?php
require_once __DIR__ . '/config.php';

if (isset($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];
    deleteAccountabilityForm($deleteId);
    header('Location: accountability_list.php');
    exit;
}

$forms = loadAccountabilityForms();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accountability Forms - IT Asset Monitoring Management</title>
    <style>
        :root {
            color-scheme: dark;
            --bg: #0f1a14;
            --surface: rgba(11,24,42,0.95);
            --surface-2: rgba(15,33,68,0.88);
            --text: #eef8f1;
            --muted: #a9c3b3;
            --primary: #34b35a;
            --primary-dark: #2ea44f;
            --border: rgba(120,190,140,0.16);
            --danger: #ff5f78;
            --success: #69dc8f;
            --shadow: 0 24px 70px rgba(10,35,20,0.45);
        }
        [data-theme="light"] {
            color-scheme: light;
            --bg: #F7F8F4;
            --surface: #F7F8F4;
            --surface-2: #F1F3ED;
            --text: #1f3326;
            --muted: #5f7467;
            --primary: #218838;
            --primary-dark: #176b2c;
            --border: #d8e6da;
            --danger: #c73d4d;
            --success: #328b2b;
            --shadow: 0 20px 60px rgba(33,136,56,0.12);
        }
        * { box-sizing: border-box; }
        body { margin:0; font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; background: var(--bg); color: var(--text); transition: background-color .2s ease, color .2s ease; }
        .container { max-width: 1080px; margin: 24px auto; padding: 20px; background: var(--surface); border:1px solid var(--border); border-radius:18px; box-shadow: var(--shadow); }
        h1 { margin-top:0; }
        .toolbar { display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:20px; align-items:center; }
        .toolbar-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
        .toolbar a, .ghost-btn { color: white; background: var(--primary); padding:10px 14px; border-radius:999px; text-decoration:none; border:none; cursor:pointer; font-weight:700; }
        .ghost-btn { background: rgba(255,255,255,0.08); color: var(--text); border:1px solid var(--border); }
        [data-theme="light"] .ghost-btn { background: rgba(33,136,56,0.08); }
        table { width:100%; border-collapse:collapse; margin-top:16px; }
        th, td { padding:14px 12px; border-bottom:1px solid var(--border); text-align:left; }
        th { background: var(--surface-2); }
        tr:last-child td { border-bottom:none; }
        .badge { padding:6px 10px; border-radius:999px; font-size:0.82rem; display:inline-block; }
        .badge.action { background: rgba(47,138,31,0.12); color: #1f2f10; }
        .btn { background: var(--primary); color:white; border:none; border-radius:999px; padding:8px 12px; cursor:pointer; text-decoration:none; }
        .btn { display:inline-flex; align-items:center; gap:8px; white-space:nowrap; }
        .action-buttons { display:flex; gap:8px; align-items:center; flex-wrap:nowrap; }
        .btn-danger { background: var(--danger); }
        .empty { margin-top:20px; color: var(--muted); }
        .note { color: var(--muted); margin-bottom: 12px; }
        @media (max-width: 860px) { .toolbar { flex-direction:column; align-items:flex-start; } table, thead, tbody, th, td, tr { display:block; } th { display:none; } td { padding:10px 10px 10px 45%; position: relative; } td:before { position:absolute; left:14px; top:14px; width:40%; white-space:nowrap; font-weight:700; content: attr(data-label); } }
    </style>
</head>
<body>
<div class="container">
    <div class="toolbar">
        <h1>Accountability Submissions</h1>
        <div class="toolbar-actions">
            <button type="button" class="ghost-btn" id="themeToggle">☀️ Light mode</button>
            <a href="accountability.php">New Accountability</a>
            <a href="monitoring_index.php#accountability">Back</a>
        </div>
    </div>

    <div class="note">This page lists accountability submissions only. Transmittal slips are managed in the transmittal module.</div>

    <?php if (empty($forms)): ?>
        <p class="empty">No accountability forms recorded yet.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Form Type</th>
                    <th>Employee / Position</th>
                    <th>Project / Department</th>
                    <th>Employee Name</th>
                    <th>Created</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($forms as $form): ?>
                    <tr>
                        <td data-label="ID"><?= htmlspecialchars($form['id']) ?></td>
                        <td data-label="Form Type"><?= htmlspecialchars($form['form_type']) ?></td>
                        <td data-label="Employee"><?= htmlspecialchars($form['employee_name']) ?><br><small style="color:var(--muted)"><?= htmlspecialchars((string)($form['employee_position'] ?? '')) ?></small></td>
                        <td data-label="Project / Department"><?= htmlspecialchars($form['department_project']) ?></td>
                        <td data-label="Employee Name"><?= htmlspecialchars($form['employee_signature']) ?></td>
                        <td data-label="Created"><?= htmlspecialchars($form['created_at']) ?></td>
                        <td data-label="Action">
                            <div class="action-buttons">
                                <a class="btn" href="accountability_view.php?id=<?= (int)$form['id'] ?>" target="_blank">View</a>
                                <a class="btn" href="accountability_view.php?id=<?= (int)$form['id'] ?>" onclick="window.open(this.href);return false;">Print</a>
                                <a class="btn" href="accountability.php?edit=<?= (int)$form['id'] ?>">Edit</a>
                                <a class="btn" href="accountability.php?from=<?= (int)$form['id'] ?>">Transfer</a>
                                <a class="btn btn-danger" href="?delete=<?= (int)$form['id'] ?>" onclick="return confirm('Delete this form?');">Delete</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
<script>
(function () {
    const root = document.documentElement;
    const toggle = document.getElementById('themeToggle');
    const storedTheme = localStorage.getItem('app-theme');
    const initialTheme = storedTheme || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    root.setAttribute('data-theme', initialTheme);

    const updateToggleLabel = () => {
        if (!toggle) return;
        toggle.textContent = root.getAttribute('data-theme') === 'dark' ? '☀️ Light mode' : '🌙 Dark mode';
    };

    updateToggleLabel();
    toggle?.addEventListener('click', () => {
        const nextTheme = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-theme', nextTheme);
        localStorage.setItem('app-theme', nextTheme);
        updateToggleLabel();
    });
})();
</script>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
