<?php
/** @var string $content, string $pageTitle, string $activeNav, string $adminName */
$pageTitle = $pageTitle ?? 'Admin — Ambasa Liner';
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? 'Admin';
$demoPreviewRole = $previewRole ?? ($_SESSION['demo_preview_role'] ?? null);
if (\App\Policies\Frontdesk::active() || in_array($demoPreviewRole, ['frontdesk', 'conductor'], true)) {
    if ($activeNav === 'parcels') $activeNav = 'send';
    $previewRole = $previewRole ?? $demoPreviewRole;
    require __DIR__ . '/frontdesk.php';
    return;
}
if (!isset($previewRole) && ($_SESSION['admin_layout'] ?? 'classic') === 'classic') {
    require __DIR__ . '/admin-classic.php';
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
  <?= component('admin/shared/sidebar', ['activeNav' => $activeNav, 'adminName' => $adminName, 'previewRole'=>$previewRole ?? null]) ?>
  <div class="admin-main">
    <?php if (isset($previewRole)): ?>
      <?= component('admin/shared/preview-bar', compact('previewRole','operators')) ?>
      <div class="admin-content"><div inert><?= $content ?></div></div>
    <?php else: ?>
    <?= component('admin/shared/topbar', ['crumb' => ucfirst($activeNav)]) ?>
    <div class="admin-content">
      <?php if (!empty($_SESSION['preview_original'])): ?>
        <div style="background:#fff3cd; border:1px solid #ffe69c; color:#664d03; padding:10px 16px; border-radius:8px; margin-bottom:16px; font-size:0.86rem; display:flex; justify-content:space-between; align-items:center;">
          <span>Live account · <?= e($_SESSION['admin_name']) ?> · Changes are saved.</span>
          <a href="/admin/preview/exit" style="font-weight:600;">Exit Preview</a>
        </div>
      <?php endif; ?>
      <?php if (($_SESSION['admin_account_type'] ?? '') === 'superadmin' && $activeNav !== 'seat-issues'):
        $seatIssueCount = \App\Services\SeatIntegrity::countProblems(\App\Core\Database::connection());
      ?>
        <?php if ($seatIssueCount > 0): ?>
        <div style="background:#fde8e8; border:1px solid #f3b4b4; color:#8a1f1f; padding:10px 16px; border-radius:8px; margin-bottom:16px; font-size:0.86rem; display:flex; justify-content:space-between; align-items:center; gap:12px;">
          <span><strong><?= $seatIssueCount ?></strong> passenger<?= $seatIssueCount === 1 ? '' : 's' ?> <?= $seatIssueCount === 1 ? 'does' : 'do' ?> not have a real seat right now — assign one or remove them.</span>
          <a href="/admin/seat-issues" style="font-weight:600; white-space:nowrap;">Review now →</a>
        </div>
        <?php endif; ?>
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
    <?php endif; ?>
  </div>
</div>
<script src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
<script src="/assets/js/admin/shell.js?v=<?= asset_version('js/admin/shell.js') ?>"></script>
<?php if (!isset($previewRole)): ?><?= component('ai/assistant-widget') ?><?php endif; ?>
</body>
</html>
