<?php
require_once __DIR__ . '/i18n.php';
// Public ticket tracking for people who sent a report (no login needed).
// The reporter must enter BOTH the ticket number and the name used in the report,
// so one ticket number alone does not reveal anything.
require_once __DIR__ . '/ticket_lib.php';

$flow = ['Open', 'In Progress', 'Resolved', 'Closed'];
$ticketNo = strtoupper(trim((string)($_GET['no'] ?? $_POST['no'] ?? '')));
$name = trim((string)($_POST['name'] ?? ''));
$ticket = null;
$updates = [];
$error = '';
$searched = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $searched = true;
    if ($ticketNo === '' || $name === '') {
        $error = 'Please enter both your ticket number and the name you used in the report.';
    } else {
        try {
            $st = tk_db()->prepare('SELECT * FROM tickets WHERE ticket_no = ? AND LOWER(TRIM(requester_name)) = LOWER(?) LIMIT 1');
            $st->execute([$ticketNo, $name]);
            $ticket = $st->fetch(PDO::FETCH_ASSOC) ?: null;
            if (!$ticket) {
                $error = 'No ticket matched that ticket number and name. Please check and try again.';
            } else {
                // Only status changes and notes are shown. Staff names and internal details are not.
                $u = tk_db()->prepare("SELECT created_at, kind, new_status, note FROM ticket_updates WHERE ticket_id = ? AND kind IN ('created','status','note') ORDER BY created_at DESC, id DESC");
                $u->execute([(int)$ticket['id']]);
                $updates = $u->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Throwable $e) {
            error_log('public_track: ' . $e->getMessage());
            $error = 'The ticket could not be checked right now. Please try again later.';
        }
    }
}

