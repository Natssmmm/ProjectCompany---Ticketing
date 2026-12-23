<?php
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/config.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$slip = null;
if ($id > 0) {
    $slip = loadTransmittalSlip($id);
}

if (!$slip) {
    echo '<p>Transmittal slip not found.</p>';
    exit;
}

$items = [];
if (!empty($slip['items'])) {
    $decoded = json_decode($slip['items'], true);
    if (is_array($decoded)) $items = $decoded;
}

$companyCode = strtoupper(trim((string)($slip['company'] ?? '')));
require_once __DIR__ . '/company_list.php';
$companyProfile = $companyCode !== '' ? company_profile($companyCode) : company_profile('BCP');
$logoFile = file_exists(__DIR__ . '/' . $companyProfile['logo']) ? $companyProfile['logo'] : (file_exists(__DIR__ . '/images/BCP_transparent.png') ? 'images/BCP_transparent.png' : 'images/BCP.png');
$companyName = $companyProfile['name'];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transmittal Slip - IT Asset Monitoring Management</title>
    <style>
        :root { color-scheme: light; --paper-bg:#ffffff; --paper-text:#111111; --paper-border:#111111; --paper-muted:#444444; }
        @page { size:A4; margin:10mm; }
        body { margin:0; font-family:"Times New Roman",Georgia,serif; background:#0f172a; color:var(--paper-text); }
        .paper { position:relative; overflow:hidden; width:190mm; max-width:190mm; min-height:0; padding:10mm; box-sizing:border-box; margin:0 auto; background:var(--paper-bg); color:var(--paper-text); border:1px solid var(--paper-border); box-shadow:0 14px 36px rgba(0,0,0,0.10); -webkit-print-color-adjust:exact; print-color-adjust:exact; }
        .paper > *:not(.watermark) { position:relative; z-index:1; }
        .watermark { position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); width:72%; max-height:60%; object-fit:contain; opacity:0.08; pointer-events:none; z-index:0; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
        .header { display:flex; flex-direction:column; margin-bottom:10px; }
        .top-row { position:relative; display:flex; align-items:center; min-height:100px; }
        .brand { display:flex; flex-direction:row; flex-wrap:nowrap; align-items:center; gap:14px; margin:0; text-align:left; justify-content:flex-start; }
        .brand img { height:90px; width:auto; display:block; margin:0; }
        .brand-name { font-weight:800; font-size:22px; line-height:1.2; text-align:left; }
        .title { text-align:center; font-size:22px; font-weight:700; margin:4px 0 20px; letter-spacing:1px; }
        .header-meta { display:flex; flex-direction:column; align-items:flex-end; gap:6px; min-width:120px; text-align:right; font-size:12px; position:absolute; right:0; top:0; font-weight:700; }
        .meta { display:grid; gap:8px; margin-bottom:10px; font-size:13px; }
        .meta-row { display:grid; grid-template-columns:minmax(0, 1fr) minmax(180px, 240px); gap:16px; align-items:start; }
        .meta-row .full-width { grid-column:1 / -1; }
        .meta-row .meta-field-right { justify-self:end; text-align:right; width:100%; max-width:220px; align-items:flex-end; }
        .meta-field { display:flex; flex-direction:row; align-items:baseline; gap:6px; min-height:auto; flex-wrap:nowrap; }
        .meta-field strong { display:inline; margin-bottom:0; }
        .meta-field .meta-value { display:inline; font-weight:400; }
        .meta-row .meta-field-right .meta-value { text-align:right; }
        table { width:100%; border-collapse:collapse; margin-top:8px; font-size:13px; }
        th, td { border:1px solid var(--paper-border); padding:8px 10px; vertical-align:top; }
        th { background:#f3f6e8; }
        .notes { margin-top:12px; font-size:13px; }
        .notes + table { margin-top:16px; }
        .sign-row { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:12px; margin-top:20px; }
        .sign-row > div { display:flex; flex-direction:column; align-items:center; }
        .sign-label { font-size:11px; font-weight:700; text-transform:uppercase; margin-top:4px; }
        .sign-value { font-size:12px; font-weight:700; margin-top:6px; text-align:center; }
        .line { border-bottom:1px solid #111; margin:36px 0 6px; }
        .print-bar { display:flex; justify-content:center; gap:12px; margin:24px auto 36px; max-width:210mm; }
        .print-bar a, .print-bar button { padding:10px 20px; border-radius:999px; border:0; font:700 14px Arial, sans-serif; text-decoration:none; cursor:pointer; }
        .print-back { background:#e8edf5; color:#1f2d3d; }
        .print-go { background:#218838; color:#fff; }
        @media print { .print-bar { display:none !important; } }
    
        .print-bar .lang-select { background:#1e293b !important; color:#eef8f1 !important; border:1px solid #3b5b7a !important; min-width:140px; cursor:pointer; border-radius:999px; padding:10px 16px; font:700 14px Arial, sans-serif; }
        .print-bar .print-theme-btn { background:#1e3a5f; color:#eef8f1; border:1px solid #3b5b7a; }
        [data-theme="light"] .print-bar .lang-select { background:#ffffff !important; color:#1f3326 !important; border-color:#b8d3ea !important; }
        .print-bar .lang-select option { background:#1e293b; color:#eef8f1; }
        [data-theme="light"] .print-bar .lang-select option { background:#ffffff; color:#1f3326; }
        [data-theme="light"] .print-bar .print-theme-btn { background:#ffffff; color:#1f3326; border-color:#b8d3ea; }
        [data-theme="light"] body { background:#e9eef5 !important; }
        @media print { body { background:#fff !important; } }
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
<div class="paper">
    <img class="watermark" src="<?= htmlspecialchars($logoFile) ?>" alt="">
    <div class="header">
        <div class="top-row">
            <div class="brand">
                <img src="<?= htmlspecialchars($logoFile) ?>" alt="<?= htmlspecialchars($companyName) ?>">
                <div class="brand-name"><?= htmlspecialchars($companyName) ?></div>
            </div>
            <div class="header-meta">
                <div><strong>Date:</strong> <?= htmlspecialchars((string)($slip['date_sent'] ?? '')) ?></div>
            </div>
        </div>
        <div class="title">TRANSMITTAL SLIP</div>
    </div>
    <div class="meta">
        <div class="meta-row">
            <div class="meta-field">
                <strong>From:</strong>
                <span class="meta-value"><?= htmlspecialchars((string)($slip['from_office'] ?? '')) ?></span>
            </div>
            <div class="meta-field meta-field-right">
                <strong>Transmittal No.:</strong>
                <span class="meta-value"><?= htmlspecialchars((string)($slip['transmittal_no'] ?? '')) ?></span>
            </div>
        </div>
        <div class="meta-row">
            <div class="meta-field">
                <strong>To:</strong>
                <span class="meta-value"><?= htmlspecialchars((string)($slip['to_office'] ?? '')) ?></span>
            </div>
            <div class="meta-field meta-field-right">
                <strong>Subject:</strong>
                <span class="meta-value"><?= htmlspecialchars((string)($slip['subject'] ?? '')) ?></span>
            </div>
        </div>
    </div>
    <div class="notes"><strong>Purpose:</strong> <?= nl2br(htmlspecialchars((string)($slip['purpose'] ?? ''))) ?></div>
    <table>
        <thead><tr><th>Description</th><th>Quantity</th><th>Remarks</th></tr></thead>
        <tbody>
            <?php foreach ($items as $item): ?>
                <tr><td><?= htmlspecialchars((string)($item['description'] ?? '')) ?></td><td><?= htmlspecialchars((string)($item['quantity'] ?? '')) ?></td><td><?= htmlspecialchars((string)($item['remarks'] ?? '')) ?></td></tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="sign-row">
        <div>
            <div class="line"></div>
            <div class="sign-label">Prepared By</div>
            <div class="sign-value"><?= htmlspecialchars((string)($slip['prepared_by'] ?? '')) ?></div>
        </div>
        <div>
            <div class="line"></div>
            <div class="sign-label">Checked By</div>
            <div class="sign-value"><?= htmlspecialchars((string)($slip['checked_by'] ?? '')) ?></div>
        </div>
        <div>
            <div class="line"></div>
            <div class="sign-label">Approved By</div>
            <div class="sign-value"><?= htmlspecialchars((string)($slip['approved_by'] ?? '')) ?></div>
        </div>
    </div>
</div>
<div class="print-bar">
    <a class="print-back" href="transmittal_list.php">← Back to list</a>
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
