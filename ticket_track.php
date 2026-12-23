<?php
require_once __DIR__ . '/ticket_lib.php';
$me = auth_require();

$q = trim((string)($_GET['q'] ?? ''));
$results = [];
if ($q !== '') {
    // Exact ticket no. goes straight to one result; otherwise search by name / asset / title
    [$results] = tk_search(['q' => $q, 'status' => ''], 1, 20);
}
$flow = ['Open', 'In Progress', 'Resolved', 'Closed'];
$counts = tk_counts();

$GLOBALS['ui_hide_logout'] = true;
ui_head('Ticket tracking', 'track');
?>
<h1>Ticket tracking</h1>
<small>Find a ticket by ticket number, employee name, asset tag, or title, and check where it is in the process.</small>

<form method="get" class="card" style="margin-top:14px">
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="hal. TKT-202612-0001 o Melanie o MP0058" style="flex:1;min-width:240px" autofocus>
        <button class="btn" type="submit">Track</button>
    </div>
</form>

<?php if ($q === ''): ?>
    <div class="chips">
        <?php foreach (TICKET_STATUSES as $s): ?>
            <a class="chip" href="tickets.php?status=<?= urlencode($s) ?>"><strong><?= $counts[$s] ?></strong><?= h($s) ?></a>
        <?php endforeach; ?>
    </div>
<?php elseif (!$results): ?>
    <div class="card"><p class="muted">No results for “<?= h($q) ?>”.</p></div>
<?php else: ?>
    <p class="muted"><?= count($results) ?> resulta</p>
    <?php foreach ($results as $t):
        $pos = array_search($t['status'] === 'On Hold' ? 'In Progress' : $t['status'], $flow, true);
        $last = tk_timeline((int)$t['id']);
        $latest = $last[0] ?? null;
    ?>
    <div class="card">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px">
            <div>
                <a href="ticket_view.php?id=<?= (int)$t['id'] ?>"><strong><?= h($t['ticket_no']) ?></strong></a> — <?= h($t['title']) ?><br>
                <small><?= h($t['requester_name']) ?><?= $t['requester_position'] ? ' · ' . h($t['requester_position']) : '' ?><?= $t['asset_label'] ? ' · ' . h($t['asset_label']) : '' ?></small>
            </div>
            <div><?= ui_badge($t['status'], $t['status']) ?> <?= ui_badge($t['priority'], $t['priority']) ?></div>
        </div>
        <div class="steps">
            <?php foreach ($flow as $i => $s): ?>
                <div class="step<?= $i < $pos ? ' done' : ($i === $pos ? ' now' : '') ?>"><?= h($s) ?><?= $s === 'In Progress' && $t['status'] === 'On Hold' ? ' (On Hold)' : '' ?></div>
            <?php endforeach; ?>
        </div>
        <div class="grid grid3">
            <div><small>Assigned</small><br><?= h(tk_name($t['assigned_to'])) ?></div>
            <div><small>Opened / Age</small><br><?= h(substr($t['created_at'], 0, 16)) ?> · <?= h(tk_age($t)) ?></div>
            <div><small>Last update</small><br><?= $latest ? h(substr($latest['created_at'], 0, 16)) . ' — ' . h(tk_name($latest['author'])) : '—' ?></div>
        </div>
        <?php if ($latest && $latest['note']): ?><p class="pre" style="margin-bottom:0"><small>Note:</small> <?= h($latest['note']) ?></p><?php endif; ?>
        <?php if (trim((string)$t['resolution']) !== ''): ?><p class="pre" style="margin-bottom:0"><small>Resolution:</small> <?= h($t['resolution']) ?></p><?php endif; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>
<?php ui_foot();
