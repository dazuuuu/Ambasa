<?php
$panel = 'Conductor';
$activeNav = $activeNav ?? '';
$showCredentials = empty($_SESSION['preview_original']);
$preview = isset($previewRole);
$operators = $operators ?? [];
$tabs = [
    'conductor'             => ['label' => 'Dashboard',      'href' => $preview ? '/admin/preview?role=conductor' : '/admin/conductor', 'icon' => 'home'],
    'conductor-passengers'  => ['label' => 'Passengers',     'href' => '/admin/conductor/passengers',  'icon' => 'users'],
    'conductor-parcels'     => ['label' => 'Parcels',        'href' => '/admin/conductor/parcels',     'icon' => 'parcel'],
    'expenses'              => ['label' => 'Expenses',       'href' => '/admin/my-expenses',           'icon' => 'cash'],
    'notifications'         => ['label' => 'Notifications',  'href' => '/admin/notifications',         'icon' => 'bell'],
    'profile'               => ['label' => 'Profile',        'href' => '/admin/profile',               'icon' => 'user'],
];
if ($preview) {
    unset($tabs['conductor-passengers'], $tabs['conductor-parcels'], $tabs['expenses'], $tabs['notifications'], $tabs['profile']);
}
if ($showCredentials) {
    $tabs['credentials'] = ['label' => 'Password & PIN', 'href' => '/admin/credentials', 'icon' => 'lock'];
}
$tabIcons = [
    'home' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v9a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1v-9"/>',
    'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 5 2 6 2 6H4s2-1 2-6"/><path d="M10 20a2 2 0 0 0 4 0"/>',
    'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>',
    'users'=> '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="18" cy="9" r="2.3"/><path d="M15.5 20c0-2.2 1.8-4 4.5-4"/>',
    'lock' => '<rect x="4" y="11" width="16" height="9" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
    'parcel' => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
    'cash' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/>',
    'download' => '<path d="M12 3v12"/><path d="M7 10l5 5 5-5"/><path d="M5 21h14"/>',
];
$tabSvg = static fn (string $name) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
    . ($tabIcons[$name] ?? $tabIcons['home']) . '</svg>';
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($pageTitle) ?> — Ambasa Conductor</title>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= asset_version('css/admin.css') ?>">
<link rel="stylesheet" href="/assets/css/seatbus.css?v=<?= asset_version('css/seatbus.css') ?>">
<script defer src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
<script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#0c0e1a">
<script>try{document.documentElement.dataset.theme=localStorage.getItem('admin-theme')||'light'}catch{}</script>
<style>
body.conductor-app{margin:0;background:var(--admin-bg,#f4f5fa)}
.cdr-shell{display:flex;min-height:100vh}
.cdr-sidebar{width:230px;flex:none;background:#0c0e1a;color:#fff;display:flex;flex-direction:column;
  position:sticky;top:0;height:100vh;z-index:40}
.cdr-sidebar .cdr-brand{display:flex;align-items:center;gap:10px;padding:18px 16px;border-bottom:1px solid rgba(255,255,255,.08)}
.cdr-sidebar .cdr-brand img{height:30px}
.cdr-sidebar .cdr-brand strong{font-size:.95rem}
.cdr-sidebar nav{flex:1;padding:10px 0;overflow-y:auto}
.cdr-link{display:flex;align-items:center;gap:10px;padding:11px 18px;color:rgba(255,255,255,.75);
  text-decoration:none;font-size:.86rem;font-weight:600}
.cdr-link svg{width:19px;height:19px;flex:none}
.cdr-link:hover{background:rgba(255,255,255,.06);color:#fff}
.cdr-link[aria-current=true]{background:#2f5fdb;color:#fff}
.cdr-sidebar .cdr-install-side{margin:10px 14px;padding:12px;border-radius:10px;background:rgba(47,95,219,.18);
  border:1px solid rgba(47,95,219,.5)}
.cdr-sidebar .cdr-install-side p{margin:0 0 8px;font-size:.76rem;color:rgba(255,255,255,.85)}
.cdr-sidebar .cdr-install-side button{width:100%;background:#2f5fdb;color:#fff;border:0;border-radius:7px;
  padding:8px;font-weight:700;font-size:.78rem;cursor:pointer}
.cdr-main{flex:1;min-width:0;display:flex;flex-direction:column}
.cdr-topbar{position:sticky;top:0;z-index:20;display:flex;align-items:center;gap:12px;padding:14px 20px;
  background:#fff;border-bottom:1px solid var(--admin-border,#e4e7f0)}
html[data-theme=dark] .cdr-topbar{background:#171a2b}
.cdr-topbar h1{font-size:1.1rem;margin:0;flex:1}
.cdr-menu-btn{display:none;background:none;border:0;padding:4px;cursor:pointer;color:inherit}
.cdr-menu-btn svg{width:24px;height:24px}
.cdr-content{flex:1;padding:20px;max-width:1100px;width:100%;margin:0 auto}
.cdr-content .admin-card{margin:0 0 16px}
.cdr-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:35}
@media (max-width:860px){
  .cdr-sidebar{position:fixed;left:0;top:0;transform:translateX(-100%);transition:transform .2s ease;width:250px}
  .cdr-sidebar.open{transform:translateX(0)}
  .cdr-menu-btn{display:inline-flex}
  .cdr-overlay.show{display:block}
  .cdr-content{padding:14px}
}
@media print{.cdr-sidebar,.cdr-topbar,.cdr-overlay{display:none}}
</style></head>
<body class="conductor-app">
<div class="cdr-shell">
  <div class="cdr-overlay" id="cdrOverlay"></div>
  <aside class="cdr-sidebar" id="cdrSidebar">
    <div class="cdr-brand">
      <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
      <strong>Conductor</strong>
    </div>
    <nav aria-label="Conductor">
      <?php foreach ($tabs as $key => $tab): ?>
        <a class="cdr-link" href="<?= e($tab['href']) ?>" <?= $activeNav === $key ? 'aria-current="true"' : '' ?>>
          <?= $tabSvg($tab['icon']) ?><span><?= e($tab['label']) ?></span>
        </a>
      <?php endforeach; ?>
      <a class="cdr-link" href="#" onclick="return false;" style="opacity:.6;cursor:default;">
        <?= $tabSvg('download') ?><span>Install app ↓</span>
      </a>
    </nav>
    <div class="cdr-install-side" id="cdrInstallSide">
      <p>Install this app on your phone for one-tap access from your home screen.</p>
      <button type="button" id="cdrInstallBtn">Install app</button>
    </div>
  </aside>
  <div class="cdr-main">
    <header class="cdr-topbar no-print">
      <button type="button" class="cdr-menu-btn" id="cdrMenuBtn" aria-label="Open menu" aria-controls="cdrSidebar" aria-expanded="false">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </button>
      <h1><?= e($pageTitle) ?></h1>
    </header>
    <main class="cdr-content">
      <?php if ($preview): ?>
        <?= component('admin/shared/preview-bar', compact('previewRole', 'operators')) ?>
      <?php elseif (!empty($_SESSION['preview_original'])): ?>
        <div class="admin-card" style="display:flex;align-items:center;gap:10px;border-color:#f3d79a;">
          <span>Live conductor · <?= e($adminName ?? '') ?></span>
          <a href="/admin/preview/exit" class="admin-btn" style="width:auto;padding:6px 12px;font-size:.78rem;margin-left:auto;">Exit preview</a>
        </div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
}
(() => {
  const sidebar = document.getElementById('cdrSidebar');
  const overlay = document.getElementById('cdrOverlay');
  const menuBtn = document.getElementById('cdrMenuBtn');
  const previewMenuBtn = document.getElementById('adminMenuBtn');
  function toggle(open) {
    sidebar.classList.toggle('open', open);
    overlay.classList.toggle('show', open);
    menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  menuBtn.addEventListener('click', () => toggle(!sidebar.classList.contains('open')));
  if (previewMenuBtn) previewMenuBtn.addEventListener('click', () => toggle(!sidebar.classList.contains('open')));
  overlay.addEventListener('click', () => toggle(false));
})();
(() => {
  let deferredPrompt = null;
  const side = document.getElementById('cdrInstallSide');
  const btn = document.getElementById('cdrInstallBtn');
  const installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  if (installed) side.style.display = 'none';
  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
  });
  btn.addEventListener('click', async () => {
    if (deferredPrompt) {
      deferredPrompt.prompt();
      await deferredPrompt.userChoice;
      deferredPrompt = null;
      side.style.display = 'none';
      return;
    }
    const ua = navigator.userAgent;
    const isIOS = /iPad|iPhone|iPod/.test(ua);
    alert(isIOS
      ? 'Tap the Share icon in Safari, then "Add to Home Screen".'
      : 'Open your browser menu (⋮) and choose "Install app" or "Add to Home screen".');
  });
  window.addEventListener('appinstalled', () => { side.style.display = 'none'; });
})();
</script>
<?php if (!isset($previewRole)): ?><?= component('ai/assistant-widget') ?><?php endif; ?>
</body></html>
