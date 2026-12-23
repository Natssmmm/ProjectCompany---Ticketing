<?php
require_once __DIR__ . '/i18n.php';
// Public maintenance / complaint form. No login required.
// Creates a ticket that IT staff and Super IT see in the Tickets module.
require_once __DIR__ . '/ticket_lib.php';

$success = '';
$error = '';
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $old = $_POST;
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        // Honeypot field (hidden from people). Bots fill it in; pretend success.
        $success = 'Report sent. Thank you!';
    } else {
        // Only fields safe for public use. No status changes or staff assignment.
        $data = [
            'requester_name'       => $_POST['requester_name'] ?? '',
            'requester_position'   => $_POST['requester_position'] ?? '',
            'requester_contact'    => $_POST['requester_contact'] ?? '',
            'requester_department' => $_POST['requester_department'] ?? '',
            'requester_company'    => $_POST['requester_company'] ?? '',
            'channel'              => 'Walk-in',
            'title'                => $_POST['title'] ?? '',
            'description'          => $_POST['description'] ?? '',
            'category'             => $_POST['category'] ?? 'Other',
            'priority'             => $_POST['priority'] ?? 'Medium',
            'asset_row_id'         => $_POST['asset_row_id'] ?? '',
        ];
        try {
            $res = tk_create($data, 'Public form');
            $success = 'Report sent. Ticket no.: ' . $res['ticket_no'] . '. The IT team will attend to it.';
            $sentTicketNo = $res['ticket_no'];
            $old = [];
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('report_issue: ' . $e->getMessage());
            $error = 'The report could not be sent. Please try again later.';
        }
    }
}

$v = fn($k, $d = '') => h($old[$k] ?? $d);
$sel = fn($k, $val, $d = '') => (($old[$k] ?? $d) === $val) ? ' selected' : '';

