<?php
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
auth_require();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$form = null;
if ($id > 0) {
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM asset_return_forms WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $form = $stmt->fetch();
}

if (!$form) {
    echo '<p>Asset return form not found.</p>';
    exit;
}

$companyCode = strtoupper(trim((string)($form['company'] ?? '')));
require_once __DIR__ . '/company_list.php';
$companyProfile = $companyCode !== '' ? company_profile($companyCode) : company_profile('BCP');
$logoFile = file_exists(__DIR__ . '/' . $companyProfile['logo']) ? $companyProfile['logo'] : (file_exists(__DIR__ . '/images/BCP_transparent.png') ? 'images/BCP_transparent.png' : 'images/BCP.png');
$watermarkFile = file_exists(__DIR__ . '/' . $companyProfile['logo']) ? $companyProfile['logo'] : (file_exists(__DIR__ . '/images/BCP_transparent.png') ? 'images/BCP_transparent.png' : 'images/BCP.png');
$companyName = $companyProfile['name'];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>AIX – Asset Return Form – IT Asset Monitoring Management</title>
    <style>
        :root {
            color-scheme: dark;
            --paper-bg: #ffffff;
            --paper-text: #111111;
            --paper-muted: #444444;
            --paper-border: #111111;
            --paper-accent: #218838;
            --paper-shadow: 0 14px 36px rgba(0,0,0,0.10);
        }
        [data-theme="light"] {
            color-scheme: light;
            --paper-bg: #f7fbff;
            --paper-text: #1f3326;
            --paper-muted: #5f7467;
            --paper-border: #d8e6da;
            --paper-accent: #218838;
            --paper-shadow: 0 16px 44px rgba(33,136,56,0.12);
        }
        @page { size: A4; margin: 18mm; }
        body { font-family: "Times New Roman", Georgia, serif; margin:0; background: linear-gradient(180deg, #07111f 0%, #0d1a2c 100%); color: var(--paper-text); font-size:13px; }
        [data-theme="light"] body { background: linear-gradient(180deg, #f6fbf7 0%, #f2f8f3 100%); }
        .paper { width:210mm; max-width:190mm; min-height:297mm; padding:12mm; box-sizing:border-box; position:relative; margin:0 auto; background: var(--paper-bg); color: var(--paper-text); box-shadow: var(--paper-shadow); border:1px solid var(--paper-border); }
        .logo { display:flex; flex-direction:row; flex-wrap:wrap; align-items:center; gap:14px; justify-content:center; margin-bottom:2px; margin-top:-4px; margin-left:0; max-width:100%; text-align:left; }
        .logo img { height:130px; width:auto; background:transparent; display:block; }
        .logo-text { font-weight:800; font-size:20px; line-height:1.2; color: var(--paper-text); max-width:70%; text-align:left; }
        h1 { text-align:center; font-size:22px; margin:4px 0 8px; letter-spacing:1px; }
        .header-right { position:absolute; right:12mm; top:12mm; text-align:right; font-size:12px; font-weight:700; }
        .subtitle { text-align:center; font-size:12px; margin-bottom:8px; }
        .meta { display:flex; gap:12px; justify-content:space-between; margin-bottom:10px; font-size:13px; }
        .meta .left, .meta .right { width:48%; }
        .form-table { width:100%; border-collapse:collapse; margin-bottom:10px; font-size:13px; table-layout:fixed; }
        .form-table th, .form-table td { border:1px solid #111; padding:10px 12px; vertical-align:top; overflow-wrap:anywhere; word-break:break-word; }
        .form-table th { background:#f3f6e8; font-weight:700; }
        .form-table tbody tr td { min-height:38px; height:auto; }
        .notes { margin-top:6px; font-size:12px; }
        .sign-row { display:flex; gap:12px; margin-top:18px; }
        .sign { flex:1; text-align:center; }
        .sign .line { border-bottom:1px solid #111; margin:34px 12px 6px; height:1px; }
        .small { font-size:11px; color:#444; }
        .watermark { position:absolute; left:50%; top:46%; width:84%; transform:translate(-50%,-50%); opacity:0.08; pointer-events:none; }
        .print-bar { display:flex; justify-content:center; gap:12px; margin:24px auto 36px; max-width:210mm; }
        .print-bar a, .print-bar button { padding:10px 20px; border-radius:999px; border:0; font:700 14px Arial, sans-serif; text-decoration:none; cursor:pointer; }
        .print-back { background:#e8edf5; color:#1f2d3d; }
        .print-go { background:#218838; color:#fff; }
        @media print { .print-bar { display:none !important; } }
    </style>
</head>
<body>
    <div class="paper">
        <img src="<?= htmlspecialchars($watermarkFile) ?>" class="watermark" alt="watermark">
        <div class="header-right">AIX – Asset Return Form – IT Asset Monitoring Management</div>
        <div class="logo">
            <img src="<?= htmlspecialchars($logoFile) ?>" alt="<?= htmlspecialchars($companyName) ?>">
            <div class="logo-text"><?= htmlspecialchars($companyName) ?></div>
        </div>
        <h1>ASSET RETURN FORM</h1>
        <div class="subtitle">This form records equipment returned by an employee or end user.</div>

        <?php
            $esc = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
            $itemsArr = json_decode((string)($form['items'] ?? ''), true);
            if (!is_array($itemsArr) || !$itemsArr) {
                $itemsArr = !empty($form['item_description']) ? [[
                    'description' => $form['item_description'], 'serial' => $form['serial_number'] ?? '',
                    'asset_tag' => $form['asset_tag'] ?? '', 'condition' => $form['asset_condition'] ?? '',
                    'issued' => '', 'remarks' => '',
                ]] : [];
            }
            $reasonsArr = json_decode((string)($form['return_reasons'] ?? ''), true);
            if (!is_array($reasonsArr)) {
                $reasonsArr = !empty($form['return_reason']) ? array_map('trim', explode(',', (string)$form['return_reason'])) : [];
            }
            $allReasons = ['Project Completion', 'Asset Upgrade/Replacement', 'Routine Maintenance', 'Equipment Malfunction', 'Other'];
            $hasOther = in_array('Other', $reasonsArr, true) || !empty($form['return_reason_other']);
            $isOtherText = fn($r) => str_starts_with($r, 'Other');
        ?>
        <div class="meta">
            <div class="left">
                <div><strong>Employee:</strong> <?= $esc($form['employee_name'] ?? '') ?></div>
                <div><strong>Employee ID:</strong> <?= $esc($form['employee_id'] ?? '') ?></div>
                <div><strong>Department/Project:</strong> <?= $esc($form['department_project'] ?? '') ?></div>
                <div><strong>Job Title:</strong> <?= $esc($form['job_title'] ?? '') ?></div>
            </div>
            <div class="right">
                <div><strong>Company:</strong> <?= $esc($form['company'] ?? '') ?></div>
                <div><strong>Date Returned:</strong> <?= $esc($form['return_date'] ?? '') ?></div>
                <div><strong>Supervisor/Manager:</strong> <?= $esc($form['supervisor'] ?? '') ?></div>
            </div>
        </div>

        <table class="form-table">
            <thead>
                <tr>
                    <th style="width:26%">ITEM DESCRIPTION</th>
                    <th style="width:18%">SERIAL NO. / ASSET TAG</th>
                    <th style="width:14%">DATE ISSUED</th>
                    <th style="width:14%">CONDITION</th>
                    <th style="width:28%">REMARKS</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$itemsArr): ?>
                    <tr><td colspan="5">No items recorded.</td></tr>
                <?php endif; ?>
                <?php foreach ($itemsArr as $it): ?>
                <tr>
                    <td><?= $esc($it['description'] ?? '') ?></td>
                    <td><?= $esc($it['serial'] ?? '') ?><?= !empty($it['asset_tag']) ? '<br><small>' . $esc($it['asset_tag']) . '</small>' : '' ?></td>
                    <td><?= $esc($it['issued'] ?? '') ?></td>
                    <td><?= $esc($it['condition'] ?? '') ?></td>
                    <td><?= $esc($it['remarks'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="notes">
            <strong>Reason for Return:</strong>
            <div>
                <?php foreach ($allReasons as $r): ?>
                    <span style="margin-right:14px;"><?= in_array($r, $reasonsArr, true) ? '☑' : '☐' ?> <?= $esc($r) ?></span>
                <?php endforeach; ?>
            </div>
            <?php if (!empty($form['return_reason_other'])): ?>
                <div style="margin-top:4px;">Other: <?= $esc($form['return_reason_other']) ?></div>
            <?php endif; ?>
        </div>

        <div class="notes" style="margin-top:8px;">
            <strong>Remarks:</strong>
            <div><?= nl2br($esc($form['remarks'] ?? '')) ?></div>
        </div>

        <div class="notes" style="margin-top:10px; border-top:1px solid #ddd; padding-top:8px;">
            <strong>EMPLOYEE DECLARATION</strong>
            <div style="margin-top:6px;">I confirm that the above-listed assets have been returned to the company on the stated date. The items are in the condition noted, and I have reported any issues or damages.</div>
            <div style="margin-top:6px;"><?= !empty($form['declaration_accepted']) ? '☑' : '☐' ?> Declaration accepted</div>
        </div>

        <div class="sign-row">
            <div class="sign">
                <div class="line"></div>
                <div><strong>Employee Name</strong></div>
                <div class="small"><?= $esc($form['employee_signature'] ?? $form['returned_by'] ?? '') ?></div>
                <div class="small">Date: <?= $esc($form['return_date'] ?? '') ?></div>
            </div>
        </div>

        <div class="notes" style="margin-top:14px; border-top:1px solid #ddd; padding-top:8px;">
            <strong>FOR ADMIN / IT / ASSET DEPARTMENT USE ONLY</strong>
        </div>
        <div class="sign-row">
            <div class="sign">
                <div class="line"></div>
                <div><strong>Received By</strong></div>
                <div class="small"><?= $esc($form['received_by'] ?? '') ?></div>
                <div class="small"><?= $esc($form['receiver_designation'] ?? '') ?></div>
            </div>
            <div class="sign">
                <div class="line"></div>
                <div><strong>Department</strong></div>
                <div class="small"><?= $esc($form['receiver_department'] ?? '') ?></div>
                <div class="small">Date received: <?= $esc($form['date_received'] ?? '') ?></div>
            </div>
        </div>
    </div>
<div class="print-bar">
    <a class="print-back" href="asset_return_list.php">← Back to list</a>
    <?= i18n_selector() ?>
    <button type="button" class="print-go" onclick="window.print()">Print</button>
</div>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
