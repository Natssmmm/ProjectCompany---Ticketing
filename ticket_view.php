<?php
require_once __DIR__ . '/ticket_lib.php';
$me = auth_require();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$t = $id > 0 ? tk_get($id) : null;
if (!$t) {
    flash('error', 'Ticket not found.');
    header('Location: tickets.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        tk_apply_update(
            $id, $me['username'],
            (string)(($_POST['quick_status'] ?? '') !== '' ? $_POST['quick_status'] : ($_POST['status'] ?? '')),
            array_key_exists('assigned_to', $_POST) ? (string)$_POST['assigned_to'] : null,
            (string)($_POST['note'] ?? ''),
            (string)($_POST['resolution'] ?? ''),
            !empty($_POST['restore_asset'])
        );
        flash('success', 'Ticket updated.');
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('ticket_view: ' . $e->getMessage());
        flash('error', 'The update was not saved.');
    }
    header('Location: ticket_view.php?id=' . $id);
    exit;
}

$timeline = tk_timeline($id);
$staff = tk_assignable();
$flow = ['Open', 'In Progress', 'Resolved', 'Closed'];
$pos = array_search($t['status'] === 'On Hold' ? 'In Progress' : $t['status'], $flow, true);

ui_head($t['ticket_no'], 'tickets');
?>
<div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:10px;margin-bottom:12px">
    <div>
        <h1><?= h($t['ticket_no']) ?> <?= ui_badge($t['status'], $t['status']) ?> <?= ui_badge($t['priority'], $t['priority']) ?></h1>
        <div><strong><?= h($t['title']) ?></strong></div>
    </div>
    <div class="actions no-print"><a class="btn ghost" href="tickets.php">← Back to list</a><button class="btn ghost" onclick="window.print()">Print</button></div>
</div>

<div class="card">
    <div class="steps">
        <?php foreach ($flow as $i => $s): ?>
            <div class="step<?= $i < $pos ? ' done' : ($i === $pos ? ' now' : '') ?>"><?= h($s) ?><?= $s === 'In Progress' && $t['status'] === 'On Hold' ? ' (On Hold)' : '' ?></div>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid">
    <div class="card">
        <h2>Details</h2>
        <dl class="kv">
            <dt>Reported by</dt><dd><?= h($t['requester_name']) ?><?= $t['requester_position'] ? ' <small>(' . h($t['requester_position']) . ')</small>' : '' ?></dd>
            <dt>Department</dt><dd><?= h($t['requester_department'] ?: '—') ?><?= $t['requester_company'] ? ' · ' . h($t['requester_company']) : '' ?></dd>
            <dt>Contact</dt><dd><?= h($t['requester_contact'] ?: '—') ?></dd>
            <dt>Category</dt><dd><?= h($t['category']) ?></dd>
            <dt>Channel</dt><dd><?= h($t['channel'] ?: '—') ?></dd>
            <dt>Asset</dt><dd><?= h($t['asset_label'] ?: '—') ?></dd>
            <dt>Assigned to</dt><dd><?= h(tk_name($t['assigned_to'])) ?></dd>
            <dt>Logged by</dt><dd><?= h(tk_name($t['created_by'])) ?></dd>
            <dt>Created</dt><dd><?= h($t['created_at']) ?></dd>
            <dt>Resolved</dt><dd><?= h($t['resolved_at'] ?: '—') ?> <small>(<?= h(tk_age($t)) ?>)</small></dd>
        </dl>
        <h2 style="margin-top:18px">Description</h2>
        <div class="pre"><?= h($t['description'] ?: '—') ?></div>
        <?php if (trim((string)$t['resolution']) !== ''): ?>
            <h2 style="margin-top:18px">Resolution</h2>
            <div class="pre"><?= h($t['resolution']) ?></div>
        <?php endif; ?>
    </div>

    <div>
        <form method="post" class="card no-print">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <h2>Update</h2>
            <div class="actions" style="margin-bottom:12px">
                <button class="btn ghost" type="submit" name="quick_status" value="In Progress">▶ In Progress</button>
                <button class="btn ghost" type="submit" name="quick_status" value="Resolved" title="Resolution is required before saving">✔ Completed (Resolved)</button>
            </div>
            <div class="grid">
                <div><label>Status</label>
                    <select name="status"><?php foreach (TICKET_STATUSES as $s): ?><option<?= $t['status'] === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select></div>
                <div><label>Assigned to</label>
                    <select name="assigned_to"><option value="">Unassigned</option>
                        <?php foreach ($staff as $u => $n): ?><option value="<?= h($u) ?>"<?= $t['assigned_to'] === $u ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?>
                    </select></div>
                <div class="full"><label>Note / update</label><textarea name="note" style="min-height:80px" placeholder="What was done or found?"></textarea></div>
                <div class="full"><label>Resolution (required for Resolved / Closed)</label><textarea name="resolution" style="min-height:80px"><?= h($t['resolution']) ?></textarea></div>
                <?php if (!empty($t['asset_row_id'])): ?>
                    <div class="full"><label style="font-weight:400"><input type="checkbox" name="restore_asset" value="1" style="width:auto" checked> When Resolved/Closed, restore the asset <strong><?= h($t['asset_label']) ?></strong> to <strong>Active</strong></label></div>
                <?php endif; ?>
            </div>
            <div class="actions" style="margin-top:14px"><button class="btn" type="submit">Save update</button></div>
        </form>

        <div class="card">
            <h2>Timeline</h2>
            <ul class="timeline">
                <?php foreach ($timeline as $e): ?>
                    <li>
                        <strong><?= h(tk_name($e['author'])) ?></strong> <small><?= h(substr($e['created_at'], 0, 16)) ?></small><br>
                        <?php if ($e['kind'] === 'status'): ?>
                            <?= ui_badge($e['old_status'], $e['old_status']) ?> → <?= ui_badge($e['new_status'], $e['new_status']) ?>
                        <?php elseif ($e['kind'] === 'created'): ?>
                            Ticket created
                        <?php endif; ?>
                        <?php if ($e['note'] && $e['kind'] !== 'created'): ?><div class="pre"><?= h($e['note']) ?></div><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>
<?php ui_foot();