// Asset list for the dropdown. Only the ID, tag, category and model are shown to the public;
// staff names and asset status are not exposed on this page.
try {
    $assetOptions = tk_db()->query('SELECT id, asset_id, asset_tag, category, model FROM assets ORDER BY asset_id')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('report_issue assets: ' . $e->getMessage());
    $assetOptions = [];
}
?>
<!doctype html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Report a Problem - BESTCHOICE PACKAGING INC.</title>
<style>
  :root { color-scheme: dark; --bg:#0f1a14; --surface:rgba(11,24,42,0.95); --text:#eef8f1; --muted:#a9c3b3; --accent:#34b35a; --border:rgba(120,190,140,0.18); --danger:#ff5f78; --ok:#69dc8f; }
  * { box-sizing:border-box; }
  body { margin:0; min-height:100vh; font-family: Inter, system-ui, 'Segoe UI', sans-serif; color:var(--text); background: linear-gradient(180deg, #0f2418 0%, #0a1711 100%); padding:20px; }
  .wrap { max-width:720px; margin:24px auto; background:var(--surface); border:1px solid var(--border); border-radius:20px; padding:28px; }
  h1 { margin:0 0 6px; font-size:1.7rem; }
  .sub { color:var(--muted); margin:0 0 20px; line-height:1.6; }
  .grid { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
  .full { grid-column:1 / -1; }
  label { display:block; font-weight:600; margin-bottom:6px; font-size:0.92rem; }
  input, select, textarea { width:100%; padding:12px 14px; border-radius:12px; border:1px solid var(--border); background:rgba(15,33,68,0.88); color:var(--text); font:inherit; }
  textarea { min-height:110px; resize:vertical; }
  .btn { margin-top:18px; width:100%; padding:14px; border:none; border-radius:999px; background:linear-gradient(135deg,#34b35a,#0f7dff); color:#020617; font-weight:800; font-size:1rem; cursor:pointer; }
  .msg { padding:14px 16px; border-radius:12px; margin-bottom:16px; }
  .msg.ok { background:rgba(105,220,143,0.12); color:var(--ok); border:1px solid rgba(105,220,143,0.3); }
  .msg.err { background:rgba(255,95,120,0.12); color:#ffb4c4; border:1px solid rgba(255,95,120,0.3); }
  .hp { position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden; }
  .back { display:inline-block; margin-top:18px; color:var(--accent); text-decoration:none; }
  .modal-overlay { position:fixed; inset:0; background:rgba(2,8,20,0.7); display:none; align-items:center; justify-content:center; padding:20px; z-index:50; }
  .modal-overlay.open { display:flex; }
  .modal { width:100%; max-width:420px; background:var(--surface); border:1px solid var(--border); border-radius:20px; padding:28px; text-align:center; box-shadow:0 20px 60px rgba(0,0,0,0.4); }
  .modal h2 { margin:0 0 8px; font-size:1.4rem; color:var(--ok); }
  .modal p { color:var(--muted); line-height:1.6; margin:0 0 14px; }
  .ticket-no { font-size:1.6rem; font-weight:800; letter-spacing:1px; padding:14px; border-radius:14px; border:1px dashed var(--accent); background:rgba(52,179,90,0.08); color:var(--text); user-select:all; }
  .modal-actions { display:flex; gap:10px; margin-top:20px; }
  .modal-actions a, .modal-actions button { flex:1; padding:12px; border-radius:999px; font-weight:800; font-size:.95rem; font-family:inherit; cursor:pointer; text-align:center; text-decoration:none; }
  .modal-actions .primary { border:none; background:linear-gradient(135deg,#34b35a,#0f7dff); color:#020617; }
  .modal-actions .secondary { border:1px solid var(--border); background:var(--surface); color:var(--text); }
  [data-theme="light"] { color-scheme: light; --bg:#F7F8F4; --surface:#F7F8F4; --text:#1f3326; --muted:#4a6785; --accent:#218838; --border:rgba(33,136,56,0.22); }
  [data-theme="light"] body { background: linear-gradient(180deg, #f6fbf7 0%, #e2f0fc 100%); }
  [data-theme="light"] input, [data-theme="light"] select, [data-theme="light"] textarea { background:#f4f9ff; }
  [data-theme="light"] .back { color:#0b5394; }
  .theme-toggle-fixed { position:fixed; top:14px; right:14px; z-index:10; padding:9px 16px; border-radius:999px; cursor:pointer; border:1px solid var(--border); background:var(--surface); color:var(--text); font-weight:700; font-size:.88rem; font-family:inherit; }
  @media (max-width:640px) { .grid { grid-template-columns:1fr; } .wrap { padding:20px; } }
</style>
</head>
<body>
<div class="wrap">
  <h1>Report a Problem / Maintenance</h1>
  <p class="sub">Describe the problem with a computer, printer, network, or account. The IT team will see it right away.</p>

  <?php if ($success && empty($sentTicketNo)): ?><div class="msg ok"><?= h($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="msg err"><?= h($error) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1"></label></div>
    <div class="grid">
      <div><label for="requester_name">Name *</label><input id="requester_name" name="requester_name" required value="<?= $v('requester_name') ?>"></div>
      <div><label for="requester_position">Position</label><input id="requester_position" name="requester_position" value="<?= $v('requester_position') ?>"></div>
      <div><label for="requester_contact">Contact (phone / Viber)</label><input id="requester_contact" name="requester_contact" value="<?= $v('requester_contact') ?>"></div>
      <div><label for="requester_department">Department</label>
        <select id="requester_department" name="requester_department"><option value="">—</option>
          <?php foreach (TICKET_DEPARTMENTS as $d): ?><option<?= $sel('requester_department', $d) ?>><?= h($d) ?></option><?php endforeach; ?>
        </select></div>
      <div><label for="requester_company">Company</label>
        <select id="requester_company" name="requester_company"><option value="">—</option>
          <?php foreach (TICKET_COMPANIES as $d): ?><option<?= $sel('requester_company', $d) ?>><?= h($d) ?></option><?php endforeach; ?>
        </select></div>
      <div><label for="category">Type of problem</label>
        <select id="category" name="category"><?php foreach (TICKET_CATEGORIES as $d): ?><option<?= $sel('category', $d) ?>><?= h($d) ?></option><?php endforeach; ?></select></div>
      <div class="full"><label for="asset_row_id">Asset (optional)</label>
        <select id="asset_row_id" name="asset_row_id"><option value="">— None / not sure —</option>
          <?php foreach ($assetOptions as $a):
              $label = $a['asset_id'] . ($a['asset_tag'] && $a['asset_tag'] !== $a['asset_id'] ? ' / ' . $a['asset_tag'] : '')
                     . ' — ' . ($a['category'] ?: 'Device') . ($a['model'] ? ' ' . $a['model'] : ''); ?>
            <option value="<?= (int)$a['id'] ?>"<?= $sel('asset_row_id', (string)$a['id']) ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="full"><label for="title">Short description *</label><input id="title" name="title" required maxlength="200" placeholder="e.g. PC won't turn on" value="<?= $v('title') ?>"></div>
      <div class="full"><label for="description">Details</label><textarea id="description" name="description" placeholder="What is happening, when it started, error message if any"><?= $v('description') ?></textarea></div>
      <div><label for="priority">How urgent *</label>
        <select id="priority" name="priority" required>
          <option value=""<?= (($old['priority'] ?? '') === '') ? ' selected' : '' ?> disabled>— Select urgency —</option>
          <?php foreach (TICKET_PRIORITIES as $d): ?><option<?= $sel('priority', $d) ?>><?= h($d) ?></option><?php endforeach; ?>
        </select></div>
    </div>
    <button class="btn" type="submit">Send report</button>
  </form>
  <a class="back" href="public_track.php">Track my report</a> · <a class="back" href="landing_page.php">← Back to home</a>
</div>
<?php if (!empty($sentTicketNo)): ?>
<div class="modal-overlay open" id="ticketModal" role="dialog" aria-modal="true" aria-labelledby="ticketModalTitle">
  <div class="modal">
    <h2 id="ticketModalTitle">Report sent!</h2>
    <p>Your tracking number is below. Please save or write it down so you can check the progress of your report.</p>
    <div class="ticket-no"><?= h($sentTicketNo) ?></div>
    <div class="modal-actions">
      <a class="primary" href="public_track.php?no=<?= urlencode($sentTicketNo) ?>">Track my report</a>
      <button type="button" class="secondary" id="closeTicketModal">Close</button>
    </div>
  </div>
</div>
<script>
(function () {
  var m = document.getElementById('ticketModal');
  document.getElementById('closeTicketModal').addEventListener('click', function () { m.classList.remove('open'); });
  m.addEventListener('click', function (e) { if (e.target === m) m.classList.remove('open'); });
})();
</script>
<?php endif; ?>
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