$pos = $ticket ? array_search($ticket['status'] === 'On Hold' ? 'In Progress' : $ticket['status'], $flow, true) : false;
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Track My Report - BESTCHOICE PACKAGING INC.</title>
<style>
  :root { color-scheme: dark; --bg:#0f1a14; --surface:rgba(11,24,42,0.95); --text:#eef8f1; --muted:#a9c3b3; --accent:#34b35a; --border:rgba(120,190,140,0.18); --danger:#ff5f78; --ok:#69dc8f; }
  * { box-sizing:border-box; }
  body { margin:0; min-height:100vh; font-family: Inter, system-ui, 'Segoe UI', sans-serif; color:var(--text); background: linear-gradient(180deg, #0f2418 0%, #0a1711 100%); padding:20px; }
  .wrap { max-width:720px; margin:24px auto; background:var(--surface); border:1px solid var(--border); border-radius:20px; padding:28px; }
  h1 { margin:0 0 6px; font-size:1.7rem; }
  .sub { color:var(--muted); margin:0 0 20px; line-height:1.6; }
  label { display:block; font-weight:600; margin-bottom:6px; font-size:0.92rem; }
  input { width:100%; padding:12px 14px; border-radius:12px; border:1px solid var(--border); background:rgba(15,33,68,0.88); color:var(--text); font:inherit; }
  .grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
  .btn { margin-top:18px; width:100%; padding:14px; border:none; border-radius:999px; background:linear-gradient(135deg,#34b35a,#0f7dff); color:#020617; font-weight:800; font-size:1rem; cursor:pointer; }
  .msg { padding:14px 16px; border-radius:12px; margin:16px 0; }
  .msg.err { background:rgba(255,95,120,0.12); color:#ffb4c4; border:1px solid rgba(255,95,120,0.3); }
  .card { margin-top:20px; padding:20px; border:1px solid var(--border); border-radius:16px; background:rgba(15,33,68,0.5); }
  .steps { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin:14px 0; }
  .step { text-align:center; padding:10px 6px; border-radius:10px; border:1px solid var(--border); color:var(--muted); font-size:.85rem; font-weight:600; }
  .step.done { color:var(--ok); border-color:rgba(105,220,143,0.4); }
  .step.now { color:#020617; background:linear-gradient(135deg,#34b35a,#0f7dff); border-color:transparent; }
  .muted { color:var(--muted); font-size:.9rem; }
  .upd { padding:10px 0; border-top:1px solid var(--border); }
  .back { display:inline-block; margin-top:18px; color:var(--accent); text-decoration:none; }
  [data-theme="light"] { color-scheme: light; --bg:#F7F8F4; --surface:#F7F8F4; --text:#1f3326; --muted:#4a6785; --accent:#218838; --border:rgba(33,136,56,0.22); }
  [data-theme="light"] body { background: linear-gradient(180deg, #f6fbf7 0%, #e2f0fc 100%); }
  [data-theme="light"] input { background:#f4f9ff; }
  [data-theme="light"] .card { background:#f4f9ff; }
  [data-theme="light"] .back { color:#0b5394; }
  .theme-toggle-fixed { position:fixed; top:14px; right:14px; z-index:10; padding:9px 16px; border-radius:999px; cursor:pointer; border:1px solid var(--border); background:var(--surface); color:var(--text); font-weight:700; font-size:.88rem; font-family:inherit; }
  @media (max-width:640px) { .grid { grid-template-columns:1fr; } .wrap { padding:20px; } .steps { grid-template-columns:repeat(2,1fr); } }
</style>
</head>
<body>
<div class="wrap">
  <h1>Track My Report</h1>
  <p class="sub">Enter the ticket number you received after sending your report, and the name you used in it. You will see the current status of your problem.</p>

  <?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="grid">
      <div><label for="no">Ticket number *</label><input id="no" name="no" required placeholder="e.g. TKT-202612-0001" value="<?= h($ticketNo) ?>"></div>
      <div><label for="name">Name used in the report *</label><input id="name" name="name" required value="<?= h($name) ?>"></div>
    </div>
    <button class="btn" type="submit">Check status</button>
  </form>

  <?php if ($ticket): ?>
    <div class="card">
      <strong><?= h($ticket['ticket_no']) ?></strong> — <?= h($ticket['title']) ?><br>
      <span class="muted">Priority: <?= h($ticket['priority']) ?> · Opened: <?= h(substr($ticket['created_at'], 0, 16)) ?></span>
      <div class="steps">
        <?php foreach ($flow as $i => $s): ?>
          <div class="step<?= ($pos !== false && $i < $pos) ? ' done' : (($pos !== false && $i === $pos) ? ' now' : '') ?>"><?= h($s) ?></div>
        <?php endforeach; ?>
      </div>
      <p><strong>Current status:</strong> <?= h($ticket['status']) ?><?= $ticket['status'] === 'On Hold' ? ' (on hold)' : '' ?></p>
      <?php if (trim((string)$ticket['resolution']) !== ''): ?>
        <p><strong>Resolution:</strong><br><?= nl2br(h($ticket['resolution'])) ?></p>
      <?php endif; ?>
      <?php if ($updates): ?>
        <p class="muted" style="margin-bottom:4px">Updates</p>
        <?php foreach ($updates as $up): ?>
          <div class="upd">
            <small class="muted"><?= h(substr($up['created_at'], 0, 16)) ?></small><br>
            <?php if ($up['kind'] === 'status' && $up['new_status']): ?><strong>Status: <?= h($up['new_status']) ?></strong><?php endif; ?>
            <?php if (!empty($up['note'])): ?><?= nl2br(h($up['note'])) ?><?php endif; ?>
            <?php if ($up['kind'] === 'created'): ?>Report received.<?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <a class="back" href="landing_page.php">← Back to home</a>
</div>
<div style="position:fixed;right:14px;bottom:14px;display:flex;gap:8px;align-items:center;z-index:10;"><?= i18n_selector() ?><button id="themeToggle" type="button" class="theme-toggle-fixed" style="position:static">🌙 Dark</button></div>
<script>
(function () {
  var root = document.documentElement;
  var btn = document.getElementById('themeToggle');
  var saved = null;
  try { saved = localStorage.getItem('app-theme'); } catch (e) {}
  function apply(theme) {
    root.setAttribute('data-theme', theme);
    btn.textContent = theme === 'dark' ? '☀️ ' + (window.t ? window.t('Light') : 'Light') : '🌙 ' + (window.t ? window.t('Dark') : 'Dark');
  }
  apply(saved === 'light' ? 'light' : 'dark');
  btn.addEventListener('click', function () {
    var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    apply(next);
    try { localStorage.setItem('app-theme', next); } catch (e) {}
  });
})();
</script>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
