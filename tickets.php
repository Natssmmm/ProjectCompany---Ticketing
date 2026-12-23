<?php
require_once __DIR__ . '/ticket_lib.php';
$me = auth_require();

// Quick status change from the list (Open / In Progress / On Hold).
// Resolved and Closed need a written resolution, so those open the ticket page instead.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        $newStatus = (string)($_POST['status'] ?? '');
        if (!in_array($newStatus, ['Open', 'In Progress', 'On Hold'], true)) {
            throw new InvalidArgumentException('To mark a ticket Resolved or Closed, open it and write the resolution.');
        }
        tk_apply_update((int)($_POST['id'] ?? 0), $me['username'], $newStatus, null, '', '', false);
        flash('success', 'Status updated.');
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    } catch (Throwable $e) {
        error_log('tickets quick status: ' . $e->getMessage());
        flash('error', 'The status could not be updated.');
    }
    header('Location: tickets.php' . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

$f = [
    'q'        => trim((string)($_GET['q'] ?? '')),
    'status'   => (string)($_GET['status'] ?? 'active'),
    'priority' => (string)($_GET['priority'] ?? ''),
    'category' => (string)($_GET['category'] ?? ''),
    'assigned' => (string)($_GET['assigned'] ?? ''),
    'company'  => (string)($_GET['company'] ?? ''),
    'from'     => (string)($_GET['from'] ?? ''),
    'to'       => (string)($_GET['to'] ?? ''),
];
if (isset($_GET['mine'])) { $f['assigned'] = $me['username']; }
$page = max(1, (int)($_GET['page'] ?? 1));

if (isset($_GET['export'])) {
    [$rows] = tk_search($f, 1, 100000);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="tickets-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Ticket', 'Title', 'Category', 'Priority', 'Status', 'Requester', 'Position', 'Department', 'Company', 'Asset', 'Assigned', 'Created', 'Resolved', 'Resolution']);
    foreach ($rows as $r) {
        fputcsv($out, [$r['ticket_no'], $r['title'], $r['category'], $r['priority'], $r['status'], $r['requester_name'], $r['requester_position'],
            $r['requester_department'], $r['requester_company'], $r['asset_label'], tk_name($r['assigned_to']), $r['created_at'], $r['resolved_at'], $r['resolution']]);
    }
    exit;
}

[$rows, $total] = tk_search($f, $page, 15);
$counts = tk_counts();
$pages = max(1, (int)ceil($total / 15));
$staff = tk_assignable();
$qs = function (array $over = []) use ($f) {
    $q = array_merge($f, $over);
    return http_build_query(array_filter($q, fn($v) => $v !== '' && $v !== null));
};

$GLOBALS['ui_hide_logout'] = true;
ui_head('Tickets', 'tickets');
?>
<div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;justify-content:space-between;margin-bottom:14px">
    <div><h1>Maintenance Tickets</h1><small>Employee complaints and repair requests, logged by IT.</small></div>
    <div class="actions">
        <a class="btn ghost" href="?<?= h($qs(['export' => 1])) ?>">⬇️ CSV</a>
        <a class="btn" href="ticket_new.php">➕ New ticket</a>
    </div>
</div>

<div class="chips">
    <a class="chip<?= $f['status'] === 'active' ? ' on' : '' ?>" href="?status=active"><strong><?= $counts['Open'] + $counts['In Progress'] + $counts['On Hold'] ?></strong>Active</a>
    <?php foreach (TICKET_STATUSES as $s): ?>
        <a class="chip<?= $f['status'] === $s ? ' on' : '' ?>" href="?status=<?= urlencode($s) ?>"><strong><?= $counts[$s] ?></strong><?= h($s) ?></a>
    <?php endforeach; ?>
    <a class="chip<?= $f['status'] === '' ? ' on' : '' ?>" href="?status="><strong><?= array_sum($counts) ?></strong>All</a>
</div>

<form method="get" class="card">
    <div class="grid grid4">
        <div class="full" style="grid-column:span 2"><label>Search</label><input type="search" name="q" value="<?= h($f['q']) ?>" placeholder="Ticket no., title, name, asset, department…"></div>
        <div><label>Status</label>
            <select name="status">
                <option value="active"<?= $f['status'] === 'active' ? ' selected' : '' ?>>Active (not closed)</option>
                <option value=""<?= $f['status'] === '' ? ' selected' : '' ?>>All</option>
                <?php foreach (TICKET_STATUSES as $s): ?><option<?= $f['status'] === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Priority</label>
            <select name="priority"><option value="">All</option>
                <?php foreach (TICKET_PRIORITIES as $s): ?><option<?= $f['priority'] === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Category</label>
            <select name="category"><option value="">All</option>
                <?php foreach (TICKET_CATEGORIES as $s): ?><option<?= $f['category'] === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Assigned to</label>
            <select name="assigned"><option value="">Anyone</option><option value="__none"<?= $f['assigned'] === '__none' ? ' selected' : '' ?>>Unassigned</option>
                <?php foreach ($staff as $u => $n): ?><option value="<?= h($u) ?>"<?= $f['assigned'] === $u ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>Company</label>
            <select name="company"><option value="">All</option>
                <?php foreach (TICKET_COMPANIES as $s): ?><option<?= $f['company'] === $s ? ' selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
            </select></div>
        <div><label>From</label><input type="date" name="from" value="<?= h($f['from']) ?>"></div>
        <div><label>To</label><input type="date" name="to" value="<?= h($f['to']) ?>"></div>
    </div>
    <div class="actions" style="margin-top:14px">
        <button class="btn" type="submit">Apply filters</button>
        <a class="btn ghost" href="tickets.php">Reset</a>
        <?php if (!$me['legacy']): ?><a class="btn ghost" href="?mine=1&status=active">My tickets</a><?php endif; ?>
    </div>
</form>

<div class="card">
    <?php if (!$rows): ?>
        <p class="muted">No tickets match the filter. <a href="ticket_new.php">Create a new one</a>.</p>
    <?php else: ?>
    <table>
        <thead><tr><th>Ticket</th><th>Title</th><th>Reported by</th><th>Asset</th><th>Priority</th><th>Status</th><th>Assigned</th><th>Age</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td data-l="Ticket"><a href="ticket_view.php?id=<?= (int)$r['id'] ?>"><strong><?= h($r['ticket_no']) ?></strong></a><br><small><?= h(substr($r['created_at'], 0, 16)) ?></small></td>
                <td data-l="Title"><a href="ticket_view.php?id=<?= (int)$r['id'] ?>"><?= h($r['title']) ?></a><br><small><?= h($r['category']) ?></small></td>
                <td data-l="Reported by"><?= h($r['requester_name']) ?><br><small><?= h(trim(($r['requester_position'] ?? '') . ' ' . ($r['requester_department'] ? '· ' . $r['requester_department'] : ''))) ?></small></td>
                <td data-l="Asset"><?= h($r['asset_label'] ?? '—') ?></td>
                <td data-l="Priority"><?= ui_badge($r['priority'], $r['priority']) ?></td>
                <td data-l="Status">
                    <form method="post" style="margin:0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                        <select name="status" class="status-select" aria-label="Status of <?= h($r['ticket_no']) ?>"
                                onchange="if (['Resolved','Closed'].includes(this.value)) { location.href='ticket_view.php?id=<?= (int)$r['id'] ?>'; } else { this.form.submit(); }">
                            <?php foreach (TICKET_STATUSES as $s): ?>
                                <option<?= $s === $r['status'] ? ' selected' : '' ?>><?= h($s) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </td>
                <td data-l="Assigned"><?= h(tk_name($r['assigned_to'])) ?></td>
                <td data-l="Age"><?= h(tk_age($r)) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="pager">
        <small style="padding:6px 0"><?= number_format($total) ?> ticket(s)</small>
        <?php for ($i = 1; $i <= $pages; $i++): ?>
            <?php if ($i === $page): ?><span class="cur"><?= $i ?></span><?php elseif (abs($i - $page) <= 3 || $i === 1 || $i === $pages): ?><a href="?<?= h($qs(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
</div>
<?php ui_foot();
