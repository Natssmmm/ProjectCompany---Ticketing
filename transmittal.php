<?php
require_once __DIR__ . '/company_list.php';
require_once __DIR__ . '/config.php';

$successMessage = '';
$errorMessage = '';
$editingId = 0;

// IT employees for Checked By dropdown
$itEmployees = [];
try { $itStmt = pdo()->query("SELECT id, username, full_name, role FROM users WHERE role IN ('super_it','it_staff') AND active = 1 ORDER BY full_name, username"); $itEmployees = $itStmt->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) { $itEmployees = []; }

$prefill = [
    'company' => '',
    'transmittal_no' => '',
    'date_sent' => date('Y-m-d'),
    'from_office' => '',
    'to_office' => '',
    'subject' => '',
    'purpose' => '',
    'items' => [],
    'remarks' => '',
    'prepared_by' => '',
    'checked_by' => '',
    'approved_by' => '',
];

if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $editingId = (int)$_GET['edit'];
    $existing = loadTransmittalSlip($editingId);
    if ($existing) {
        $prefill = [
            'company' => $existing['company'] ?? '',
            'transmittal_no' => $existing['transmittal_no'] ?? '',
            'date_sent' => $existing['date_sent'] ?? date('Y-m-d'),
            'from_office' => $existing['from_office'] ?? '',
            'to_office' => $existing['to_office'] ?? '',
            'subject' => $existing['subject'] ?? '',
            'purpose' => $existing['purpose'] ?? '',
            'items' => json_decode($existing['items'] ?? '[]', true) ?: [],
            'remarks' => $existing['remarks'] ?? '',
            'prepared_by' => $existing['prepared_by'] ?? '',
            'checked_by' => $existing['checked_by'] ?? '',
            'approved_by' => $existing['approved_by'] ?? '',
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_transmittal'])) {
    $editingId = isset($_POST['editing_id']) ? (int)$_POST['editing_id'] : 0;
    $items = [];
    $descriptions = $_POST['item_description'] ?? [];
    $qtys = $_POST['item_qty'] ?? [];
    $remarks = $_POST['item_remarks'] ?? [];

    foreach ($descriptions as $index => $description) {
        $trimmed = trim($description);
        if ($trimmed === '' && trim($qtys[$index] ?? '') === '' && trim($remarks[$index] ?? '') === '') {
            continue;
        }
        $items[] = [
            'description' => sanitize($description),
            'quantity' => sanitize($qtys[$index] ?? ''),
            'remarks' => sanitize($remarks[$index] ?? ''),
        ];
    }

    $formData = [
        'company' => sanitize($_POST['company'] ?? ''),
        'transmittal_no' => sanitize($_POST['transmittal_no'] ?? ''),
        'date_sent' => sanitize($_POST['date_sent'] ?? ''),
        'from_office' => sanitize($_POST['from_office'] ?? ''),
        'to_office' => sanitize($_POST['to_office'] ?? ''),
        'subject' => sanitize($_POST['subject'] ?? ''),
        'purpose' => sanitize($_POST['purpose'] ?? ''),
        'items' => json_encode($items, JSON_UNESCAPED_UNICODE),
        'remarks' => sanitize($_POST['remarks'] ?? ''),
        'prepared_by' => sanitize($_POST['prepared_by'] ?? ''),
        'checked_by' => sanitize($_POST['checked_by'] ?? ''),
        'approved_by' => sanitize($_POST['approved_by'] ?? ''),
    ];

    try {
        if ($editingId > 0) {
            updateTransmittalSlip($editingId, $formData);
            $successMessage = 'Transmittal slip updated successfully.';
        } else {
            saveTransmittalSlip($formData);
            $successMessage = 'Transmittal slip saved successfully.';
        }
        $prefill = [
            'company' => $formData['company'],
            'transmittal_no' => $formData['transmittal_no'],
            'date_sent' => $formData['date_sent'],
            'from_office' => $formData['from_office'],
            'to_office' => $formData['to_office'],
            'subject' => $formData['subject'],
            'purpose' => $formData['purpose'],
            'items' => $items,
            'remarks' => $formData['remarks'],
            'prepared_by' => $formData['prepared_by'],
            'checked_by' => $formData['checked_by'],
            'approved_by' => $formData['approved_by'],
        ];
    } catch (Exception $e) {
        $errorMessage = 'Could not save transmittal slip. Please try again later.';
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Transmittal Slip Form - IT Asset Monitoring Management</title>
    <style>
        :root { color-scheme: dark; --bg:#0f1a14; --surface:rgba(11,24,42,0.95); --surface-2:rgba(15,33,68,0.88); --text:#eef8f1; --muted:#a9c3b3; --primary:#34b35a; --border:rgba(120,190,140,0.16); --danger:#ff5f78; --shadow:0 24px 70px rgba(10,35,20,0.45); }
        [data-theme="light"] { color-scheme: light; --bg:#F7F8F4; --surface:#F7F8F4; --surface-2:#F1F3ED; --text:#1f3326; --muted:#5f7467; --primary:#218838; --border:#d8e6da; --danger:#c73d4d; --shadow:0 20px 60px rgba(33,136,56,0.12); }
        * { box-sizing:border-box; }
        body { margin:0; font-family:"Segoe UI",Tahoma,Geneva,Verdana,sans-serif; background:var(--bg); color:var(--text); }
        .container { max-width:1100px; margin:24px auto; padding:20px; background:var(--surface); border:1px solid var(--border); border-radius:18px; box-shadow:var(--shadow); }
        .toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:20px; }
        .toolbar a, .ghost-btn, .btn { color:white; background:var(--primary); padding:10px 14px; border-radius:999px; text-decoration:none; border:none; cursor:pointer; font-weight:700; }
        .ghost-btn { background:rgba(255,255,255,0.08); color:var(--text); border:1px solid var(--border); }
        [data-theme="light"] .ghost-btn { background:rgba(33,136,56,0.08); }
        .message { padding:14px 16px; border-radius:14px; margin-bottom:18px; }
        .success { background:rgba(123,181,72,0.15); color:#3f5b1d; border:1px solid rgba(123,181,72,0.25); }
        .error { background:rgba(205,28,36,0.12); color:#7a191f; border:1px solid rgba(205,28,36,0.25); }
        .grid { display:grid; gap:16px; grid-template-columns:repeat(2,minmax(0,1fr)); }
        .full { grid-column:1 / -1; }
        .header-row { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:16px; align-items:end; margin-bottom:16px; }
        label { display:block; margin-bottom:6px; font-weight:700; }
        input, select, textarea { width:100%; padding:12px 14px; border:1px solid var(--border); border-radius:12px; background:var(--surface-2); color:var(--text); }
        textarea { min-height:120px; resize:vertical; }
        .form-section { border:1px solid var(--border); border-radius:14px; padding:16px; background:rgba(255,255,255,0.04); margin-bottom:16px; }
        .table { display:grid; gap:0; border:1px solid var(--border); border-radius:14px; overflow:hidden; }
        .table-header, .table-row { display:grid; grid-template-columns:2.1fr 0.8fr 1.2fr; }
        .table-header { background:rgba(255,255,255,0.08); font-weight:700; }
        .table-header div, .table-row div { padding:10px 12px; }
        .table-row { border-top:1px solid var(--border); }
        .table-row input { min-height:42px; }
        .actions { display:flex; gap:12px; flex-wrap:wrap; margin-top:18px; }
        .note { font-size:0.95rem; color:var(--muted); }
        @media (max-width:760px) { .grid { grid-template-columns:1fr; } .table-header, .table-row { grid-template-columns:1fr; } }
    </style>
    <link rel="stylesheet" href="corporate-theme.css">
</head>
<body>
<div class="container">
    <div class="toolbar">
        <h1>Transmittal Slip Form</h1>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <button type="button" class="ghost-btn" id="themeToggle">☀️ Light mode</button>
            <a href="transmittal_list.php">View Slips</a>
            <a href="monitoring_index.php#transmittal" onclick="event.preventDefault(); window.location.href='monitoring_index.php#transmittal';">Back</a>
        </div>
    </div>
    <?php if ($successMessage): ?><div class="message success"><?= htmlspecialchars($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="message error"><?= htmlspecialchars($errorMessage) ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="editing_id" value="<?= htmlspecialchars($editingId) ?>">
        <input type="hidden" name="submit_transmittal" value="1">
        <div class="form-section">
            <div class="header-row">
                <div>
                    <label for="company">Company</label>
                    <?= company_picker_html('company', $prefill['company'] ?? '', true, 'company') ?>
                </div>
                <div>
                    <label for="transmittal_no">Transmittal No.</label>
                    <input type="text" id="transmittal_no" name="transmittal_no" value="<?= htmlspecialchars($prefill['transmittal_no']) ?>" placeholder="e.g. TS-001">
                </div>
                <div>
                    <label for="date_sent">Date Sent</label>
                    <input type="date" id="date_sent" name="date_sent" value="<?= htmlspecialchars($prefill['date_sent']) ?>">
                </div>
            </div>
            <div class="grid">
                <div>
                    <label for="from_office">From</label>
                    <input type="text" id="from_office" name="from_office" value="<?= htmlspecialchars($prefill['from_office']) ?>" placeholder="Office / Person">
                </div>
                <div>
                    <label for="to_office">To</label>
                    <input type="text" id="to_office" name="to_office" value="<?= htmlspecialchars($prefill['to_office']) ?>" placeholder="Office / Person">
                </div>
                <div class="full">
                    <label for="subject">Subject</label>
                    <input type="text" id="subject" name="subject" value="<?= htmlspecialchars($prefill['subject']) ?>" placeholder="Subject / Title">
                </div>
                <div class="full">
                    <label for="purpose">Purpose</label>
                    <textarea id="purpose" name="purpose" placeholder="Purpose of the transmittal"><?= htmlspecialchars($prefill['purpose']) ?></textarea>
                </div>
            </div>
        </div>
        <div class="form-section">
            <label>Items / Documents</label>
            <div class="table">
                <div class="table-header">
                    <div>Description</div>
                    <div>Quantity</div>
                    <div>Remarks</div>
                </div>
                <?php for ($row = 0; $row < 5; $row++): $item = $prefill['items'][$row] ?? []; ?>
                    <div class="table-row">
                        <div><input type="text" name="item_description[]" value="<?= htmlspecialchars($item['description'] ?? '') ?>" placeholder="Description"></div>
                        <div><input type="text" name="item_qty[]" value="<?= htmlspecialchars($item['quantity'] ?? '') ?>" placeholder="Qty"></div>
                        <div><input type="text" name="item_remarks[]" value="<?= htmlspecialchars($item['remarks'] ?? '') ?>" placeholder="Remarks"></div>
                    </div>
                <?php endfor; ?>
                <div style="padding:12px; display:flex; justify-content:flex-end;"><button type="button" class="ghost-btn" id="add-row-btn">Add Row</button></div>
            </div>
        </div>
        <div class="form-section">
            <label for="remarks">Remarks</label>
            <textarea id="remarks" name="remarks" placeholder="Additional remarks"><?= htmlspecialchars($prefill['remarks']) ?></textarea>
        </div>
        <div class="form-section">
            <div class="grid">
                <div><label for="prepared_by">Prepared By</label><input type="text" id="prepared_by" name="prepared_by" value="<?= htmlspecialchars($prefill['prepared_by']) ?>" placeholder="Prepared by"></div>
                <div><label for="checked_by">Checked By</label>
                    <select id="checked_by" name="checked_by">
                        <option value="">Select IT employee</option>
                        <?php foreach ($itEmployees as $itEmp): $itName = trim((string)($itEmp['full_name'] ?: $itEmp['username'])); ?>
                            <option value="<?= htmlspecialchars($itName) ?>" <?= (($prefill['checked_by'] ?? '') === $itName) ? 'selected' : '' ?>><?= htmlspecialchars($itName) ?></option>
                        <?php endforeach; ?>
                        <?php if (!empty($prefill['checked_by']) && !in_array($prefill['checked_by'], array_map(function($r){ return trim((string)($r['full_name'] ?: $r['username'])); }, $itEmployees), true)): ?>
                            <option value="<?= htmlspecialchars($prefill['checked_by']) ?>" selected><?= htmlspecialchars($prefill['checked_by']) ?> (current)</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div><label for="approved_by">Approved By</label><input type="text" id="approved_by" name="approved_by" value="<?= htmlspecialchars($prefill['approved_by']) ?>" placeholder="Approved by"></div>
            </div>
        </div>
        <div class="actions">
            <button class="btn" type="submit">Save Form</button>
            <button class="ghost-btn" type="reset">Clear</button>
        </div>
    </form>
</div>
<script>
(function(){
    const root=document.documentElement; const toggle=document.getElementById('themeToggle'); const storedTheme=localStorage.getItem('app-theme'); const initialTheme=storedTheme || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); root.setAttribute('data-theme', initialTheme); const updateToggle=()=>{ toggle.textContent = root.getAttribute('data-theme') === 'dark' ? '☀️ Light mode' : '🌙 Dark mode'; }; updateToggle(); toggle?.addEventListener('click', ()=>{ const next=root.getAttribute('data-theme')==='dark'?'light':'dark'; root.setAttribute('data-theme', next); localStorage.setItem('app-theme', next); updateToggle(); }); })();
    document.getElementById('add-row-btn')?.addEventListener('click', function(){
        const container=document.querySelector('.table');
        const lastRow=document.querySelector('.table-row:last-of-type');
        if (!container || !lastRow) return;
        const clone=lastRow.cloneNode(true);
        clone.querySelectorAll('input').forEach((field)=>field.value='');
        lastRow.insertAdjacentElement('afterend', clone);
    });
</script>
<?= company_picker_assets() ?>
</body>
</html>
