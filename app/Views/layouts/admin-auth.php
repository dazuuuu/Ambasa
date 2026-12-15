<?php
/** @var string $content, string $pageTitle */
$pageTitle = $pageTitle ?? 'Admin — Ambasa Liner';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?></title>
<link rel="icon" type="image/png" sizes="192x192" href="/assets/img/icons/icon-192.png">
<link rel="icon" type="image/png" sizes="512x512" href="/assets/img/icons/icon-512.png">
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= asset_version('css/admin.css') ?>">
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#eef2fc">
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
<body class="admin-body admin-auth-body">
<?= $content ?>
<script src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
</body>
</html>
