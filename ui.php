<?php
require_once __DIR__ . '/i18n.php';
/** ui.php -- shared layout for the tickets / account pages (matches the system's dark/light theme). */

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function ui_badge(string $text, string $kind): string {
    return '<span class="badge b-' . h(strtolower(preg_replace('/[^a-z]+/i', '-', $kind))) . '">' . h($text) . '</span>';
}

function ui_head(string $title, string $active = ''): void {
    $u = auth_current();
    $links = [
        'tickets' => ['tickets.php',       '🎫 Tickets'],
        'new'     => ['ticket_new.php',    '➕ New ticket'],
        'track'   => ['ticket_track.php',  '🔎 Tracking'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($title) ?> - IT Asset Monitoring Management</title>
<style>
:root{color-scheme:dark;--company-green:#218838;--company-green-dark:#176b2c;--company-yellow:#f4c542;--company-white:#F7F8F4;--bg:#0f1a14;--surface:#14231b;--surface-2:#193026;--text:#eef8f1;--muted:#adc2b4;--primary:var(--company-green);--primary-ink:#ffffff;--border:rgba(120,190,140,.2);--danger:#d9535f;--ok:#4fcb78;--warn:#f4c542;--shadow:0 24px 70px rgba(2,20,10,.35);--sidebar-bg:linear-gradient(180deg,#176b2c 0%,#114f22 100%);--sidebar-border:rgba(255,255,255,.14);--sidebar-text:#f3fbf5;--sidebar-active:rgba(244,197,66,.22);--sidebar-hover:rgba(255,255,255,.10)}
[data-theme="light"]{color-scheme:light;--company-green:#218838;--company-green-dark:#176b2c;--company-yellow:#f4c542;--company-white:#F7F8F4;--bg:#F7F8F4;--surface:#F7F8F4;--surface-2:#F1F3ED;--text:#1f3326;--muted:#5f7467;--primary:var(--company-green);--primary-ink:#ffffff;--border:#d8e6da;--danger:#c94b59;--ok:#218838;--warn:#c99700;--shadow:0 20px 60px rgba(23,107,44,.10);--sidebar-bg:linear-gradient(180deg,#1f8a3d 0%,#176b2c 100%);--sidebar-border:rgba(255,255,255,.18);--sidebar-text:#f6fff8;--sidebar-active:rgba(244,197,66,.24);--sidebar-hover:rgba(255,255,255,.12)}
*{box-sizing:border-box}
body{margin:0;font-family:"Segoe UI",Tahoma,Geneva,Verdana,sans-serif;background:var(--bg);color:var(--text);min-height:100vh}
a{color:inherit}
.wrap{max-width:1180px;margin:0 auto;padding:20px}
.app-shell{display:grid;grid-template-columns:280px minmax(0,1fr);min-height:100vh;transition:grid-template-columns .28s ease}
.app-shell:not(.expanded){grid-template-columns:88px minmax(0,1fr)}
.sidebar{background:var(--sidebar-bg);border-right:1px solid var(--sidebar-border);padding:22px 16px;position:sticky;top:0;align-self:start;min-height:100vh;overflow-x:hidden;overflow-y:auto;transition:padding .28s ease}
.app-shell:not(.expanded) .sidebar{padding:22px 10px}
.sidebar-toggle{margin:0 auto 16px;background:rgba(255,255,255,.10);border:1px solid rgba(255,255,255,.22);color:#f4fff7;width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;cursor:pointer;transition:transform .2s ease,background .2s ease;flex:0 0 auto}
.sidebar-toggle:hover{background:rgba(52,179,90,.16);transform:translateY(-1px)}
.brand{display:flex;align-items:center;gap:14px;font-size:1rem;font-weight:700;margin-bottom:18px;padding:10px 12px;border-radius:20px;background:rgba(255,255,255,.06);box-shadow:0 24px 70px rgba(0,0,0,.18);border:1px solid rgba(52,179,90,.16);min-width:0;transition:padding .28s ease,gap .28s ease,margin .28s ease}
.brand-text{display:flex;flex-direction:column;align-items:flex-start;gap:2px;overflow:hidden;min-width:0;max-width:220px;transition:opacity .25s ease,max-width .28s ease}
.brand-text .title{letter-spacing:.24em;text-transform:uppercase;font-size:1.1rem;font-weight:900;color:#ffffff;white-space:nowrap;text-shadow:0 2px 10px rgba(0,0,0,.18)}
.brand-text .subtitle{font-size:.8rem;opacity:.95;margin-top:4px;color:#f2d57a;white-space:nowrap}
.brand-logo{width:88px;height:88px;min-width:88px;aspect-ratio:1/1;border-radius:22px;overflow:hidden;background:rgba(255,255,255,.10);display:grid;place-items:center;border:1px solid rgba(255,255,255,.24);box-shadow:0 18px 34px rgba(0,0,0,.20);flex:0 0 auto;transition:width .28s ease,height .28s ease,min-width .28s ease,border-radius .28s ease,padding .28s ease,margin .28s ease}
.brand-logo img{width:82%;height:82%;object-fit:contain;display:block;aspect-ratio:1/1}
.app-shell:not(.expanded) .brand{justify-content:center;padding:8px 4px;gap:0;margin-bottom:14px}
.app-shell:not(.expanded) .brand-logo{width:52px;height:52px;min-width:52px;border-radius:14px}
.app-shell:not(.expanded) .brand-text,.app-shell:not(.expanded) .nav-text,.app-shell:not(.expanded) .sidebar-note{display:none}
.app-shell:not(.expanded) .sidebar-toggle{justify-content:center;margin:0 auto 16px}
.nav-list{display:flex;flex-direction:column;gap:10px;margin-top:10px}
.nav-item{padding:14px 16px;border-radius:16px;color:var(--sidebar-text);display:flex;align-items:center;gap:12px;transition:transform .22s ease,background .22s ease,box-shadow .22s ease,padding .22s ease,gap .22s ease;text-decoration:none;min-width:0}
.nav-item:hover{background:var(--sidebar-hover);color:#fff;transform:translateY(-1px)}
.nav-item.active{background:var(--sidebar-active);color:#fff;box-shadow:0 14px 30px rgba(23,148,255,.16)}
.nav-icon{font-size:1.1rem;width:24px;min-width:24px;text-align:center;display:inline-flex;align-items:center;justify-content:center;line-height:1;flex:0 0 24px}
.nav-icon svg{width:20px;height:20px;display:block}
.nav-text{display:inline-flex;align-items:center;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.nav-item-itarp{margin-top:12px;background:rgba(244,197,66,.16);border:1px solid rgba(244,197,66,.42);color:#ffe28a}
.nav-item-itarp:hover{background:rgba(244,197,66,.24);color:#fff4bf}
.nav-item-itarp.active{background:rgba(67,168,91,.28);border-color:#f4c542;color:#f7f8f4}
.nav-item-itarp:focus-visible{outline:2px solid #f4c542;outline-offset:2px}
.app-shell:not(.expanded) .nav-item{justify-content:center;padding:12px 10px;gap:0}
.app-shell:not(.expanded) .nav-item-itarp{width:44px;min-width:44px;padding-left:0;padding-right:0;margin-left:auto;margin-right:auto}
.sidebar-note{margin-top:18px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.16);color:var(--sidebar-text);padding:14px;border-radius:14px;font-size:.9rem}
.main{padding:24px 28px;min-width:0}
.topbar{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:22px;flex-wrap:wrap}
.topbar>div:first-child{min-width:0;flex:1 1 320px}
.topbar-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:flex-end;margin-left:auto}
[data-theme="light"] .brand{background:rgba(255,255,255,.12);border-color:rgba(255,255,255,.2);box-shadow:0 18px 40px rgba(0,0,0,.10)}
[data-theme="light"] .sidebar-toggle{background:rgba(255,255,255,.14);border-color:rgba(255,255,255,.28);color:#ffffff}
[data-theme="light"] .brand-text .title{color:#ffffff;background:none;-webkit-background-clip:initial;background-clip:initial}
[data-theme="light"] .brand-text .subtitle{color:#ffe28a}
[data-theme="light"] .nav-item:hover,[data-theme="light"] .nav-item.active{color:#ffffff}
[data-theme="light"] .nav-item-itarp{color:#ffe28a}
@media (max-width:980px){.app-shell,.app-shell:not(.expanded){grid-template-columns:1fr}.sidebar{position:relative;min-height:auto;height:auto}.app-shell:not(.expanded) .brand-text,.app-shell:not(.expanded) .nav-text,.app-shell:not(.expanded) .sidebar-note{display:initial}.app-shell:not(.expanded) .nav-item{justify-content:flex-start;padding:14px 16px;gap:12px}.app-shell:not(.expanded) .brand{justify-content:flex-start;padding:10px 12px;gap:14px}.main{padding:18px}}
@media (max-width:640px){.main{padding:14px}.topbar h1{font-size:1.35rem}.topbar-actions{width:100%;justify-content:flex-start}.brand-logo{width:72px;height:72px;min-width:72px}.app-shell:not(.expanded) .brand-logo{width:72px;height:72px;min-width:72px}}
.topnav{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:18px}
.topnav .sp{flex:1}
.topnav a,.btn,button.btn{display:inline-block;background:var(--primary);color:var(--primary-ink);padding:9px 14px;border-radius:999px;text-decoration:none;border:0;cursor:pointer;font-weight:700;font-size:.92rem;font-family:inherit}
.topnav a.nav{background:var(--surface-2);color:var(--text);border:1px solid var(--border)}
.topnav a.nav.on{background:var(--primary);color:var(--primary-ink)}
.topnav a.av-link{display:inline-flex;align-items:center;gap:8px;background:transparent;color:var(--text);border:0;padding:0 4px;border-radius:0;font-size:.92rem}
.topnav a.av-link .av-name{white-space:nowrap}
.btn.ghost{background:transparent;color:var(--company-green);border:1px solid rgba(33,136,56,.45)} .btn.ghost:hover{background:rgba(33,136,56,.08)}
.btn.danger{background:var(--danger);color:#fff}
.btn.sm{padding:6px 11px;font-size:.82rem}
.card{background:var(--surface);border:1px solid var(--border);border-radius:18px;box-shadow:var(--shadow);padding:20px;margin-bottom:18px}
h1{margin:0 0 4px;font-size:1.6rem} h2{margin:0 0 12px;font-size:1.15rem}
.muted{color:var(--muted)} small{color:var(--muted)}
.grid{display:grid;gap:14px;grid-template-columns:repeat(2,minmax(0,1fr))} .grid3{grid-template-columns:repeat(3,minmax(0,1fr))} .grid4{grid-template-columns:repeat(4,minmax(0,1fr))}
.full{grid-column:1/-1}
label{display:block;margin-bottom:5px;font-weight:700;font-size:.92rem}
input,select,textarea{width:100%;padding:11px 13px;border:1px solid var(--border);border-radius:12px;background:var(--surface-2);color:var(--text);font-family:inherit;font-size:.95rem}
textarea{min-height:110px;resize:vertical}
table{width:100%;border-collapse:collapse}
th,td{padding:11px 10px;border-bottom:1px solid var(--border);text-align:left;vertical-align:top;font-size:.93rem}
th{background:var(--surface-2);font-size:.82rem;text-transform:uppercase;letter-spacing:.04em;color:var(--muted)}
tr:hover td{background:rgba(33,136,56,.05)}
.msg{padding:12px 15px;border-radius:12px;margin-bottom:14px;border:1px solid}
.msg.ok{background:rgba(33,136,56,.10);border-color:rgba(33,136,56,.35)} .msg.err{background:rgba(217,83,95,.10);border-color:rgba(217,83,95,.35)}
.badge{display:inline-block;padding:4px 10px;border-radius:999px;font-size:.78rem;font-weight:700;white-space:nowrap}
.b-open{background:rgba(33,136,56,.14);color:#4fcb78}.b-in-progress{background:rgba(244,197,66,.18);color:var(--warn)}
.b-on-hold{background:rgba(160,170,190,.2);color:var(--muted)}.b-resolved{background:rgba(105,220,143,.18);color:var(--ok)}
.b-closed{background:rgba(120,130,150,.2);color:var(--muted)}
.b-low{background:rgba(160,170,190,.18);color:var(--muted)}.b-medium{background:rgba(33,136,56,.14);color:#4fcb78}
.b-high{background:rgba(255,160,60,.2);color:#ffa94d}.b-critical{background:rgba(255,95,120,.22);color:var(--danger)}
.chips{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px}
.chip{display:block;padding:12px 16px;border-radius:14px;background:var(--surface-2);border:1px solid var(--border);text-decoration:none;min-width:110px}
.chip strong{display:block;font-size:1.5rem} .chip.on{outline:2px solid var(--primary); box-shadow:0 0 0 3px rgba(244,197,66,.18)}
.steps{display:flex;gap:0;margin:14px 0}
.step{flex:1;text-align:center;font-size:.8rem;color:var(--muted);position:relative;padding-top:22px}
.step:before{content:"";position:absolute;top:6px;left:0;right:0;height:3px;background:var(--border)}
.step:after{content:"";position:absolute;top:0;left:50%;margin-left:-7px;width:14px;height:14px;border-radius:50%;background:var(--border)}
.step.done{color:var(--text)} .step.done:before,.step.done:after{background:var(--ok)}
.step.now{color:var(--text);font-weight:700} .step.now:after{background:var(--primary);box-shadow:0 0 0 4px rgba(33,136,56,.20)}
.timeline{list-style:none;margin:0;padding:0}
.timeline li{padding:0 0 14px 18px;border-left:2px solid var(--border);margin-left:6px;position:relative}
.timeline li:before{content:"";position:absolute;left:-6px;top:4px;width:10px;height:10px;border-radius:50%;background:var(--primary);box-shadow:0 0 0 3px rgba(244,197,66,.18)}
.kv{display:grid;grid-template-columns:150px 1fr;gap:6px 12px} .kv dt{color:var(--muted)} .kv dd{margin:0}
.pre{white-space:pre-wrap}
.actions{display:flex;flex-wrap:wrap;gap:8px}
.pager{display:flex;gap:6px;flex-wrap:wrap;margin-top:14px}
.pager a,.pager span{padding:6px 11px;border-radius:10px;border:1px solid var(--border);text-decoration:none}
.pager .cur{background:var(--primary);color:var(--primary-ink)}
@media(max-width:820px){.grid,.grid3,.grid4{grid-template-columns:1fr}.kv{grid-template-columns:1fr}table,thead,tbody,tr,th,td{display:block}thead{display:none}tr{border:1px solid var(--border);border-radius:12px;margin-bottom:10px;padding:6px}td{border:0;padding:5px 8px}td[data-l]:before{content:attr(data-l) ": ";color:var(--muted);font-weight:700}}
.nav-drop{position:relative;display:inline-block}
.topnav summary.nav{list-style:none;display:inline-block;padding:9px 14px;border-radius:999px;background:var(--surface-2);color:var(--text);border:1px solid var(--border);font-weight:700;font-size:.92rem;cursor:pointer}
.topnav summary.nav::-webkit-details-marker{display:none}
.topnav summary.nav.on{background:var(--primary);color:var(--primary-ink)}
.nav-menu{position:absolute;top:calc(100% + 6px);right:0;min-width:270px;background:var(--surface);border:1px solid var(--border);border-radius:14px;box-shadow:var(--shadow);padding:6px;z-index:50}
.topnav .nav-menu a{display:block;background:transparent;color:var(--text);border:0;padding:10px 12px;border-radius:10px;font-weight:700;font-size:.92rem}
.topnav .nav-menu a:hover{background:var(--surface-2)}
.topnav .nav-menu a small{display:block;font-weight:400;color:var(--muted);font-size:.8rem}
.topnav .lang-select{width:auto;min-width:130px;padding:8px 12px;border-radius:999px}
@media print{.topnav,.no-print{display:none!important}body{background:#fff;color:#000}}
/* Desktop navigation stays expanded; mobile uses a slide-in drawer. */
.app-shell{grid-template-columns:248px minmax(0,1fr)!important}
.app-shell:not(.expanded) .brand{justify-content:flex-start;padding:10px 12px;gap:14px;margin-bottom:18px}
.app-shell:not(.expanded) .brand-logo{width:72px;height:72px;min-width:72px}
.app-shell:not(.expanded) .brand-text,.app-shell:not(.expanded) .nav-text,.app-shell:not(.expanded) .sidebar-note{display:initial}
.app-shell:not(.expanded) .nav-item{justify-content:flex-start;padding:12px;gap:10px}
.sidebar-toggle{position:fixed;left:12px;top:12px;z-index:1004;display:none}
.app-shell.mobile-nav-open .sidebar{transform:translateX(0)}
@media(max-width:980px){.app-shell{display:block!important}.sidebar{position:fixed;top:0;bottom:0;left:0;width:min(288px,86vw);height:100dvh;min-height:100dvh;z-index:1002;transform:translateX(-105%);transition:transform .24s ease;padding:18px 14px}.app-shell.mobile-nav-open .sidebar{transform:translateX(0)}.app-shell::before{content:"";position:fixed;inset:0;z-index:1001;background:rgba(5,18,10,.56);opacity:0;visibility:hidden;transition:opacity .24s ease,visibility .24s ease}.app-shell.mobile-nav-open::before{opacity:1;visibility:visible}.sidebar-toggle{display:flex}.main{padding:18px}}
@media(max-width:640px){.main{padding:14px}.grid,.grid3,.grid4{grid-template-columns:minmax(0,1fr)}}
</style>
<script>
// Same behavior as the other pages: do not redirect to landing.php when coming from an in-app link
document.addEventListener('click',function(e){var a=e.target.closest('a');if(!a)return;var h=a.getAttribute('href')||'';
if(!h||/^(https?:|mailto:|#|javascript:)/.test(h))return;try{sessionStorage.setItem('app_nav_next','1')}catch(_){}} ,true);
document.addEventListener('submit',function(){try{sessionStorage.setItem('app_nav_next','1')}catch(_){}},true);
</script>
</head>
<body>
<div class="app-shell" id="appShell">
    <aside class="sidebar">
        <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar" type="button">☰</button>
        <div class="brand">
            <div class="brand-logo">
                <img src="images/BCP.png" alt="Best Choice Logo">
            </div>
            <div class="brand-text">
                <div class="title">Best Choice</div>
                <div class="subtitle">IT Asset Monitoring</div>
            </div>
        </div>
        <nav class="nav-list">
            <a class="nav-item" href="monitoring_index.php"><span class="nav-icon">📊</span><span class="nav-text">Dashboard</span></a>
            <a class="nav-item<?= $active === 'tickets' ? ' active' : '' ?>" href="tickets.php"><span class="nav-icon">🎫</span><span class="nav-text">Tickets</span></a>
            <a class="nav-item<?= $active === 'new' ? ' active' : '' ?>" href="ticket_new.php"><span class="nav-icon">＋</span><span class="nav-text">New Ticket</span></a>
            <a class="nav-item<?= $active === 'track' ? ' active' : '' ?>" href="ticket_track.php"><span class="nav-icon">🔎</span><span class="nav-text">Track Ticket</span></a>
            <a class="nav-item<?= $active === 'account' ? ' active' : '' ?>" href="account_settings.php"><span class="nav-icon">⚙️</span><span class="nav-text">Account</span></a>
            <?php if (auth_is_super($u)): ?>
                <a class="nav-item<?= $active === 'users' ? ' active' : '' ?>" href="manage_users.php"><span class="nav-icon">👥</span><span class="nav-text">IT Accounts</span></a>
            <?php endif; ?>
            <a class="nav-item nav-item-itarp<?= $active === 'itarp' ? ' active' : '' ?>" href="index.php" title="ITARP" aria-label="Open ITARP">
                <span class="nav-icon nav-icon-itarp" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="4" width="7" height="7" rx="1"></rect>
                        <rect x="13" y="4" width="7" height="7" rx="1"></rect>
                        <rect x="4" y="13" width="7" height="7" rx="1"></rect>
                        <rect x="13" y="13" width="7" height="7" rx="1"></rect>
                    </svg>
                </span>
                <span class="nav-text">ITARP</span>
            </a>
            <a class="nav-item" href="logout.php" style="margin-top:8px;color:#f87171;"><span class="nav-icon">🚪</span><span class="nav-text">Logout</span></a>
        </nav>
        <div class="sidebar-note"><strong>Security</strong><div class="muted" style="margin-top:6px;color:inherit;opacity:.85">Admin-only access • Local-host deployment</div></div>
    </aside>
    <main class="main">
        <div class="topbar">
            <div>
                <h1><?= h($title) ?></h1>
                <small>IT Asset Monitoring &amp; Management</small>
            </div>
            <div class="topbar-actions">
                <?= avatar_block() ?><small><?= $u ? ($u['role'] === ROLE_SUPER ? 'Super IT' : 'IT Staff') : '' ?></small>
                <?= i18n_selector() ?>
                <button type="button" class="btn ghost sm" id="themeToggle">🌙 Dark</button>
            </div>
        </div>
        <?php if ($m = get_flash('success')): ?><div class="msg ok"><?= h($m) ?></div><?php endif; ?>
        <?php if ($m = get_flash('error')): ?><div class="msg err"><?= h($m) ?></div><?php endif; ?>
<?php
}

function ui_foot(): void { ?>
    </main>
</div>
<script>
(function(){
  var shell=document.getElementById('appShell');
  var toggle=document.getElementById('sidebarToggle');
  var topbar=document.querySelector('.topbar');
  if(toggle&&topbar){topbar.insertBefore(toggle,topbar.firstChild);toggle.setAttribute('aria-label','Toggle navigation');}
  if(shell&&toggle){
    var key='appSidebarExpanded';
    var expanded=false;
    try{ expanded = localStorage.getItem(key) === '1'; }catch(_){}
    function apply(v){ shell.classList.toggle('expanded', !!v); toggle.setAttribute('aria-expanded', v ? 'true' : 'false'); toggle.textContent = v ? '✕' : '☰'; }
    apply(expanded);
    toggle.addEventListener('click', function(){ expanded = !shell.classList.contains('expanded'); try{localStorage.setItem(key, expanded ? '1':'0');}catch(_){} apply(expanded); if(window.innerWidth<=980){shell.classList.toggle('mobile-nav-open');} });
    shell.addEventListener('click',function(e){if(e.target===shell||e.target.closest('.nav-item')){shell.classList.remove('mobile-nav-open');toggle.setAttribute('aria-expanded','false');}});
    document.addEventListener('keydown',function(e){if(e.key==='Escape'){shell.classList.remove('mobile-nav-open');toggle.setAttribute('aria-expanded','false');}});
  }
  var r=document.documentElement,t=document.getElementById('themeToggle'),s=null;
  try{s=localStorage.getItem('app-theme')}catch(_){}
  r.setAttribute('data-theme',s||'light');
  function lab(){ if(!t) return; var dark=r.getAttribute('data-theme')==='dark'; t.textContent=(dark?'☀️ ':'🌙 ')+(window.t?window.t(dark?'Light':'Dark'):(dark?'Light':'Dark')); }
  lab();
  if(t) t.addEventListener('click',function(){var n=r.getAttribute('data-theme')==='dark'?'light':'dark';r.setAttribute('data-theme',n);try{localStorage.setItem('app-theme',n)}catch(_){}lab()});
})();
</script>
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
<?php
}
