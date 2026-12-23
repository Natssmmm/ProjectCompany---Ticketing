<?php
require_once __DIR__ . '/company_list.php';
require_once __DIR__ . '/config.php';

$successMessage = '';
$errorMessage = '';
$assetOptions = loadAssets();
$editingId = 0;

$prefill = [
    'form_type' => '',
    'employee_name' => '',
    'employee_position' => '',
    'department_project' => '',
    'company' => '',
    'items' => [],
    'additional_info' => '',
    'note' => '',
    'employee_signature' => ''
];

if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $editingId = (int)$_GET['edit'];
    $pdo = pdo();
    $stmt = $pdo->prepare('SELECT * FROM accountability_forms WHERE id = :id');
    $stmt->execute([':id' => $editingId]);
    $existingForm = $stmt->fetch();
    if ($existingForm) {
        $prefill = [
            'form_type' => $existingForm['form_type'] ?? '',
            'employee_name' => $existingForm['employee_name'] ?? '',
            'employee_position' => $existingForm['employee_position'] ?? '',
            'department_project' => $existingForm['department_project'] ?? '',
            'company' => $existingForm['company'] ?? '',
            'items' => json_decode($existingForm['items'] ?? '[]', true) ?: [],
            'additional_info' => $existingForm['additional_info'] ?? '',
            'note' => $existingForm['note'] ?? '',
            'employee_signature' => $existingForm['employee_signature'] ?? ''
        ];
    }
} elseif (isset($_GET['from']) && (int)$_GET['from'] > 0) {
    $fromId = (int)$_GET['from'];
    try {
        $pdo = pdo();
        $stmt = $pdo->prepare('SELECT * FROM accountability_forms WHERE id = :id');
        $stmt->execute([':id' => $fromId]);
        $src = $stmt->fetch();
        if ($src) {
            $prefill['form_type'] = $src['form_type'] ?? 'Transfer';
            $prefill['employee_name'] = $src['employee_name'] ?? '';
            $prefill['department_project'] = $src['department_project'] ?? '';
            $prefill['company'] = $src['company'] ?? '';
            $decoded = json_decode($src['items'] ?? '[]', true);
            if (is_array($decoded)) $prefill['items'] = $decoded;
            $prefill['additional_info'] = $src['additional_info'] ?? '';
            $prefill['note'] = $src['note'] ?? '';
        }
    } catch (Exception $e) {
        // ignore and continue without prefill
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_accountability'])) {
    $editingId = isset($_POST['editing_id']) ? (int)$_POST['editing_id'] : 0;
    $items = [];
    $descriptions = $_POST['items_description'] ?? [];
    $serials = $_POST['items_serial'] ?? [];
    $assetTags = $_POST['items_asset_tag'] ?? [];
    $issuedDates = $_POST['items_issued'] ?? [];
    $returnedDates = $_POST['items_returned'] ?? [];
    $remarks = $_POST['items_remarks'] ?? [];

    foreach ($descriptions as $index => $description) {
        $trimmed = trim($description);
        if ($trimmed === '' && trim($serials[$index] ?? '') === '' && trim($assetTags[$index] ?? '') === '' && trim($issuedDates[$index] ?? '') === '' && trim($returnedDates[$index] ?? '') === '' && trim($remarks[$index] ?? '') === '') {
            continue;
        }

        $items[] = [
            'description' => sanitize($description),
            'serial' => sanitize($serials[$index] ?? ''),
            'asset_tag' => sanitize($assetTags[$index] ?? ''),
            'issued' => sanitize($issuedDates[$index] ?? ''),
            'returned' => sanitize($returnedDates[$index] ?? ''),
            'remarks' => sanitize($remarks[$index] ?? ''),
        ];
    }

    $employeeName = normalizeStringValue(sanitize($_POST['employee_name'] ?? ''));

    $formData = [
        'form_type' => sanitize($_POST['form_type'] ?? ''),
        'employee_name' => $employeeName,
        'employee_position' => sanitize($_POST['employee_position'] ?? ''),
        'department_project' => sanitize($_POST['department_project'] ?? ''),
        'company' => sanitize($_POST['company'] ?? ''),
        'items' => json_encode($items, JSON_UNESCAPED_UNICODE),
        'additional_info' => sanitize($_POST['additional_info'] ?? ''),
        'note' => sanitize($_POST['note'] ?? ''),
        'employee_signature' => sanitize($_POST['employee_signature'] ?? ''),
        'checked_by' => 'CHERRY BUNDALIAN',
        'noted_by' => 'MARK JAVIER',
    ];

    $prefill = [
        'form_type' => $formData['form_type'],
        'employee_name' => $formData['employee_name'],
        'employee_position' => $formData['employee_position'],
        'department_project' => $formData['department_project'],
        'company' => $formData['company'],
        'items' => $items,
        'additional_info' => $formData['additional_info'],
        'note' => $formData['note'],
        'employee_signature' => $formData['employee_signature']
    ];

    try {
        if ($editingId > 0) {
            updateAccountabilityForm($editingId, $formData);
            $successMessage = 'Accountability form updated successfully.';
        } else {
            saveAccountabilityForm($formData);
            $successMessage = 'Accountability form saved successfully.';
        }
        // If this save is a transfer from another form, clear the source form's items
        if (isset($_GET['from']) && (int)$_GET['from'] > 0) {
            try {
                $transferEmployeeName = normalizeStringValue($formData['employee_name']);
                if ($transferEmployeeName !== '') {
                    markAccountabilityTransferred((int)$_GET['from'], $transferEmployeeName);
                }
            } catch (Exception $e) {
                // ignore failures here
            }
        }
    } catch (Exception $e) {
        $errorMessage = 'Could not save form. Please try again later.';
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accountability Form - IT Asset Monitoring Management</title>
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
        .grid { display:grid; gap:16px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .full { grid-column: span 2; }
        label { display:block; margin-bottom:6px; font-weight:700; }
        input, select, textarea { width:100%; padding:12px 14px; border:1px solid var(--border); border-radius:12px; background: var(--surface-2); color: var(--text); }
        textarea { min-height: 120px; resize: vertical; }
        .btn { background: var(--primary); color:white; border:none; border-radius:999px; padding:12px 18px; cursor:pointer; font-weight:700; }
        .btn-secondary { background: var(--surface); color: var(--text); border:1px solid var(--border); }
        .message { padding:14px 16px; border-radius:14px; margin-bottom:18px; }
        .success { background: rgba(123,181,72,0.15); color: #3f5b1d; border:1px solid rgba(123,181,72,0.25); }
        .error { background: rgba(205,28,36,0.12); color: #7a191f; border:1px solid rgba(205,28,36,0.25); }
        .note { font-size:0.95rem; color: var(--muted); }
        .toolbar { display:flex; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:20px; align-items:center; }
        .toolbar-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
        .toolbar a, .ghost-btn { color: white; background: var(--primary); padding:10px 14px; border-radius:999px; text-decoration:none; border:none; cursor:pointer; font-weight:700; }
        .ghost-btn { background: rgba(255,255,255,0.08); color: var(--text); border:1px solid var(--border); }
        [data-theme="light"] .ghost-btn { background: rgba(33,136,56,0.08); }
        .form-table { display:grid; gap:0; border:1px solid var(--border); border-radius:14px; overflow:hidden; margin-bottom:16px; }
        .table-header, .table-row { display:grid; grid-template-columns: 2.1fr 1.1fr 1.1fr 1.1fr 1.1fr 1fr; }
        .table-header { background: #f0f4d1; padding:12px; font-weight:700; color: var(--text); }
        .table-row { border-top:1px solid var(--border); }
        .table-row > div { padding:10px; }
        .table-row input, .table-row select { width:100%; }
        .table-header > div { padding:10px 12px; }
        .form-section { background: rgba(248, 252, 227, 0.8); padding:16px; border-radius:14px; border:1px solid var(--border); }
        .asset-picker { display:grid; gap:8px; }
        .asset-picker select, .asset-picker input { min-height:44px; }
        .asset-helper { font-size:0.8rem; color: var(--muted); }
        .certification-box { background: rgba(248, 252, 227, 0.8); border:1px solid var(--border); border-radius:14px; padding:18px; margin-top:12px; }
        .certification-box h3 { margin:0 0 10px; font-size:1rem; color: var(--primary-dark); }
        .certification-box p { margin:0; line-height:1.7; font-size:0.95rem; }
        @media (max-width: 980px) { .table-header, .table-row { grid-template-columns: 1fr; } .table-header > div, .table-row > div { display:flex; flex-direction:column; } }
        @media (max-width: 760px) { .grid { grid-template-columns: 1fr; } .full { grid-column: span 1; } }
    </style>
    <link rel="stylesheet" href="corporate-theme.css">
</head>
<body>
<div class="container">
    <div class="toolbar">
        <h1>Accountability Property Form</h1>
        <div class="toolbar-actions">
            <button type="button" class="ghost-btn" id="themeToggle">☀️ Light mode</button>
            <a href="accountability_list.php">Back</a>
        </div>
    </div>
    <?php if ($successMessage): ?>
        <div class="message success"><?= $successMessage ?></div>
    <?php endif; ?>
    <?php if ($errorMessage): ?>
        <div class="message error"><?= $errorMessage ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="editing_id" value="<?= htmlspecialchars($editingId) ?>">
        <div class="form-section full" style="border-left:4px solid var(--primary); margin-bottom:12px;">
            <strong>Required fields</strong>
            <div class="note" style="margin-top:8px;">Please provide these items when filling the form:</div>
            <ul style="margin:8px 0 0 18px;">
                <li>Form Type</li>
                <li>Employee Name / Position</li>
                <li>Department / Project</li>
                <li>Item / Description</li>
                <li>Bestchoice Code No.</li>
                <li>Serial Number</li>
                <li>Asset Tag</li>
                <li>Date Acquired & Date Issued</li>
                <li>Remarks / Condition</li>
                <li>Additional Information (installed software, accessories)</li>
                <li>Employee Name, Checked by, Noted by</li>
            </ul>
        </div>
        <div class="grid">
            <div>
                <label for="form_type">Form Type</label>
                <select name="form_type" id="form_type" required>
                    <option value="">Select form type</option>
                    <option value="New Issue" <?= ($prefill['form_type'] === 'New Issue') ? 'selected' : '' ?>>New Issue</option>
                    <option value="Transfer" <?= ($prefill['form_type'] === 'Transfer') ? 'selected' : '' ?>>Transfer</option>
                    <option value="Office Movements/Relocation" <?= ($prefill['form_type'] === 'Office Movements/Relocation') ? 'selected' : '' ?>>Office Movements/Relocation</option>
                </select>
            </div>
            <div>
                <label for="employee_name">Employee Name</label>
                <input type="text" id="employee_name" name="employee_name" placeholder="Employee name" required value="<?= htmlspecialchars($prefill['employee_name']) ?>">
            </div>
            <div class="full">
                <label for="employee_position">Position</label>
                <input type="text" id="employee_position" name="employee_position" placeholder="e.g. Accounting Staff" required value="<?= htmlspecialchars($prefill['employee_position']) ?>">
            </div>
            <div class="full">
                <label for="department_project">Department / Project</label>
                <select name="department_project" id="department_project" required><option value="">Select Department</option><?php foreach (ACCOUNTABILITY_DEPARTMENTS as $__d): ?><option<?= (($prefill['department_project'] ?? '') === $__d) ? ' selected' : '' ?>><?= htmlspecialchars($__d) ?></option><?php endforeach; ?></select>
            </div>
            <div class="full">
                <label for="company">Company</label>
                <?= company_picker_html('company', $prefill['company'] ?? '', false, 'company') ?>
            </div>
        </div>

        <div class="form-table full">
            <div class="table-header">
                <div>MODEL & SPECIFICATIONS</div>
                <div>SERIAL NUMBER</div>
                <div>ASSET TAG</div>
                <div>DATE ISSUED</div>
                <div>DATE RETURNED</div>
                <div>REMARKS</div>
            </div>
            <?php for ($row = 0; $row < 5; $row++):
                $item = $prefill['items'][$row] ?? [];
            ?>
                <div class="table-row" data-row="<?= $row ?>">
                    <div class="asset-picker">
                        <input type="text" name="items_description[]" class="description-input" placeholder="Enter model and specifications" value="<?= htmlspecialchars($item['description'] ?? '') ?>" style="min-height:44px;">
                    </div>
                    <div><input type="text" name="items_serial[]" placeholder="Serial number" value="<?= htmlspecialchars($item['serial'] ?? '') ?>" class="serial-input"></div>
                    <div><input type="text" name="items_asset_tag[]" placeholder="Asset tag" value="<?= htmlspecialchars($item['asset_tag'] ?? '') ?>" class="tag-input"></div>
                    <div><input type="date" name="items_issued[]" value="<?= htmlspecialchars($item['issued'] ?? '') ?>"></div>
                    <div><input type="date" name="items_returned[]" value="<?= htmlspecialchars($item['returned'] ?? '') ?>"></div>
                    <div><input type="text" name="items_remarks[]" placeholder="Remarks" value="<?= htmlspecialchars($item['remarks'] ?? '') ?>"></div>
                </div>
            <?php endfor; ?>
            <div style="padding:12px; display:flex; justify-content:flex-end;">
                <button type="button" class="btn btn-secondary" id="add-row-btn">Add Row</button>
            </div>
        </div>

        <div class="full">
            <label for="additional_info">Additional Information</label>
            <textarea id="additional_info" name="additional_info" placeholder="Installed application software and accessories"><?= htmlspecialchars($prefill['additional_info']) ?></textarea>
        </div>
        <div class="full">
            <label for="note">Note</label>
            <textarea id="note" name="note" placeholder="Notes and important instructions"><?= htmlspecialchars($prefill['note']) ?></textarea>
        </div>
        <div class="full certification-box">
            <h3>EMPLOYEE CERTIFICATION: READ BEFORE SIGNING!</h3>
            <p>I CERTIFY THAT ALL ITEMS LISTED ABOVE ARE MY RESPONSIBILITY AND I UNDERSTAND THAT I WILL BE SUBJECT TO DISCIPLINARY ACTION TO THE FULLEST EXTENT OF THE COMPANY EMPLOYEE POLICY AND/OR BY LAW IF THE EQUIPMENT LISTED IS NOT RETURNED UPON REQUEST OR END OF ASSIGNMENT. I UNDERSTAND THAT I WILL PAY OR REPLACE THE SAME UNIT IN CASE OF LOSS OR DAMAGE DUE TO MY FAULT OR NEGLIGENCE. IN CASE OF RESIGNATION, SEPARATION, OR TRANSFER, I WILL TURN OVER THESE ITEMS BEFORE ISSUANCE OF MY CLEARANCE. I ALSO UNDERSTAND THAT THE PERSONNEL ADMINISTRATIVE PROCESS WILL NOT BE CLEARED UNTIL ALL EQUIPMENT HAS BEEN RECEIVED. I ALSO UNDERSTAND THAT ALL PROPERTY MUST BE RETURNED ONLY TO THE IT DEPARTMENT.</p>
        </div>
        <div class="grid">
            <div>
                <label for="employee_signature">Employee Signature</label>
                <input type="text" id="employee_signature" name="employee_signature" placeholder="Employee signature" required value="">
            </div>
            <div>
                <label for="checked_by">Checked by</label>
                <input type="text" id="checked_by" name="checked_by" value="CHERRY BUNDALIAN" readonly>
            </div>
            <div>
                <label for="noted_by">Noted by</label>
                <input type="text" id="noted_by" name="noted_by" value="MARK JAVIER" readonly>
            </div>
        </div>
        <div style="margin-top:20px; display:flex; gap:12px; flex-wrap:wrap;">
            <button class="btn" type="submit" name="submit_accountability">Save Form</button>
            <button class="btn" type="reset" style="background: var(--surface); color: var(--text); border:1px solid var(--border);">Clear</button>
        </div>
    </form>

    <p class="note">This form is built to match your Accountability Property Form layout. Fill in the equipment details and sign off before saving.</p>
</div>
<script>
document.getElementById('add-row-btn')?.addEventListener('click', function () {
    const table = document.querySelector('.form-table');
    const rows = Array.from(table.querySelectorAll('.table-row'));
    const lastRow = rows[rows.length - 1];
    if (!lastRow) {
        return;
    }
    const clone = lastRow.cloneNode(true);
    clone.querySelectorAll('input, select').forEach((field) => {
        if (field.type === 'date') {
            field.value = '';
        } else if (field.tagName === 'SELECT') {
            field.selectedIndex = 0;
        } else {
            field.value = '';
        }
    });
    lastRow.insertAdjacentElement('afterend', clone);
    const rowIndex = table.querySelectorAll('.table-row').length - 1;
    clone.setAttribute('data-row', rowIndex);
});
</script>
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
<?= company_picker_assets() ?>
</body>
</html>
