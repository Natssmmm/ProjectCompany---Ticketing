<?php
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$assets = loadAssets();
$stats = computeStats($assets);
$availablePcsCount = countAvailablePcs($assets);
$stats['available_pcs'] = $availablePcsCount;

$accountForms = loadAccountabilityForms();
$transmittalForms = loadTransmittalSlips();
$assetReturnForms = loadAssetReturnForms();

$reportStats = [
    'total_assets' => (int)($stats['total'] ?? 0),
    'active_assets' => (int)($stats['active'] ?? 0),
    'damaged_assets' => (int)($stats['damaged'] ?? 0),
    'available_pcs' => (int)($stats['available_pcs'] ?? 0),
    'accountability_forms' => count($accountForms),
    'transmittal_forms' => count($transmittalForms),
    'asset_return_forms' => count($assetReturnForms),
];

$maintenanceStatusSet = ['DAMAGED', 'IN REPAIR'];
$maintenanceAssets = [];
foreach ($assets as $asset) {
    $status = normalizeStatus($asset['status'] ?? '');
    if (!in_array($status, $maintenanceStatusSet, true)) {
        continue;
    }

    $maintenanceAssets[] = [
        'asset_id' => $asset['asset_id'] ?? '',
        'status' => $asset['status'] ?? '',
        'assigned_employee' => trim((string)($asset['assigned_employee'] ?? '')),
        'department' => trim((string)($asset['department'] ?? '')),
        'updated_at' => trim((string)($asset['last_seen'] ?? $asset['maintenance_due'] ?? '')),
    ];
}

