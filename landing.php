<?php
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/config.php';

try {
    $assets = loadAssets();
    $accountForms = loadAccountabilityForms();
    $stats = computeStats($assets);
    $liveOps = computeLiveOps($assets);
    $assetCount = count($assets);
    $formCount = count($accountForms);
    $activeCount = (int)($stats['active'] ?? 0);
    $alertCount = (int)($stats['damaged'] ?? 0);
    $maintenanceCount = (int)$formCount;
} catch (Throwable $e) {
    $assets = [];
    $accountForms = [];
    $stats = ['active' => 0, 'damaged' => 0, 'total' => 0];
    $liveOps = ['online_pct' => 0, 'storage_pct' => 0, 'pending' => 0];
    $assetCount = 0;
    $formCount = 0;
    $activeCount = 0;
    $alertCount = 0;
    $maintenanceCount = 0;
}
$logoFile = file_exists(__DIR__ . '/images/BCP_transparent.png') ? 'images/BCP_transparent.png' : 'images/BCP.png';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BESTCHOICE PACKAGING INC.</title>
    <style>
        :root {
            color-scheme: dark;
            --bg: #0f1a14;
            --surface: rgba(11, 24, 42, 0.95);
            --surface-2: rgba(15, 33, 68, 0.88);
            --text: #eef8f1;
            --muted: #a9c3b3;
            --accent: #34b35a;
            --accent-strong: #2ea44f;
            --border: rgba(120, 190, 140, 0.16);
            --shadow: 0 40px 120px rgba(10, 35, 20, 0.45);
        }
        [data-theme="light"] {
            color-scheme: light;
            --bg: #F7F8F4;
            --surface: #F7F8F4;
            --surface-2: #F1F3ED;
            --text: #1f3326;
            --muted: #5f7467;
            --accent: #218838;
            --accent-strong: #176b2c;
            --border: rgba(33,136,56,0.16);
            --shadow: 0 20px 60px rgba(33,136,56,0.12);
        }
        * { box-sizing: border-box; }
        body { margin:0; min-height:100vh; font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: radial-gradient(circle at top, rgba(52, 179, 90, 0.16), transparent 28%), radial-gradient(circle at 20% 20%, rgba(244, 197, 66, 0.10), transparent 22%), linear-gradient(180deg, #10301f 0%, #0a1711 100%); color: var(--text); transition: background-color .2s ease, color .2s ease; }
        [data-theme="light"] body { background: linear-gradient(180deg, #f6fbf7 0%, #f2f8f3 100%); }
        a { color: inherit; text-decoration: none; }
        .page { display:grid; gap:32px; padding: 24px 32px 32px; max-width: 1320px; margin:0 auto; }
        .topbar-actions { display:flex; gap:12px; align-items:center; }
        .theme-toggle { border:1px solid var(--border); background: rgba(255,255,255,0.08); color: var(--text); padding:12px 16px; border-radius:999px; cursor:pointer; font-weight:700; }
        [data-theme="light"] .theme-toggle { background: rgba(33,136,56,0.08); }
        .topbar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:20px; }
        .brand { display:flex; align-items:center; gap:14px; }
        .brand-logo { width:68px; height:68px; border-radius:20px; padding:10px; background: rgba(0, 255, 255, 0.08); border:1px solid rgba(64, 216, 255, 0.16); backdrop-filter: blur(10px); display:grid; place-items:center; }
        .brand-logo img { width:100%; height:100%; object-fit:contain; }
        .brand-title { display:flex; flex-direction:column; line-height:1.05; }
        .brand-title .name { font-size:1.4rem; font-weight:800; letter-spacing:0.18em; text-transform:uppercase; color:#d9f3ff; }
        .brand-title .tagline { font-size:0.85rem; color: var(--muted); margin-top:4px; }
        .hero { display:grid; gap:24px; grid-template-columns: minmax(0, 1.2fr) minmax(420px, 620px); align-items:start; padding-top:12px; }
        .hero-copy { max-width:720px; padding-top:10px; }
        .eyebrow { display:inline-flex; align-items:center; gap:10px; font-size:0.82rem; color:var(--accent); text-transform: uppercase; letter-spacing:0.22em; font-weight:700; }
        .eyebrow::before { content:''; width:24px; height:1px; background:var(--accent); display:inline-block; }
        .hero-copy h1 { margin:0; font-size:4rem; line-height:1.0; max-width:12ch; letter-spacing:-0.05em; }
        .hero-copy p { margin:18px 0 0; max-width:680px; font-size:1.02rem; color: var(--muted); line-height:1.8; }
        .cta-group { display:flex; flex-wrap:wrap; gap:14px; margin-top:22px; }
        .btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; padding:16px 24px; border-radius:999px; font-weight:700; transition: transform .18s ease, box-shadow .18s ease; }
        .btn-primary { background: linear-gradient(135deg, rgba(52,179,90,0.95), rgba(15,125,255,0.96)); color:#020617; box-shadow: 0 20px 50px rgba(28, 213, 255, 0.25); }
        .btn-secondary { color: var(--text); border:1px solid rgba(255,255,255,0.12); background: rgba(255,255,255,0.05); }
        .btn:hover { transform: translateY(-1px); }
        .hero-panel { position:relative; border-radius:36px; padding:32px; background: linear-gradient(180deg, rgba(12, 30, 64, 0.98), rgba(7, 16, 32, 0.95)); border:1px solid rgba(52,179,90,0.18); box-shadow: var(--shadow); backdrop-filter: blur(20px); }
        [data-theme="light"] .hero-panel,
        [data-theme="light"] .preview-card,
        [data-theme="light"] .device-card,
        [data-theme="light"] .network-node {
            background: rgba(255,255,255,0.95);
            border-color: rgba(33,136,56,0.14);
            color: #1f3326;
        }
        [data-theme="light"] .brand-title .name,
        [data-theme="light"] .brand-title .tagline,
        [data-theme="light"] .hero-copy h1,
        [data-theme="light"] .hero-copy p,
        [data-theme="light"] .preview-header h2,
        [data-theme="light"] .preview-header p,
        [data-theme="light"] .preview-card p,
        [data-theme="light"] .device-meta span,
        [data-theme="light"] .network-node small {
            color: #1f3326;
        }
        .hero-panel::before { content:''; position:absolute; inset:0; border-radius:36px; background: radial-gradient(circle at 20% 20%, rgba(52,179,90,0.18), transparent 18%), radial-gradient(circle at 80% 80%, rgba(19, 126, 255, 0.22), transparent 22%); pointer-events:none; }
        .hero-panel .preview-layout { position:relative; z-index:1; display:grid; gap:18px; }
        .preview-header { display:flex; flex-direction:column; gap:12px; }
        .preview-header h2 { margin:0; color:#e8f7ff; font-size:1.96rem; line-height:1.1; }
        .preview-header p { margin:0; color: var(--muted); font-size:0.98rem; max-width: 26rem; }
        .preview-layout-inner { display:grid; grid-template-columns: 1fr; gap:18px; align-items:start; }
        .feature-grid { display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:14px; }
        .preview-card { padding:18px 20px; border-radius:22px; background: rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); box-shadow: 0 18px 40px rgba(0,0,0,0.12); backdrop-filter: blur(12px); }
        .preview-card h3 { margin:0; font-size:1rem; color:#f4fcff; }
        .preview-card p { margin:10px 0 0; color:#98b9db; font-size:0.9rem; line-height:1.65; }
        .preview-card .status { display:flex; align-items:center; gap:8px; margin-top:14px; color:#a9c3b3; font-size:0.82rem; }
        .status-dot { width:9px; height:9px; border-radius:50%; background: #34b35a; box-shadow: 0 0 12px rgba(52,179,90,0.45); }
        .visualization { position:relative; min-height:540px; border-radius:34px; background: rgba(8, 18, 38, 0.96); border:1px solid rgba(52,179,90,0.18); padding:28px; overflow:hidden; }
        .visualization::before { content:''; position:absolute; inset:0; background: radial-gradient(circle at 20% 20%, rgba(52,179,90,0.18), transparent 22%), radial-gradient(circle at 80% 15%, rgba(32, 156, 255, 0.18), transparent 18%); pointer-events:none; }
        .device-grid { position:relative; display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:20px; z-index:1; margin-bottom:24px; }
        .device-card { display:flex; align-items:center; gap:18px; padding:20px 24px; border-radius:22px; background: rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.14); }
        .device-icon { width:64px; height:64px; border-radius:18px; display:grid; place-items:center; background: rgba(52,179,90,0.26); color: #d8f3ff; font-size:1.65rem; }
        .device-meta strong { display:block; color:#f5fbff; font-size:1.12rem; }
        .device-meta span { color:#a9c3b3; font-size:0.95rem; }
        .network-panel { margin-top:26px; border-radius:28px; padding:24px; background: rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.16); position:relative; overflow:hidden; }
        .network-panel::before { content:''; position:absolute; inset:0; background: linear-gradient(135deg, rgba(52,179,90,0.08), transparent 40%), radial-gradient(circle at 40% 30%, rgba(255,255,255,0.12), transparent 14%); }
        .network-lines { position:relative; z-index:1; display:grid; gap:18px; }
        .network-row { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:18px; }
        .network-node { flex:1; padding:18px 20px; border-radius:24px; background: rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.16); display:flex; align-items:center; justify-content:center; gap:12px; min-height:92px; }
        .network-node span { width:14px; height:14px; border-radius:50%; display:inline-block; background:#34b35a; box-shadow: 0 0 14px rgba(52,179,90,0.45); flex-shrink:0; }
        .network-node strong { color:#fdfcff; font-size:1.8rem; font-weight:800; }
        .network-node { flex-wrap:wrap; }
        .network-node small { display:block; width:100%; text-align:center; color:#c9dcef; font-size:0.8rem; font-weight:600; line-height:1.3; }
        .network-graph { margin-top:24px; height:150px; display:grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap:16px; }
        .graph-bar { border-radius:16px; background: linear-gradient(180deg, rgba(52,179,90,0.95), rgba(52,179,90,0.18)); position:relative; overflow:hidden; }
        .graph-bar::before { content:''; position:absolute; inset:0; background: radial-gradient(circle at top, rgba(255,255,255,0.44), transparent 26%); }
        .graph-bar span { position:absolute; bottom:10px; left:50%; transform: translateX(-50%); color:#d8f3ff; font-size:0.8rem; font-weight:700; }
        .graph-bar:nth-child(1) { height:55%; animation: pulseBar 2.4s ease-in-out infinite 0s; }
        .graph-bar:nth-child(2) { height:74%; animation: pulseBar 2.4s ease-in-out infinite .2s; }
        .graph-bar:nth-child(3) { height:62%; animation: pulseBar 2.4s ease-in-out infinite .4s; }
        .graph-bar:nth-child(4) { height:84%; animation: pulseBar 2.4s ease-in-out infinite .6s; }
        .graph-bar:nth-child(5) { height:70%; animation: pulseBar 2.4s ease-in-out infinite .8s; }
        .visualization-glow { position:absolute; right:-30px; top:12px; width:220px; height:220px; border-radius:50%; background: rgba(52,179,90,0.14); filter: blur(28px); pointer-events:none; }
        @keyframes pulseBar { 0%,100% { transform: scaleY(0.95); opacity:0.82; } 50% { transform: scaleY(1.08); opacity:1; } }
        @media (max-width: 980px) {
            .hero { grid-template-columns: 1fr; }
            .preview-layout-inner { grid-template-columns: 1fr; }
            .metrics { grid-template-columns: 1fr; }
        }
        @media (max-width: 780px) {
            .hero-copy h1 { font-size:3.1rem; }
            .hero-panel { padding:24px; }
            .hero { gap:22px; }
            .network-row { grid-template-columns:1fr; }
        }
        @media (max-width: 680px) {
            .hero-copy h1 { font-size:2.7rem; }
            .hero-panel { padding:20px; }
            .hero-copy { padding-top:0; }
        }
        .footer strong { display:block; font-size:1.15rem; }
        .footer span { color: var(--muted); font-size:0.95rem; }
        @media (max-width: 980px) {
            .hero { grid-template-columns: 1fr; }
            .metrics { grid-template-columns: 1fr; }
            .feature-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="page">
        <header class="topbar">
            <div class="brand">
                <div class="brand-logo"><img src="<?= htmlspecialchars($logoFile) ?>" alt="BCP logo"></div>
                <div class="brand-title">
                    <div class="name">BESTCHOICE PACKAGING INC.</div>
                    <div class="tagline">Unified Technology Management</div>
                </div>
            </div>
            <div class="topbar-actions">
                <?= i18n_selector() ?>
                <button class="theme-toggle" id="themeToggle" type="button">☀️ Light mode</button>
            </div>
        </header>

        <section class="hero">
            <div class="hero-copy">
                <div class="eyebrow">Tech-Driven Asset Control</div>
                <h1>Driving operational excellence through connected IT intelligence.</h1>
                <p>Unify hardware asset management and real-time monitoring with streamlined workflows and a dashboard designed for modern IT operations.</p>
                <div class="cta-group">
                    <a class="btn btn-primary" href="monitoring_index.php">View Dashboard</a>
                </div>
            </div>
            <div class="hero-panel">
                <div class="preview-layout">
                    <div class="preview-header">
                        <h2>Enterprise IT operations preview</h2>
                        <p>Live dashboard widgets showcase monitoring, accountability, inventory, maintenance, alerts, and analytics in one premium view.</p>
                    </div>
                    <div class="preview-layout-inner">
                        <div class="visualization">
                            <div class="visualization-glow"></div>
                            <div class="device-grid">
                                <div class="device-card">
                                    <div class="device-icon">💻</div>
                                    <div class="device-meta"><strong>Laptops</strong><span>Online / Active</span></div>
                                </div>
                                <div class="device-card">
                                    <div class="device-icon">🖨️</div>
                                    <div class="device-meta"><strong>Printers</strong><span>Queue monitoring</span></div>
                                </div>
                                <div class="device-card">
                                    <div class="device-icon">🗄️</div>
                                    <div class="device-meta"><strong>Servers</strong><span>Performance metrics</span></div>
                                </div>
                                <div class="device-card">
                                    <div class="device-icon">📡</div>
                                    <div class="device-meta"><strong>Network</strong><span>Connectivity status</span></div>
                                </div>
                            </div>
                            <div class="network-panel">
                                <div class="network-lines">
                                    <div class="network-row">
                                        <div class="network-node"><span></span><strong><?= number_format($activeCount) ?></strong><small>Active assets</small></div>
                                        <div class="network-node"><span></span><strong><?= number_format($alertCount) ?></strong><small>Damaged assets</small></div>
                                        <div class="network-node"><span></span><strong><?= number_format($maintenanceCount) ?></strong><small>Accountability forms</small></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
<script>
(function () {
    const root = document.documentElement;
    const toggle = document.getElementById('themeToggle');
    const storedTheme = localStorage.getItem('app-theme');
    const initialTheme = storedTheme || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    root.setAttribute('data-theme', initialTheme);

    const updateToggleLabel = () => {
        if (!toggle) return;
        toggle.textContent = root.getAttribute('data-theme') === 'dark' ? '☀️ ' + (window.t ? window.t('Light mode') : 'Light mode') : '🌙 ' + (window.t ? window.t('Dark mode') : 'Dark mode');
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
<?php require_once __DIR__ . '/i18n.php'; echo i18n_apply(); ?>
</body>
</html>
