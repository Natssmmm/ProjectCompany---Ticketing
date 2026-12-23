<?php
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT ASSET MONITORING MANAGEMENT</title>
    <style>
        :root {
            color-scheme: dark;
            --bg: #0f1a14;
            --surface: rgba(11, 24, 42, 0.95);
            --surface-2: rgba(15, 33, 68, 0.88);
            --text: #eef8f1;
            --muted: #a9c3b3;
            --accent: #34b35a;
            --accent-strong: #2ea44f;
            --border: rgba(120, 190, 140, 0.16);
            --shadow: 0 40px 120px rgba(10, 35, 20, 0.45);
        }
        [data-theme="light"] {
            color-scheme: light;
            --bg: #F7F8F4;
            --surface: #F7F8F4;
            --surface-2: #F1F3ED;
            --text: #1f3326;
            --muted: #5f7467;
            --accent: #218838;
            --accent-strong: #176b2c;
            --border: rgba(33, 136, 56, 0.16);
            --shadow: 0 20px 60px rgba(33, 136, 56, 0.12);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: radial-gradient(circle at top, rgba(52,179,90,0.20), transparent 28%), radial-gradient(circle at 20% 20%, rgba(15,125,255,0.22), transparent 24%), linear-gradient(180deg, #041426 0%, #020613 100%);
            color: var(--text);
            transition: background-color .2s ease, color .2s ease;
        }
        [data-theme="light"] body {
            background: linear-gradient(180deg, #f6fbf7 0%, #f2f8f3 100%);
        }
        a { color: inherit; text-decoration: none; }
        .app-shell { display: grid; grid-template-columns: 280px 1fr; min-height: 100vh; gap: 24px; padding: 24px; max-width: 1320px; margin: 0 auto; }
        .sidebar {
            background: linear-gradient(180deg, rgba(14,54,104,0.98), rgba(5,24,58,0.96));
            border: 1px solid rgba(52,179,90,0.16);
            border-radius: 32px;
            padding: 24px;
            backdrop-filter: blur(18px);
            min-height: calc(100vh - 48px);
        }
        [data-theme="light"] .sidebar {
            background: linear-gradient(180deg, #eaf6ee 0%, #dcefe1 100%);
            border-color: rgba(33,136,56,0.16);
            color: #1f3326;
        }
        .brand { display:flex; align-items:center; gap:14px; margin-bottom: 28px; }
        .brand-logo { width:72px; height:72px; border-radius:24px; padding:12px; background: rgba(0,255,255,0.08); border:1px solid rgba(52,179,90,0.18); display:grid; place-items:center; }
        .brand-logo img { width:100%; height:100%; object-fit:contain; }
        .brand-text { display:flex; flex-direction:column; line-height:1.05; }
        .brand-text .title { font-size:0.95rem; letter-spacing:0.16em; text-transform:uppercase; font-weight:800; color:#d9f3ff; }
        .brand-text .subtitle { font-size:0.82rem; color: var(--muted); margin-top:4px; }
        .nav-list { display:flex; flex-direction:column; gap:10px; margin-top: 18px; }
        .nav-item { padding:14px 16px; border-radius:999px; border:1px solid rgba(52,179,90,0.16); background: rgba(17, 55, 110, 0.68); transition: transform .18s ease, background .18s ease; display:flex; align-items:center; gap:10px; }
        .nav-item:hover, .nav-item.active { background: rgba(52,179,90,0.26); color: var(--text); transform: translateY(-1px); }
        .main { display:grid; gap:24px; }
        .topbar { display:flex; justify-content:space-between; align-items:flex-start; gap:20px; flex-wrap:wrap; }
        .topbar h1 { margin:0; font-size:2rem; line-height:1.05; max-width: 760px; }
        .topbar small { color: var(--muted); display:block; margin-top:8px; }
        .topbar-actions { display:flex; flex-wrap:wrap; gap:12px; align-items:center; }
        .btn, .ghost-btn, .danger-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:14px 22px; border-radius:999px; font-weight:700; cursor:pointer; border:1px solid transparent; transition: transform .18s ease, box-shadow .18s ease; }
        .btn { background: linear-gradient(135deg, rgba(52,179,90,0.95), rgba(21,134,255,0.96)); color:#020617; box-shadow: 0 20px 50px rgba(28, 213, 255, 0.25); }
        .ghost-btn { background: rgba(14, 66, 132, 0.7); color: var(--text); border-color: rgba(52,179,90,0.16); }
        .danger-btn { background: rgba(255, 55, 100, 0.14); color: #ffb3c2; border-color: rgba(255, 55, 100, 0.2); }
        .btn:hover, .ghost-btn:hover, .danger-btn:hover { transform: translateY(-1px); }
        .hero { display:grid; grid-template-columns: 1.2fr 0.8fr; gap:22px; padding:26px; border-radius:32px; background: linear-gradient(180deg, rgba(16,75,160,0.96), rgba(10,35,82,0.95)); border:1px solid rgba(52,179,90,0.16); box-shadow: var(--shadow); }
        .hero h2 { margin:0 0 12px; font-size:2rem; line-height:1.05; }
        .hero p { margin:0; color: var(--muted); max-width: 620px; }
        .hero-stats { display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap:14px; margin-top:20px; }
        .mini-card { padding:18px 16px; border-radius:24px; background: rgba(8, 42, 86, 0.72); border:1px solid rgba(52,179,90,0.12); box-shadow: inset 0 0 0 1px rgba(52,179,90,0.06); }
        .mini-card strong { display:block; font-size:1.55rem; margin-bottom:8px; }
        .mini-card span { color: var(--muted); font-size:0.95rem; line-height:1.6; }
        .grid { display:grid; gap:18px; }
        .stats-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .card { padding:22px; border-radius:28px; background: rgba(18,45,88,0.88); border:1px solid rgba(52,179,90,0.12); box-shadow: var(--shadow); backdrop-filter: blur(16px); }
        [data-theme="light"] .card {
            background: var(--surface);
            border-color: rgba(33,136,56,0.14);
            color: #1f3326;
        }
        [data-theme="light"] .hero { background: linear-gradient(145deg, var(--surface) 0%, #edf7ef 100%); border-color: rgba(33,136,56,0.18); color: #1f3326; }
        [data-theme="light"] .mini-card, [data-theme="light"] .list-item { background: #f6fbf7; border-color: rgba(33,136,56,0.14); color: #1f3326; }
        [data-theme="light"] .mini-card strong { color: #176b2c; }
        [data-theme="light"] .btn { background: linear-gradient(135deg, #218838, #176b2c); color: #ffffff; box-shadow: 0 12px 28px rgba(33,136,56,0.18); }
        [data-theme="light"] .nav-item.active { box-shadow: inset 4px 0 #f4c542; }
        [data-theme="light"] .eyebrow { color: #9a7200; }
        [data-theme="light"] .nav-item {
            color: #1f3326;
            background: rgba(255,255,255,0.72);
            border-color: rgba(33,136,56,0.14);
        }
        [data-theme="light"] .nav-item:hover,
        [data-theme="light"] .nav-item.active {
            background: rgba(33,136,56,0.14);
            color: #1f3326;
        }
        [data-theme="light"] .ghost-btn,
        [data-theme="light"] .btn {
            color: #ffffff;
        }
        [data-theme="light"] .ghost-btn {
            background: var(--surface-2);
            color: #1f3326;
            border-color: rgba(33,136,56,0.16);
        }
        [data-theme="light"] table {
            background: var(--surface);
            border-color: rgba(33,136,56,0.14);
        }
        [data-theme="light"] th,
        [data-theme="light"] td {
            color: #1f3326;
            border-bottom-color: rgba(33,136,56,0.12);
        }
        [data-theme="light"] thead th {
            background: var(--surface-2);
            color: #218838;
        }
        .metric { display:flex; justify-content:space-between; align-items:center; gap:12px; }
        .metric .value { font-size:1.9rem; font-weight:800; }
        .metric .label { color:var(--muted); font-size:0.95rem; }
        .metric .icon { width:44px; height:44px; border-radius:16px; display:grid; place-items:center; background: rgba(52,179,90,0.14); }
        .dashboard-grid { grid-template-columns: 1.4fr 0.85fr; }
        .chart-card .bars { display:flex; align-items:flex-end; gap:14px; min-height:220px; margin-top:18px; }
        .bar { flex:1; background: linear-gradient(180deg, rgba(52,179,90,0.9), rgba(52,179,90,0.2)); border-radius: 14px 14px 0 0; position: relative; min-height: 30px; }
        .bar span { position:absolute; bottom:-26px; left:50%; transform:translateX(-50%); font-size:0.82rem; color: var(--muted); white-space:nowrap; }
        .table-wrap { overflow:auto; border-radius:24px; }
        table { width:100%; border-collapse:collapse; background: rgba(10, 28, 62, 0.85); }
        th, td { text-align:left; padding:14px 12px; border-bottom:1px solid rgba(52,179,90,0.10); font-size:0.95rem; }
        th { color: var(--muted); font-weight:700; }
        .badge { padding:8px 12px; border-radius:999px; font-size:0.8rem; display:inline-block; font-weight:700; }
        .badge.active { background: rgba(22,163,74,0.15); color: #8ce59c; }
        .badge.damaged { background: rgba(220,38,38,0.12); color: #ff9fa8; }
        .badge.inactive { background: rgba(245,158,11,0.15); color: #fdd27a; }
        .badge.in-repair { background: rgba(59,130,246,0.16); color: #bcdcff; }
        .badge.retired { background: rgba(107,114,128,0.15); color: #d1d5db; }
        .inline-form { display:grid; gap:12px; grid-template-columns: repeat(3, minmax(0, 1fr)); margin-top:16px; }
        .inline-form input, .inline-form select, .inline-form textarea { width:100%; padding:12px 14px; border:1px solid rgba(52,179,90,0.12); border-radius:16px; background: rgba(11, 32, 69, 0.78); color: var(--text); }
        [data-theme="light"] .inline-form input, [data-theme="light"] .inline-form select, [data-theme="light"] .inline-form textarea {
            background: var(--surface-2);
            border-color: rgba(33,136,56,0.16);
        }
        .inline-form textarea { grid-column: span 3; min-height: 100px; resize: vertical; }
        .section-title { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:16px; }
        .section-title h3 { margin:0; font-size:1.1rem; letter-spacing:0.01em; }
        .muted { color:var(--muted); }
        .list { display:flex; flex-direction:column; gap:12px; }
        .list-item { display:flex; justify-content:space-between; align-items:center; padding:14px 16px; background: rgba(10, 30, 68, 0.84); border-radius:18px; border:1px solid rgba(52,179,90,0.10); }
        .two-col { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .footer-note { color: var(--muted); font-size:0.92rem; margin-top:12px; }
        @media (max-width: 1100px) {
            .app-shell { grid-template-columns: 1fr; }
            .stats-grid, .dashboard-grid, .two-col { grid-template-columns: 1fr; }
            .hero { grid-template-columns: 1fr; }
        }
    </style>
    <link rel="stylesheet" href="corporate-theme.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <?php $logoFile = file_exists(__DIR__ . '/images/BCP_transparent.png') ? 'images/BCP_transparent.png' : 'images/BCP.png'; ?>
            <div class="brand-logo"><img src="<?= $logoFile ?>" alt="IT Asset Monitoring Management logo"></div>
            <div class="brand-text">
                <div class="title">IT ASSET MONITORING MANAGEMENT</div>
                <div class="subtitle">Next-gen IT asset control</div>
            </div>
        </div>
        <nav class="nav-list">
            <a class="nav-item active" href="#dashboard">ðŸ“Š Dashboard</a>
            <a class="nav-item" href="#assets">ðŸ–¥ï¸ Assets</a>
            <a class="nav-item" href="#maintenance">ðŸ› ï¸ Maintenance</a>
            <a class="nav-item" href="#reports">ðŸ“ˆ Reports</a>
            <a class="nav-item" href="accountability_list.php">ðŸ“ Accountability Forms</a>
        </nav>
        <div class="card" style="margin-top:18px; background:rgba(10,30,68,0.9); border:1px solid rgba(52,179,90,0.18); color:white;">
            <div style="font-weight:700; margin-bottom:6px;">Security Status</div>
            <div class="muted" style="color:#f7f9e2;">Admin-only access Â· Local-host deployment Â· Protected configuration</div>
        </div>
    </aside>
    <main class="main">
        <div class="topbar">
            <div>
                <h1>IT Equipment Monitoring System</h1>
                <small>Centralized visibility for hardware, maintenance, inventory, and assignments.</small>
            </div>
            <div class="topbar-actions">
                <button class="ghost-btn" id="themeToggle">ðŸŒ™ Dark mode</button>
                <a class="ghost-btn" href="accountability.php">ðŸ“ Accountability Form</a>
                <a class="btn" href="?export=csv">â¬‡ï¸ Export CSV</a>
            </div>
        </div>

        <section class="hero" id="dashboard">
            <div>
                <div class="eyebrow">Dashboard overview</div>
                <h2>Keep every workstation, server, and device under control.</h2>
                <p>Monitor asset health, warranty status, maintenance cycles, and accountability insights in a single polished view.</p>
                <div class="hero-stats">
                    <div class="mini-card"><strong><?= $stats['total'] ?></strong><span>Total equipment</span></div>
                    <div class="mini-card"><strong><?= $stats['active'] ?></strong><span>Active equipment</span></div>
                    <div class="mini-card"><strong><?= $stats['damaged'] ?></strong><span>Damaged assets</span></div>
                </div>
            </div>
            <div class="card">
                <div class="section-title" style="margin-bottom:14px;">
                    <div>
                        <h3>Live Operations</h3>
                        <span class="muted">Real-time platform pulse</span>
                    </div>
                </div>
                <div class="list">
                    <div class="list-item">
                        <span>Online endpoints</span>
                        <strong><?= htmlspecialchars($liveOps['online_pct'] ?? 0) ?>%</strong>
                    </div>
                    <div class="list-item">
                        <span>Storage utilization</span>
                        <strong><?= htmlspecialchars($liveOps['storage_pct'] ?? 0) ?>%</strong>
                    </div>
                    <div class="list-item">
                        <span>Pending approvals</span>
                        <strong><?= htmlspecialchars($liveOps['pending'] ?? 0) ?></strong>
                    </div>
                </div>
            </div>
        </section>

        <section class="grid stats-grid">
            <div class="card">
                <div class="metric">
                    <div>
                        <div class="label">Total Assets</div>
                        <div class="value"><?= $stats['total'] ?></div>
                    </div>
                    <div class="icon">ðŸ“¦</div>
                </div>
            </div>
            <div class="card">
                <div class="metric">
                    <div>
                        <div class="label">Active</div>
                        <div class="value"><?= $stats['active'] ?></div>
                    </div>
                    <div class="icon">âœ…</div>
                </div>
            </div>
            <div class="card">
                <div class="metric">
                    <div>
                        <div class="label">Inactive</div>
                        <div class="value"><?= $stats['inactive'] ?></div>
                    </div>
                    <div class="icon">ðŸ›‘</div>
                </div>
            </div>
            <div class="card">
                <div class="metric">
                    <div>
                        <div class="label">Damaged</div>
                        <div class="value"><?= $stats['damaged'] ?></div>
                    </div>
                    <div class="icon">âš ï¸</div>
                </div>
            </div>
        </section>

        <section class="grid dashboard-grid">
            <div class="card chart-card">
                <div class="section-title">
                    <div>
                        <h3>Equipment by Department</h3>
                        <span class="muted">Distribution overview</span>
                    </div>
                </div>
                <div class="bars">
                    <?php foreach ($stats['departments'] as $dept => $count): ?>
                        <div style="flex:1; display:flex; flex-direction:column; align-items:center; gap:10px;">
                            <div class="bar" style="height:<?= max(50, min(220, $count * 34)) ?>px;
                                background: linear-gradient(180deg, rgba(52,179,90,0.92), rgba(52,179,90,0.14));"></div>
                            <span><?= htmlspecialchars($dept) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="card">
                <div class="section-title">
                    <div>
                        <h3>Priority Alerts</h3>
                        <span class="muted">Immediate attention</span>
                    </div>
                </div>
                <div class="list">
                    <div class="list-item"><span>Warranty expiries</span><strong><?= htmlspecialchars($stats['warranty_alerts'] ?? 0) ?></strong></div>
                    <div class="list-item"><span>Maintenance reminders</span><strong><?= htmlspecialchars($stats['maintenance_reminders'] ?? 0) ?></strong></div>
                    <div class="list-item"><span>Low inventory notices</span><strong><?= htmlspecialchars($stats['low_inventory'] ?? 0) ?></strong></div>
                </div>
            </div>
        </section>

        <section class="card" id="assets" style="margin-top:18px;">
            <div class="section-title">
                <div>
                    <h3>Asset Management</h3>
                    <span class="muted">Add, edit, search, and delete archived items</span>
                </div>
            </div>
            <form method="get" style="display:flex; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search ID, brand, employee or department" style="min-width:220px; padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:var(--surface-2); color:var(--text);">
                <select name="status" style="padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:var(--surface-2); color:var(--text);">
                    <option value="">All Statuses</option>
                    <option value="Active" <?= $statusFilter === 'Active' ? 'selected' : '' ?>>Active</option>
                    <option value="Inactive" <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                    <option value="Damaged" <?= $statusFilter === 'Damaged' ? 'selected' : '' ?>>Damaged</option>
                    <option value="In Repair" <?= $statusFilter === 'In Repair' ? 'selected' : '' ?>>In Repair</option>
                    <option value="Retired" <?= $statusFilter === 'Retired' ? 'selected' : '' ?>>Retired</option>
                </select>
                <select name="department" style="padding:10px 12px; border:1px solid var(--border); border-radius:10px; background:var(--surface-2); color:var(--text);">
                    <option value="">All Departments</option>
                    <?php foreach (array_unique(array_column($assets, 'department')) as $dept): ?>
                        <option value="<?= htmlspecialchars($dept) ?>" <?= $deptFilter === $dept ? 'selected' : '' ?>><?= htmlspecialchars($dept) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn" type="submit">Apply Filters</button>
            </form>
            <div class="table-wrap" style="border-radius: 24px; overflow:hidden;">
                <table>
                    <thead>
                        <tr>
                            <th>Asset ID</th>
                            <th>Category</th>
                            <th>Brand</th>
                            <th>Model</th>
                            <th>Status</th>
                            <th>Department</th>
                            <th>Assigned</th>
                            <th>Warranty</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filteredAssets as $asset): ?>
                            <tr>
                                <td><?= htmlspecialchars($asset['asset_id'] ?? '') ?></td>
                                <td><?= htmlspecialchars($asset['category'] ?? '') ?></td>
                                <td><?= htmlspecialchars($asset['brand'] ?? '') ?></td>
                                <td><?= htmlspecialchars($asset['model'] ?? '') ?></td>
                                <td><span class="badge <?= strtolower($asset['status'] ?? 'active') ?>"><?= htmlspecialchars($asset['status'] ?? '') ?></span></td>
                                <td><?= htmlspecialchars($asset['department'] ?? '') ?></td>
                                <td><?= htmlspecialchars($asset['assigned_employee'] ?? '') ?></td>
                                <td><?= htmlspecialchars($asset['warranty_expiration'] ?? '') ?></td>
                                <td><a class="danger-btn" href="?delete=<?= (int)($asset['id'] ?? 0) ?>" onclick="return confirm('Archive this asset from the registry?')">Archive</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="footer-note">Bulk import/export is supported through CSV and a structured asset form below.</div>

            <form method="post" class="inline-form" style="margin-top:16px;">
                <input type="hidden" name="add_asset" value="1">
                <input type="text" name="asset_id" placeholder="Asset ID" required>
                <select name="category">
                    <option>Desktop</option>
                    <option>Laptop</option>
                    <option>Server</option>
                    <option>Printer</option>
                    <option>Network Switch</option>
                    <option>Router</option>
                    <option>Firewall</option>
                    <option>Monitor</option>
                    <option>UPS</option>
                    <option>Mobile</option>
                    <option>Storage</option>
                    <option>Other</option>
                </select>
                <input type="text" name="brand" placeholder="Brand">
                <input type="text" name="model" placeholder="Model">
                <input type="text" name="serial" placeholder="Serial Number">
                <input type="text" name="asset_tag" placeholder="Asset Tag">
                <input type="date" name="purchase_date">
                <input type="number" step="0.01" name="purchase_cost" placeholder="Purchase Cost">
                <input type="date" name="warranty_expiration">
                <input type="text" name="supplier" placeholder="Supplier">
                <select name="status">
                    <option>Active</option>
                    <option>Inactive</option>
                    <option>Damaged</option>
                </select>
                <input type="text" name="assigned_employee" placeholder="Assigned Employee">
                <input type="text" name="department" placeholder="Department">
                <input type="text" name="location" placeholder="Location">
                <input type="text" name="ip_address" placeholder="IP Address">
                <input type="text" name="mac_address" placeholder="MAC Address">
                <input type="text" name="os" placeholder="Operating System">
                <input type="text" name="specifications" placeholder="Specifications">
                <textarea name="notes" placeholder="Notes"></textarea>
                <div style="grid-column: span 3; display:flex; gap:10px;">
                    <button class="btn" type="submit">Add Equipment</button>
                    <button class="ghost-btn" type="reset">Clear Form</button>
                </div>
            </form>
        </section>

        <section class="grid two-col" style="margin-top:18px;">
            <div class="card" id="maintenance">
                <div class="section-title">
                    <h3>Maintenance & Warranty</h3>
                    <span class="muted">Preventive and corrective cycles</span>
                </div>
                <div class="list">
                    <?php foreach (array_slice($filteredAssets, 0, 4) as $asset): ?>
                        <div class="list-item">
                            <div>
                                <strong><?= htmlspecialchars($asset['asset_id'] ?? '') ?></strong><br>
                                <span class="muted">Due: <?= htmlspecialchars($asset['maintenance_due'] ?? '') ?></span>
                            </div>
                            <span class="badge active"><?= htmlspecialchars($asset['status'] ?? '') ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="card" id="reports">
                <div class="section-title">
                    <h3>Reports & Insights</h3>
                    <span class="muted">Departmental and inventory summaries</span>
                </div>
                <div class="list">
                    <div class="list-item"><span>Damaged assets</span><strong><?= $stats['damaged'] ?></strong></div>
                    <div class="list-item"><span>Lost or unassigned</span><strong><?= count(array_filter($assets, fn($asset) => ($asset['assigned_employee'] ?? '') === 'Unassigned')) ?></strong></div>
                </div>
                <div style="display:flex; gap:10px; margin-top:12px;">
                    <a class="btn" href="?export=csv">Export CSV</a>
                    <button class="ghost-btn" onclick="window.print()">Print PDF</button>
                </div>
            </div>
        </section>

    </main>
</div>
<script>
    const themeToggle = document.getElementById('themeToggle');
    const root = document.documentElement;
    themeToggle?.addEventListener('click', () => {
        const current = root.getAttribute('data-theme');
        const next = current === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-theme', next);
        themeToggle.textContent = next === 'dark' ? 'ðŸŒ™ Dark mode' : 'â˜€ï¸ Light mode';
    });
</script>
</body>
</html>

