<?php
/** @var string $content, string $pageTitle */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle ?? 'Ambasa Liner Admin') ?></title>
<link rel="icon" type="image/png" sizes="192x192" href="/assets/img/icons/icon-192.png">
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
<style>
  body.admin-plain-body { margin:0; background:#eef0f2; font-family:inherit; min-height:100vh; }
  .admin-plain-main { max-width:1200px; margin:24px auto; padding:0 20px 40px; }
  .admin-plain-footer { max-width:1200px; margin:0 auto; padding:16px 20px 32px; display:flex; justify-content:space-between; font-size:0.82rem; color:#555; }
  .admin-plain-footer a { color:#d9363e; text-decoration:none; }
  .admin-plain-footer a:hover { text-decoration:underline; }
  #adminMenuBtn { display:none; }
</style>
</head>
<body class="admin-plain-body">
<?= component('admin/shared/topbar', ['crumb' => strip_tags($pageTitle ?? '')]) ?>
<main class="admin-plain-main">
  <?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="admin-auth-error" style="margin-bottom:16px;"><?= e($_SESSION['flash_error']) ?></div>
    <?php unset($_SESSION['flash_error']); ?>
  <?php endif; ?>
  <?php if (!empty($_SESSION['flash_success'])): ?>
    <div style="background:rgba(34,197,94,0.1); border:1px solid rgba(34,197,94,0.4); color:#22c55e; padding:12px 16px; border-radius:10px; font-size:0.86rem; margin-bottom:16px;"><?= e($_SESSION['flash_success']) ?></div>
    <?php unset($_SESSION['flash_success']); ?>
  <?php endif; ?>
  <?= $content ?>
</main>
<div class="admin-plain-footer no-print">
  <span>Language: <a href="#">English</a> <a href="#">Swahili</a></span>
  <span>&copy; <?= date('Y') ?> <a href="/" style="color:#2f7bd6;">Ambasa Liner</a></span>
</div>
<script src="/assets/js/admin/shell.js?v=<?= asset_version('js/admin/shell.js') ?>"></script>
</body>
</html>
