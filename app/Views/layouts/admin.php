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
<link rel="icon" href="/assets/img/logo-ambasa-liner.png">
<script>
(function () {
  try {
    var saved = localStorage.getItem('admin-theme');
    if (saved === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
  } catch (e) {}
})();
</script>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= asset_version('css/admin.css') ?>">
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
      <?= $content ?>
    </div>
  </div>
</div>
<script src="/assets/js/admin/shell.js?v=<?= asset_version('js/admin/shell.js') ?>"></script>
</body>
</html>
