<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/company_list.php';
require_once __DIR__ . '/ui.php';
$me = auth_require();

const ASSET_RETURN_REASONS = ['Project Completion', 'Asset Upgrade/Replacement', 'Routine Maintenance', 'Equipment Malfunction', 'Other'];
const ASSET_RETURN_CONDITIONS = ['Good', 'Fair', 'Defective', 'Damaged', 'Lost'];

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$form = [];
$items = [];
$reasons = [];
$declared = false;
$errors = [];

if ($isEdit) {
    $existing = loadAssetReturnForm($id);
    if (!$existing) {
        ui_head('Asset return form');
        echo '<div class="msg err">Asset return form not found.</div>';
        ui_foot();
        exit;
    }
    $form = $existing;
    $items = json_decode((string)($existing['items'] ?? ''), true) ?: [];
    if (!$items && !empty($existing['item_description'])) {
        // Records saved before multi-item support: show the single item they have.
        $items = [[
            'description' => $existing['item_description'],
            'serial'      => $existing['serial_number'] ?? '',
            'asset_tag'   => $existing['asset_tag'] ?? '',
            'condition'   => $existing['asset_condition'] ?? '',
            'issued'      => '',
            'remarks'     => '',
        ]];
    }
    $reasons = json_decode((string)($existing['return_reasons'] ?? ''), true);
    if (!is_array($reasons)) {
        $reasons = !empty($existing['return_reason']) ? array_map('trim', explode(',', (string)$existing['return_reason'])) : [];
    }
    $declared = (bool)($existing['declaration_accepted'] ?? false);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $p = fn($k) => trim((string)($_POST[$k] ?? ''));

    $reasons = array_values(array_filter(array_map('trim', (array)($_POST['return_reasons'] ?? []))));
    $declared = !empty($_POST['declaration_accepted']);

    $items = [];
    $descs = (array)($_POST['item_description'] ?? []);
    foreach ($descs as $i => $desc) {
        $desc = trim((string)$desc);
        if ($desc === '') continue;
        $items[] = [
            'description' => $desc,
            'serial'      => trim((string)($_POST['item_serial'][$i] ?? '')),
            'asset_tag'   => trim((string)($_POST['item_asset_tag'][$i] ?? '')),
            'condition'   => trim((string)($_POST['item_condition'][$i] ?? '')),
            'issued'      => trim((string)($_POST['item_issued'][$i] ?? '')),
            'remarks'     => trim((string)($_POST['item_remarks'][$i] ?? '')),
        ];
    }

    $form = [
        'company' => $p('company'), 'return_date' => $p('return_date'), 'employee_name' => $p('employee_name'),
        'employee_id' => $p('employee_id'), 'job_title' => $p('job_title'), 'supervisor' => $p('supervisor'),
        'department_project' => $p('department_project'), 'return_reason_other' => $p('return_reason_other'),
        'remarks' => $p('remarks'), 'employee_signature' => $p('employee_signature'),
        'received_by' => $p('received_by'), 'receiver_designation' => $p('receiver_designation'),
        'receiver_department' => $p('receiver_department'), 'date_received' => $p('date_received'),
    ];

    if ($form['company'] === '') $errors[] = 'Please select a company.';
    if ($form['return_date'] === '') $errors[] = 'Please enter the date of return.';
    if ($form['employee_name'] === '') $errors[] = 'Please enter the employee name.';
    if ($form['department_project'] === '') $errors[] = 'Please select a department.';
    if (!$reasons) $errors[] = 'Please tick at least one reason for return.';
    if (in_array('Other', $reasons, true) && $form['return_reason_other'] === '') $errors[] = 'Please describe the other reason.';
    if (!$items) $errors[] = 'Please add at least one returned item.';
    foreach ($items as $n => $it) {
        if ($it['condition'] === '' || !in_array($it['condition'], ASSET_RETURN_CONDITIONS, true)) {
            $errors[] = 'Item ' . ($n + 1) . ': please choose a condition.';
            break;
        }
    }
    if (!$declared) $errors[] = 'The employee must accept the declaration.';
    if ($form['employee_signature'] === '') $errors[] = 'Please enter the employee signature (full name).';

    if (!$errors) {
        $data = $form + [
            'items' => $items,
            'return_reasons' => $reasons,
            'declaration_accepted' => $declared,
        ];
        if ($isEdit) {
            updateAssetReturnForm($id, $data);
            header('Location: asset_return_list.php?saved=' . $id);
        } else {
            $newId = saveAssetReturnForm($data);
            header('Location: asset_return_list.php?saved=' . $newId);
        }
        exit;
    }
    $form['id'] = $id;
}

$v = fn($k) => htmlspecialchars((string)($form[$k] ?? ''), ENT_QUOTES, 'UTF-8');
$selDept = $form['department_project'] ?? '';
$rowsToShow = $items ?: [['description' => '', 'serial' => '', 'asset_tag' => '', 'condition' => '', 'issued' => '', 'remarks' => '']];

