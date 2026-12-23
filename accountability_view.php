<?php
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$form = null;
if ($id > 0) {
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM accountability_forms WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $form = $stmt->fetch();
}

if (!$form) {
    echo "<p>Form not found.</p>";
    exit;
}

$items = [];
if (!empty($form['items'])) {
    $decoded = json_decode($form['items'], true);
    if (is_array($decoded)) $items = $decoded;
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
    <title>AIX – Accountability Form – IT Asset Monitoring Management</title>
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
        .logo { display:flex; flex-direction:row; flex-wrap:wrap; align-items:center; gap:16px; justify-content:center; margin-bottom:2px; margin-top:-4px; text-align:left; }
        .logo img { height:140px; width:auto; background:transparent; display:block; }
        .logo div { max-width:70%; min-width:220px; text-align:left; }
        h1 { text-align:center; font-size:22px; margin:4px 0 8px; letter-spacing:1px; }
        .header-right { position:absolute; right:12mm; top:12mm; text-align:right; font-size:12px; font-weight:700; }
        .subtitle { text-align:center; font-size:12px; margin-bottom:8px; }
        .meta { display:flex; gap:12px; justify-content:space-between; margin-bottom:10px; font-size:13px; }
        .meta .left, .meta .right { width:48%; }
        .form-table { width:100%; border-collapse:collapse; margin-bottom:10px; font-size:13px; }
        .form-table th, .form-table td { border:1px solid var(--paper-border); padding:10px 12px; text-align:center; }
        .form-table th { background: rgba(33,136,56,0.10); font-weight:700; }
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
        .form-table { width:100%; border-collapse:collapse; margin-bottom:10px; font-size:13px; table-layout:fixed; }
        .form-table th, .form-table td { border:1px solid #111; padding:10px 12px; vertical-align:middle; overflow-wrap:anywhere; word-break:break-word; text-align:center; }
        .form-table th { background:#f3f6e8; font-weight:700; }
        .form-table tbody tr td { min-height:38px; height:auto; }
    
        .print-bar .lang-select { background:#1e293b !important; color:#eef8f1 !important; border:1px solid #3b5b7a !important; min-width:140px; cursor:pointer; border-radius:999px; padding:10px 16px; font:700 14px Arial, sans-serif; }
        .print-bar .print-theme-btn { background:#1e3a5f; color:#eef8f1; border:1px solid #3b5b7a; }
        [data-theme="light"] .print-bar .lang-select { background:#ffffff !important; color:#1f3326 !important; border-color:#b8d3ea !important; }
        .print-bar .lang-select option { background:#1e293b; color:#eef8f1; }
        [data-theme="light"] .print-bar .lang-select option { background:#ffffff; color:#1f3326; }
        [data-theme="light"] .print-bar .print-theme-btn { background:#ffffff; color:#1f3326; border-color:#b8d3ea; }
        [data-theme="light"] body { background:#e9eef5 !important; }
        @media print { body { background:#fff !important; } }
</style>
</head>
<body>
    <div class="paper">
    <img src="<?= htmlspecialchars($watermarkFile) ?>" class="watermark" alt="watermark">
    <div class="header-right">AIX – Accountability Form – IT Asset Monitoring Management</div>
    <div class="logo"><img src="<?= htmlspecialchars($logoFile) ?>" alt="<?= htmlspecialchars($companyName) ?>"><div style="font-weight:800; font-size:20px;"><?= htmlspecialchars($companyName) ?></div></div>
    <h1>ACCOUNTABILITY PROPERTY FORM</h1>
        <div class="subtitle">This form is to be used for recording equipment assigned to employees.</div>

        <div class="meta">
            <div class="left">
                <div><strong>Form Type:</strong> <?= htmlspecialchars($form['form_type']) ?></div>
                <div><strong>Employee:</strong> <?= htmlspecialchars($form['employee_name']) ?></div>
                <div><strong>Position:</strong> <?= htmlspecialchars((string)($form['employee_position'] ?? '')) ?></div>
            </div>
            <div class="right">
                <div><strong>Department/Project:</strong> <?= htmlspecialchars($form['department_project']) ?></div>
                <div><strong>Date:</strong> <?= htmlspecialchars($form['created_at']) ?></div>
            </div>
        </div>

        <table class="form-table">
            <thead>
                <tr>
                    <th style="width:34%">ITEM / DESCRIPTION</th>
                    <th style="width:16%">SERIAL NUMBER</th>
                    <th style="width:12%">ASSET TAG</th>
                    <th style="width:14%">DATE ISSUED</th>
                    <th style="width:24%">REMARKS</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $rowsToShow = max(5, count($items));
                for ($i=0;$i<$rowsToShow;$i++):
                    $row = $items[$i] ?? null;
                ?>
                <tr>
                    <td><?= htmlspecialchars($row['description'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['serial'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['asset_tag'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['issued'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['remarks'] ?? '') ?></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <div class="notes">
            <strong>Additional Information:</strong>
            <div><?= nl2br(htmlspecialchars($form['additional_info'])) ?></div>
        </div>

        <div class="notes" style="margin-top:8px;">
            <strong>Note:</strong>
            <div><?= nl2br(htmlspecialchars($form['note'])) ?></div>
        </div>

        <div class="notes" style="margin-top:10px; border-top:1px solid #ddd; padding-top:8px;">
            <strong>EMPLOYEE CERTIFICATION: READ BEFORE SIGNING!</strong>
            <div style="margin-top:6px;">I CERTIFY THAT ALL ITEMS LISTED ABOVE ARE MY RESPONSIBILITY AND I UNDERSTAND THAT I WILL BE SUBJECT TO DISCIPLINARY ACTION TO THE FULLEST EXTENT OF THE COMPANY EMPLOYEE POLICY AND/OR BY LAW IF THE EQUIPMENT LISTED IS NOT RETURNED UPON REQUEST OR END OF ASSIGNMENT. I UNDERSTAND THAT I WILL PAY OR REPLACE THE SAME UNIT IN CASE OF LOSS OR DAMAGE DUE TO MY FAULT OR NEGLIGENCE. IN CASE OF RESIGNATION, SEPARATION, OR TRANSFER, I WILL TURN OVER THESE ITEMS BEFORE ISSUANCE OF MY CLEARANCE. I ALSO UNDERSTAND THAT THE PERSONNEL ADMINISTRATIVE PROCESS WILL NOT BE CLEARED UNTIL ALL EQUIPMENT HAS BEEN RECEIVED. I ALSO UNDERSTAND THAT ALL PROPERTY MUST BE RETURNED ONLY TO THE IT DEPARTMENT.</div>
        </div>

        <div class="sign-row">
            <div class="sign">
                <div class="line"></div>
                <div><strong>Employee Name</strong></div>
                <div class="small"><?= htmlspecialchars($form['employee_signature']) ?></div>
            </div>
            <div class="sign">
                <div class="line"></div>
                <div><strong>Checked by</strong></div>
                <div class="small"><?= htmlspecialchars($form['checked_by']) ?></div>
            </div>
            <div class="sign">
                <div class="line"></div>
                <div><strong>Noted by</strong></div>
                <div class="small"><?= htmlspecialchars($form['noted_by']) ?></div>
            </div>
        </div>

    </div>
<div class="print-bar">
    <a class="print-back" href="accountability_list.php">← Back to list</a>
    <button type="button" class="print-theme-btn" id="printThemeToggle">🌙 Dark mode</button>
    <?= i18n_selector() ?>
    <button type="button" class="print-go" onclick="window.print()">Print</button>
</div>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
<script>
(function () {
  var root = document.documentElement;
  var btn = document.getElementById('printThemeToggle');
  function apply(t) {
    root.setAttribute('data-theme', t);
    if (btn) btn.textContent = t === 'dark' ? '☀️ Light mode' : '🌙 Dark mode';
    try { localStorage.setItem('app-theme', t); } catch (e) {}
  }
  var saved = 'dark';
  try { saved = localStorage.getItem('app-theme') || 'dark'; } catch (e) {}
  apply(saved);
  if (btn) btn.addEventListener('click', function () {
    apply(root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
  });
})();
</script>
</body>
</html>