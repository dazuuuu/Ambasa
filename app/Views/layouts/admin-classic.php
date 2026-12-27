<?php
/** @var string $content, string $pageTitle, string $activeNav, string $adminName */
if (\App\Policies\Frontdesk::active()) {
    if ($activeNav === 'parcels') $activeNav = 'send';
    require __DIR__ . '/frontdesk.php';
    return;
}

$pageTitle = $pageTitle ?? 'Admin — Ambasa Liner';
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? ($_SESSION['admin_name'] ?? 'Admin');

require __DIR__ . '/../components/admin/shared/nav-data.php';

$groups = [];
foreach ($visibleNav as $item) {
    $groups[$item['group'] ?? 'Main'][] = $item;
}

$classicIcons = [
    'home' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v9a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1v-9"/>',
    'map' => '<path d="M9 3L3 6v15l6-3 6 3 6-3V3l-6 3-6-3z"/><path d="M9 3v15M15 6v15"/>',
    'ticket' => '<path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4z"/>',
    'bus' => '<rect x="3" y="6" width="18" height="11" rx="2"/><path d="M3 11h18M7 17v2M17 17v2"/>',
    'chart' => '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>',
    'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="18" cy="9" r="2.3"/><path d="M15.5 20c0-2.2 1.8-4 4.5-4"/>',
    'staff' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8M8 11h8M8 15h5"/>',
    'reports' => '<path d="M9 17V9M15 17V5M3 21h18M5 17v-3"/>',
    'parcel' => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
];
$classicIconSvg = static fn (string $name) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
    . ($classicIcons[$name] ?? $classicIcons['home']) . '</svg>';
$classicGroupColors = [
    'Main' => '#2f5fdb',
    'Reports' => '#00a78e',
    'Staff' => '#81569c',
    'Accounts' => '#eb3456',
    'System' => '#107fd8',
];
$classicIconColor = static fn (string $groupName) => $classicGroupColors[$groupName] ?? '#556674';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" type="image/png" sizes="192x192" href="/assets/img/icons/icon-192.png">
  <link rel="icon" type="image/png" sizes="512x512" href="/assets/img/icons/icon-512.png">
  <?php foreach (['admin','seatbus','frontdesk'] as $css): ?>
    <link rel="stylesheet" href="/assets/css/<?= $css ?>.css?v=<?= asset_version('css/'.$css.'.css') ?>">
  <?php endforeach; ?>
  <script defer src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
  <script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
</head>
<body class="admin-body fd">
<div id="frontdeskWorkspace">
<header class="fd-bar no-print">
  <div class="fd-width">
    <a class="fd-logo" href="/admin/dashboard"><img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner"></a>
    <nav aria-label="Admin">
      <?php foreach ($groups as $groupName => $items): ?>
        <details class="fd-menu">
          <summary class="fd-tab" <?= array_filter($items, fn($i) => $i['key'] === $activeNav) ? 'aria-current="true"' : '' ?>>
            <i style="background:<?= e($classicIconColor($groupName)) ?>"><?= $classicIconSvg($items[0]['icon']) ?></i><?= e($groupName) ?>
          </summary>
          <div class="fd-options">
            <?php foreach ($items as $item): ?>
              <a href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a>
            <?php endforeach; ?>
          </div>
        </details>
      <?php endforeach; ?>
      <details class="fd-menu">
        <summary class="fd-tab"><i style="background:#556674"><?= $classicIconSvg('users') ?></i><?= e($accountTypeLabel) ?></summary>
        <div class="fd-options">
          <a href="/admin/profile">My profile</a>
          <a href="/admin/layout-preference?set=modern&amp;back=<?= urlencode($_SERVER['REQUEST_URI'] ?? '/admin/dashboard') ?>">Switch to Modern layout</a>
          <form action="/admin/logout" method="post"><?= csrf_field() ?><button>Sign out</button></form>
        </div>
      </details>
      <a class="fd-tab" href="/admin/layout-preference?set=modern&amp;back=<?= urlencode($_SERVER['REQUEST_URI'] ?? '/admin/dashboard') ?>" title="Switch back to the modern layout" style="text-decoration:none;">
        <i style="background:#556674"><?= $classicIconSvg('home') ?></i>Modern layout
      </a>
    </nav>
  </div>
</header>
<div class="fd-banner no-print">
  <div class="fd-width">
    <div class="fd-heading"><h1><?= e($pageTitle) ?></h1></div>
    <a class="fd-home" href="/admin/dashboard">Home</a>
  </div>
</div>
<main class="fd-width admin-content desk">
  <?php if (!empty($_SESSION['preview_original'])): ?>
    <div style="background:#fff3cd; border:1px solid #ffe69c; color:#664d03; padding:10px 16px; border-radius:8px; margin-bottom:16px; font-size:0.86rem; display:flex; justify-content:space-between; align-items:center;">
      <span>Live account · <?= e($_SESSION['admin_name']) ?> · Changes are saved.</span>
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
</main>
</div>
<?php if (!isset($previewRole)): ?><?= component('ai/assistant-widget') ?><?php endif; ?>
</body>
</html>
