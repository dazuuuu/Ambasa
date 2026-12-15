<?php
/** @var string $content, string $pageTitle, string $activeNav, string $adminName */
$pageTitle = $pageTitle ?? 'Admin — Ambasa Liner';
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? 'Admin';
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
</head>
<body class="admin-body">
<div class="admin-shell">
  <?= component('admin/shared/sidebar', ['activeNav' => $activeNav, 'adminName' => $adminName]) ?>
  <div class="admin-main">
    <?= component('admin/shared/topbar', ['crumb' => ucfirst($activeNav)]) ?>
    <div class="admin-content">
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
<script src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
</body>
</html>
