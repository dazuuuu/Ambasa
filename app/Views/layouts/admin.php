<?php
/** @var string $content, string $pageTitle, string $activeNav, string $adminName */
$pageTitle = $pageTitle ?? 'Admin — Ambasa Liner';
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? 'Admin';
if (\App\Policies\Frontdesk::active()) {
    if ($activeNav === 'parcels') $activeNav = 'send';
    require __DIR__ . '/frontdesk.php';
    return;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?></title>
<link rel="icon" type="image/png" sizes="192x192" href="/assets/img/icons/icon-192.png">
<link rel="icon" type="image/png" sizes="512x512" href="/assets/img/icons/icon-512.png">
<script>
(function () {
  try {
    var saved = localStorage.getItem('admin-theme');
    if (saved === 'dark' || saved === 'colored') document.documentElement.setAttribute('data-theme', saved);
  } catch (e) {}
})();
</script>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= asset_version('css/admin.css') ?>">
<link rel="stylesheet" href="/assets/css/seatbus.css?v=<?= asset_version('css/seatbus.css') ?>">
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#0c0e1a">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Ambasa Admin">
<link rel="apple-touch-icon" href="/assets/img/icons/icon-180.png">
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'));
}
</script>
<script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
</head>
<body class="admin-body">
<div class="admin-shell">
  <?= component('admin/shared/sidebar', ['activeNav' => $activeNav, 'adminName' => $adminName]) ?>
  <div class="admin-main">
    <?= component('admin/shared/topbar', ['crumb' => ucfirst($activeNav)]) ?>
    <div class="admin-content">
      <?php if (!empty($_SESSION['preview_original'])): ?>
        <div style="background:#fff3cd; border:1px solid #ffe69c; color:#664d03; padding:10px 16px; border-radius:8px; margin-bottom:16px; font-size:0.86rem; display:flex; justify-content:space-between; align-items:center;">
          <span>Previewing <?= e($adminName) ?>'s dashboard.</span>
          <a href="/admin/preview/exit" style="font-weight:600;">Exit Preview</a>
        </div>
      <?php endif; ?>
      <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="admin-auth-error" style="margin-bottom:16px;"><?= e($_SESSION['flash_error']) ?></div>
        <?php unset($_SESSION['flash_error']); ?>
      <?php endif; ?>
      <?php if (!empty($_SESSION['flash_success'])): ?>
        <div style="background:rgba(34,197,94,0.1); border:1px solid rgba(34,197,94,0.4); color:var(--admin-green, #22c55e); padding:12px 16px; border-radius:10px; font-size:0.86rem; margin-bottom:16px;"><?= e($_SESSION['flash_success']) ?></div>
        <?php unset($_SESSION['flash_success']); ?>
      <?php endif; ?>
      <?= $content ?>
    </div>
  </div>
</div>
<script src="/assets/js/admin/shell.js?v=<?= asset_version('js/admin/shell.js') ?>"></script>
<div id="notifToastStack" style="position:fixed; top:16px; right:16px; z-index:9999; display:flex; flex-direction:column; gap:8px;"></div>
<script>
(function () {
  function poll() {
    fetch('/admin/notifications/poll', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        (data.items || []).forEach(function (n) {
          var el = document.createElement('div');
          el.style.cssText = 'background:#1a1d2e; color:#fff; padding:12px 16px; border-radius:10px; box-shadow:0 6px 18px rgba(0,0,0,0.25); max-width:320px; font-size:0.86rem;';
          el.innerHTML = '<b>' + n.from.replace(/[<>&]/g, function (c) { return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[c]; }) + '</b><br>' +
            n.message.replace(/[<>&]/g, function (c) { return { '<': '&lt;', '>': '&gt;', '&': '&amp;' }[c]; });
          document.getElementById('notifToastStack').appendChild(el);
          setTimeout(function () { el.remove(); }, 8000);
        });
      })
      .catch(function () {});
  }
  poll();
  setInterval(poll, 15000);
})();
</script>
</body>
</html>
