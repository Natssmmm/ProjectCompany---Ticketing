<?php
require_once __DIR__ . '/ticket_lib.php';
$me = auth_require();

$old = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $old = $_POST;
    try {
        $res = tk_create($_POST, $me['username']);
        flash('success', 'Ticket logged: ' . $res['ticket_no'] . '.');
        header('Location: ticket_view.php?id=' . $res['id']);
        exit;
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('ticket_new: ' . $e->getMessage());
        flash('error', 'The ticket was not saved. Please try again.');
    }
}
$v = fn($k, $d = '') => h($old[$k] ?? $d);
$sel = fn($k, $val, $d = '') => (($old[$k] ?? $d) === $val) ? ' selected' : '';
$assets = tk_asset_options();
$staff = tk_assignable();

ui_head('New ticket', 'new');
?>
<h1>New ticket</h1>
<small>Log employee complaints or repair requests here (can also be linked to an asset).</small>
<form method="post" class="card" style="margin-top:14px">
    <?= csrf_field() ?>
    <h2>Report Details</h2>
    <div class="grid grid3">
        <div><label for="requester_name">Employee name *</label><input id="requester_name" name="requester_name" required value="<?= $v('requester_name') ?>"></div>
        <div><label for="requester_position">Position</label><input id="requester_position" name="requester_position" value="<?= $v('requester_position') ?>"></div>
        <div><label for="requester_contact">Contact (phone / Viber)</label><input name="requester_contact" value="<?= $v('requester_contact') ?>"></div>
        <div><label>Department</label>
            <select name="requester_department" id="requester_department"><option value="">—</option>
                <?php foreach (TICKET_DEPARTMENTS as $d): ?><option<?= $sel('requester_department', $d) ?>><?= h($d) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Company</label>
            <select name="requester_company"><option value="">—</option>
                <?php foreach (TICKET_COMPANIES as $d): ?><option<?= $sel('requester_company', $d) ?>><?= h($d) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>How it was reported</label>
            <select name="channel"><?php foreach (TICKET_CHANNELS as $d): ?><option<?= $sel('channel', $d) ?>><?= h($d) ?></option><?php endforeach; ?></select></div>
    </div>

    <h2 style="margin-top:22px">Problem</h2>
    <div class="grid">
        <div class="full"><label for="title">Title *</label><input id="title" name="title" required maxlength="200" placeholder="e.g. PC won't turn on" value="<?= $v('title') ?>"></div>
        <div class="full"><label for="description">Description</label><textarea id="description" name="description" placeholder="What is happening, when it started, error message if any"><?= $v('description') ?></textarea></div>
        <div><label>Category</label>
            <select name="category"><?php foreach (TICKET_CATEGORIES as $d): ?><option<?= $sel('category', $d) ?>><?= h($d) ?></option><?php endforeach; ?></select></div>
        <div><label>Priority</label>
            <select name="priority"><?php foreach (TICKET_PRIORITIES as $d): ?><option<?= $sel('priority', $d, 'Medium') ?>><?= h($d) ?></option><?php endforeach; ?></select></div>
    </div>

    <h2 style="margin-top:22px">Asset assignment</h2>
    <div class="grid">
        <div class="full">
            <label for="assetFilter">Asset (optional)</label>
            <input type="search" id="assetFilter" placeholder="Type to filter assets…" style="margin-bottom:8px">
            <select name="asset_row_id" id="asset_row_id" size="1">
                <option value="">— No asset / unknown —</option>
                <?php foreach ($assets as $a): ?>
                    <option value="<?= (int)$a['id'] ?>" data-emp="<?= h($a['assigned_employee']) ?>" data-dept="<?= h($a['department']) ?>"
                        <?= ((string)($old['asset_row_id'] ?? '') === (string)$a['id']) ? 'selected' : '' ?>>
                        <?= h($a['asset_id'] . ($a['asset_tag'] && $a['asset_tag'] !== $a['asset_id'] ? ' / ' . $a['asset_tag'] : '') . ' — ' . ($a['assigned_employee'] ?: 'Unassigned') . ' [' . $a['status'] . ']') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <label style="font-weight:400;margin-top:8px"><input type="checkbox" name="mark_in_repair" value="1" style="width:auto"<?= !empty($old['mark_in_repair']) ? ' checked' : '' ?>> Mark the asset as <strong>In Repair</strong> (shows in the dashboard Maintenance list)</label>
        </div>
        <div><label>Assign to</label>
            <select name="assigned_to"><option value="">Unassigned</option>
                <?php foreach ($staff as $u => $n): ?><option value="<?= h($u) ?>"<?= $sel('assigned_to', $u, $me['legacy'] ? '' : $me['username']) ?>><?= h($n) ?></option><?php endforeach; ?>
            </select></div>
    </div>
    <div class="actions" style="margin-top:18px">
        <button class="btn" type="submit">Create ticket</button>
        <a class="btn ghost" href="tickets.php">Cancel</a>
    </div>
</form>
<script>
(function(){
    var sel=document.getElementById('asset_row_id'),flt=document.getElementById('assetFilter'),
        nm=document.getElementById('requester_name'),dp=document.getElementById('requester_department');
    flt.addEventListener('input',function(){var q=flt.value.toLowerCase();
        Array.prototype.forEach.call(sel.options,function(o){if(!o.value)return;o.hidden=q&&o.text.toLowerCase().indexOf(q)<0;});});
    sel.addEventListener('change',function(){var o=sel.options[sel.selectedIndex];if(!o||!o.value)return;
        if(!nm.value&&o.dataset.emp&&o.dataset.emp!=='Unassigned')nm.value=o.dataset.emp;
        if(!dp.value&&o.dataset.dept){Array.prototype.forEach.call(dp.options,function(x){if(x.value.toLowerCase()===o.dataset.dept.toLowerCase())dp.value=x.value;});}});
})();
</script>
<?php ui_foot();