ui_head($isEdit ? 'Edit asset return' : 'New asset return');
?>
<style>
.ar-wrap { max-width: 1040px; margin: 0 auto; }
.ar-head { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:14px; }
.ar-head h1 { margin:0; }
.ar-card { background: var(--surface, #0b1828); border:1px solid var(--border, rgba(120,190,140,.16)); border-radius:16px; padding:18px; margin-bottom:14px; }
.ar-card h2 { font-size:1.05rem; margin:0 0 12px; }
.ar-grid { display:grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap:12px 16px; }
.ar-grid .full { grid-column: 1 / -1; }
.ar-grid label { display:block; font-size:.85rem; font-weight:700; margin-bottom:4px; }
.ar-grid input, .ar-grid select, .ar-grid textarea, .ar-table input, .ar-table select { width:100%; padding:9px 11px; border-radius:10px; border:1px solid var(--border, rgba(120,190,140,.25)); background: rgba(15,27,51,.6); color: inherit; font: inherit; }
[data-theme="light"] .ar-grid input, [data-theme="light"] .ar-grid select, [data-theme="light"] .ar-grid textarea, [data-theme="light"] .ar-table input, [data-theme="light"] .ar-table select { background:#fff; color:#1f3326; }
.ar-checks { display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:8px; }
.ar-checks label { display:flex; align-items:center; gap:8px; font-weight:400; cursor:pointer; }
.ar-table-wrap { overflow-x:auto; }
.ar-table { width:100%; border-collapse:collapse; min-width:760px; }
.ar-table th, .ar-table td { padding:6px; text-align:left; vertical-align:middle; font-size:.88rem; }
.ar-table th { font-size:.8rem; text-transform:uppercase; letter-spacing:.04em; opacity:.8; }
.ar-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-top:12px; }
.ar-btn { display:inline-flex; align-items:center; gap:6px; padding:9px 16px; border-radius:999px; border:0; font-weight:700; cursor:pointer; text-decoration:none; background:#34b35a; color:#06202e; font:inherit; }
.ar-btn.ghost { background: transparent; color: inherit; border:1px solid rgba(128,160,200,.4); }
.ar-btn.danger { background:#ff5f78; color:#fff; }
.ar-errors { background: rgba(255,95,120,.12); border:1px solid rgba(255,95,120,.5); color: inherit; padding:12px 14px; border-radius:12px; margin-bottom:14px; }
.ar-errors ul { margin:6px 0 0 18px; padding:0; }
.ar-note { font-size:.85rem; opacity:.75; margin-top:6px; }
@media (max-width: 720px) {
  .ar-grid { grid-template-columns: 1fr; }
  .ar-card { padding:14px; }
  .ar-actions .ar-btn { flex:1 1 auto; justify-content:center; }
}
</style>

<div class="ar-wrap">
  <div class="ar-head">
    <div>
      <h1><?= $isEdit ? 'Edit asset return' : 'New asset return' ?></h1>
      <div class="ar-note">Asset Return Form (Resigned / Non-Resigned). Fields marked with * are required.</div>
    </div>
    <a class="ar-btn ghost" href="asset_return_list.php">← Back to list</a>
  </div>

  <?php if ($errors): ?>
    <div class="ar-errors"><strong>Please fix the following:</strong>
      <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <form method="post" action="asset_return_form.php<?= $isEdit ? '?id=' . $id : '' ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">

    <div class="ar-card">
      <h2>Company</h2>
      <div class="ar-grid">
        <div class="full">
          <label>Company *</label>
          <?= company_picker_html('company', (string)($form['company'] ?? ''), true, 'ar_company') ?>
        </div>
      </div>
    </div>

    <div class="ar-card">
      <h2>Employee information</h2>
      <div class="ar-grid">
        <div><label for="employee_name">Full name *</label><input id="employee_name" name="employee_name" value="<?= $v('employee_name') ?>" required></div>
        <div><label for="employee_id">Employee ID</label><input id="employee_id" name="employee_id" value="<?= $v('employee_id') ?>"></div>
        <div><label for="department_project">Department *</label>
          <select id="department_project" name="department_project" required>
            <option value="">Select department</option>
            <?php foreach (ACCOUNTABILITY_DEPARTMENTS as $d): ?>
              <option<?= $selDept === $d ? ' selected' : '' ?>><?= htmlspecialchars($d) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label for="job_title">Job title</label><input id="job_title" name="job_title" value="<?= $v('job_title') ?>"></div>
        <div><label for="supervisor">Supervisor / Manager</label><input id="supervisor" name="supervisor" value="<?= $v('supervisor') ?>"></div>
        <div><label for="return_date">Date of return *</label><input type="date" id="return_date" name="return_date" value="<?= $v('return_date') ?>" required></div>
      </div>
    </div>

    <div class="ar-card">
      <h2>Reason for return *</h2>
      <div class="ar-checks">
        <?php foreach (ASSET_RETURN_REASONS as $r): ?>
          <label><input type="checkbox" name="return_reasons[]" value="<?= htmlspecialchars($r) ?>"<?= in_array($r, $reasons, true) ? ' checked' : '' ?>> <?= htmlspecialchars($r) ?></label>
        <?php endforeach; ?>
      </div>
      <div class="ar-grid" style="margin-top:12px">
        <div class="full"><label for="return_reason_other">If other, describe</label><input id="return_reason_other" name="return_reason_other" value="<?= $v('return_reason_other') ?>"></div>
      </div>
    </div>

    <div class="ar-card">
      <h2>Returned assets *</h2>
      <div class="ar-table-wrap">
        <table class="ar-table" id="arItems">
          <thead><tr>
            <th>Item description</th><th>Serial no.</th><th>Asset tag</th><th>Condition</th><th>Date issued</th><th>Remarks</th><th></th>
          </tr></thead>
          <tbody>
          <?php foreach ($rowsToShow as $it): ?>
            <tr>
              <td><input name="item_description[]" value="<?= htmlspecialchars($it['description'] ?? '') ?>" placeholder="e.g. Dell Optiplex 3080"></td>
              <td><input name="item_serial[]" value="<?= htmlspecialchars($it['serial'] ?? '') ?>"></td>
              <td><input name="item_asset_tag[]" value="<?= htmlspecialchars($it['asset_tag'] ?? '') ?>"></td>
              <td>
                <select name="item_condition[]">
                  <option value="">Select</option>
                  <?php foreach (ASSET_RETURN_CONDITIONS as $c): ?>
                    <option<?= (($it['condition'] ?? '') === $c) ? ' selected' : '' ?>><?= $c ?></option>
                  <?php endforeach; ?>
                </select>
              </td>
              <td><input type="date" name="item_issued[]" value="<?= htmlspecialchars($it['issued'] ?? '') ?>"></td>
              <td><input name="item_remarks[]" value="<?= htmlspecialchars($it['remarks'] ?? '') ?>"></td>
              <td><button type="button" class="ar-btn danger ar-remove">✕</button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="ar-actions">
        <button type="button" class="ar-btn" id="arAddRow">+ Add item</button>
      </div>
    </div>

    <div class="ar-card">
      <h2>Remarks</h2>
      <div class="ar-grid">
        <div class="full"><textarea id="remarks" name="remarks" rows="3"><?= $v('remarks') ?></textarea></div>
      </div>
    </div>

    <div class="ar-card">
      <h2>Employee declaration *</h2>
      <p class="ar-note" style="opacity:1">I confirm that the above-listed assets have been returned to the company on the stated date. The items are in the condition noted, and I have reported any issues or damages.</p>
      <label style="display:flex;gap:8px;align-items:center;cursor:pointer;font-weight:600;margin:10px 0">
        <input type="checkbox" name="declaration_accepted" value="1"<?= $declared ? ' checked' : '' ?>> I accept the declaration above
      </label>
      <div class="ar-grid">
        <div><label for="employee_signature">Employee signature (type full name) *</label><input id="employee_signature" name="employee_signature" value="<?= $v('employee_signature') ?>"></div>
      </div>
    </div>

    <div class="ar-card">
      <h2>For Admin / IT / Asset Department use only</h2>
      <div class="ar-grid">
        <div><label for="received_by">Received by (name)</label><input id="received_by" name="received_by" value="<?= $v('received_by') ?>"></div>
        <div><label for="receiver_designation">Designation</label><input id="receiver_designation" name="receiver_designation" value="<?= $v('receiver_designation') ?>"></div>
        <div><label for="receiver_department">Department</label><input id="receiver_department" name="receiver_department" value="<?= $v('receiver_department') ?>"></div>
        <div><label for="date_received">Date received</label><input type="date" id="date_received" name="date_received" value="<?= $v('date_received') ?>"></div>
      </div>
    </div>

    <div class="ar-actions">
      <button type="submit" class="ar-btn"><?= $isEdit ? 'Save changes' : 'Save asset return' ?></button>
      <a class="ar-btn ghost" href="asset_return_list.php">Cancel</a>
    </div>
  </form>
</div>

<script>
(function () {
  var tbody = document.querySelector('#arItems tbody');
  var addBtn = document.getElementById('arAddRow');
  function blankRow() {
    var tr = document.createElement('tr');
    tr.innerHTML =
      '<td><input name="item_description[]" placeholder="e.g. Dell Optiplex 3080"></td>' +
      '<td><input name="item_serial[]"></td>' +
      '<td><input name="item_asset_tag[]"></td>' +
      '<td><select name="item_condition[]"><option value="">Select</option><?= implode('', array_map(fn($c) => "<option>$c</option>", ASSET_RETURN_CONDITIONS)) ?></select></td>' +
      '<td><input type="date" name="item_issued[]"></td>' +
      '<td><input name="item_remarks[]"></td>' +
      '<td><button type="button" class="ar-btn danger ar-remove">✕</button></td>';
    return tr;
  }
  addBtn.addEventListener('click', function () { tbody.appendChild(blankRow()); });
  tbody.addEventListener('click', function (e) {
    if (!e.target.classList.contains('ar-remove')) return;
    var rows = tbody.querySelectorAll('tr');
    if (rows.length > 1) e.target.closest('tr').remove();
    else e.target.closest('tr').querySelectorAll('input').forEach(function (i) { i.value = ''; });
  });
})();
</script>
<?php ui_foot();