$recentAccountForms = array_slice($accountForms, 0, 5);
$recentTransmittals = array_slice($transmittalForms, 0, 5);
$assetRows = array_slice($assets, 0, 12);
$generatedAt = date('F j, Y \a\t H:i');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Report - IT Asset Monitoring</title>
    <style>
        @page { size: A4; margin: 10mm; }
        :root { color-scheme: light; --ink: #1f3326; --muted: #5f7467; --border: #d7e4f1; --bg: #ffffff; --card: #f8fbff; --accent: #218838; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, Segoe UI, Arial, sans-serif; background: #f3f7fb; color: var(--ink); line-height: 1.45; }
        .page { max-width: 210mm; margin: 0 auto; padding: 12mm; background: var(--bg); box-shadow: 0 20px 60px rgba(0,0,0,0.08); }
        .no-print { margin-bottom: 12px; display:flex; justify-content:flex-end; gap:10px; }
        .btn { display:inline-flex; align-items:center; justify-content:center; padding:10px 14px; background: var(--accent); color:#fff; border:none; border-radius:999px; font-weight:700; text-decoration:none; cursor:pointer; }
        .header { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; margin-bottom:16px; padding-bottom:12px; border-bottom:2px solid var(--border); }
        .header h1 { margin:0 0 4px; font-size: 22px; }
        .header p { margin:0; color:var(--muted); }
        .stats-grid { display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap:12px; margin-bottom:16px; }
        .card { background: var(--card); border:1px solid var(--border); border-radius:16px; padding:12px 14px; }
        .card h3 { margin:0 0 8px; font-size: 14px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; }
        .card .value { font-size: 26px; font-weight: 800; color: var(--ink); }
        .card .label { font-size: 12px; color: var(--muted); margin-top: 4px; }
        .section { margin-top: 16px; }
        .section-title { font-size: 14px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--accent); margin-bottom: 8px; }
        table { width:100%; border-collapse: collapse; font-size: 11px; }
        th, td { border:1px solid var(--border); padding:8px; text-align:left; vertical-align:top; }
        th { background:#eef6ff; color:var(--ink); }
        .muted { color: var(--muted); }
        .two-col { display:grid; grid-template-columns: 1fr 1fr; gap:12px; }
        .list { display:grid; gap:8px; }
        .list-item { padding:8px 10px; border:1px solid var(--border); border-radius:10px; background:#fcfeff; }
        @media print {
            body { background:#fff; }
            .page { box-shadow:none; padding:0; max-width:none; }
            .no-print { display:none !important; }
        }
    </style>
</head>
<body>
<div class="page">
    <div class="header">
        <div>
            <h1>IT Equipment Monitoring System</h1>
            <p>Dashboard report generated on <?= htmlspecialchars($generatedAt) ?></p>
        </div>
        <div class="muted">Prepared for internal reporting</div>
    </div>

    <div class="stats-grid">
        <div class="card">
            <h3>Total Assets</h3>
            <div class="value"><?= number_format($reportStats['total_assets']) ?></div>
            <div class="label">Registered equipment</div>
        </div>
        <div class="card">
            <h3>Active Assets</h3>
            <div class="value"><?= number_format($reportStats['active_assets']) ?></div>
            <div class="label">Currently active</div>
        </div>
        <div class="card">
            <h3>Damaged Assets</h3>
            <div class="value"><?= number_format($reportStats['damaged_assets']) ?></div>
            <div class="label">Needs attention</div>
        </div>
        <div class="card">
            <h3>Available PCs</h3>
            <div class="value"><?= number_format($reportStats['available_pcs']) ?></div>
            <div class="label">Ready for assignment</div>
        </div>
    </div>

    <div class="two-col">
        <div class="section">
            <div class="section-title">Summary counts</div>
            <table>
                <tr><th>Metric</th><th>Count</th></tr>
                <tr><td>Accountability Forms</td><td><?= number_format($reportStats['accountability_forms']) ?></td></tr>
                <tr><td>Transmittal Forms</td><td><?= number_format($reportStats['transmittal_forms']) ?></td></tr>
                <tr><td>Asset Return Forms</td><td><?= number_format($reportStats['asset_return_forms']) ?></td></tr>
                <tr><td>Maintenance Alerts</td><td><?= number_format(count($maintenanceAssets)) ?></td></tr>
            </table>
        </div>
        <div class="section">
            <div class="section-title">Maintenance alerts</div>
            <?php if (empty($maintenanceAssets)): ?>
                <div class="list-item">No damaged or in-repair assets currently require action.</div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($maintenanceAssets as $asset): ?>
                        <div class="list-item">
                            <strong><?= htmlspecialchars((string)($asset['asset_id'] ?? '')) ?></strong>
                            <div class="muted">Status: <?= htmlspecialchars((string)($asset['status'] ?? '')) ?> · <?= htmlspecialchars((string)($asset['assigned_employee'] ?: 'Unassigned')) ?> · <?= htmlspecialchars((string)($asset['department'] ?: 'N/A')) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="section">
        <div class="section-title">Recent accountability submissions</div>
        <?php if (empty($recentAccountForms)): ?>
            <div class="list-item">No accountability submissions available.</div>
        <?php else: ?>
            <table>
                <tr><th>Employee</th><th>Department / Project</th><th>Company</th><th>Items</th></tr>
                <?php foreach ($recentAccountForms as $form): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($form['employee_name'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($form['department_project'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($form['company'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($form['items'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <div class="section-title">Recent transmittal slips</div>
        <?php if (empty($recentTransmittals)): ?>
            <div class="list-item">No transmittal slips available.</div>
        <?php else: ?>
            <table>
                <tr><th>Transmittal No.</th><th>From</th><th>To</th><th>Subject</th></tr>
                <?php foreach ($recentTransmittals as $slip): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($slip['transmittal_no'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['from_office'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['to_office'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($slip['subject'] ?? '')) ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

    <div class="section">
        <div class="section-title">Asset snapshot</div>
        <table>
            <tr><th>Asset ID</th><th>Brand</th><th>Department</th><th>Status</th><th>Assigned Employee</th></tr>
            <?php foreach ($assetRows as $asset): ?>
                <tr>
                    <td><?= htmlspecialchars((string)($asset['asset_id'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($asset['brand'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($asset['department'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($asset['status'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($asset['assigned_employee'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<div class="no-print" style="justify-content:center;margin:24px 0 12px;gap:12px">
    <a class="btn" data-keep-app="1" href="monitoring_index.php" style="background:#e8edf5;color:#1f2d3d;">← Back to dashboard</a>
    <?= i18n_selector() ?>
    <button class="btn" type="button" onclick="window.print()">Print / Save as PDF</button>
</div>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
