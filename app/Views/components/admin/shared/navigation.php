<?php
$icons = [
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
?>
<div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>
<aside class="admin-sidebar" id="adminSidebar">
  <div class="admin-brand">
    <img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner">
    <span><?= e($panel) ?></span>
  </div>

  <nav <?= isset($previewRole) ? 'inert' : '' ?> class="admin-nav" aria-label="<?= e($panel) ?>">
    <?php
    $lastGroup = null;
    ?>
    <?php foreach ($visibleNav as $item):
        $group = $item['group'] ?? null;
        if ($group !== null && $group !== $lastGroup):
            $lastGroup = $group; ?>
          <div class="admin-nav-group-title"><?= e($group) ?></div>
        <?php endif; ?>
        <a href="<?= e($item['href']) ?>" <?= $activeNav === $item['key'] ? 'class="active" aria-current="page"' : '' ?>>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$item['icon']] ?></svg>
          <?= e($item['label']) ?>
        </a>
    <?php endforeach; ?>
  </nav>

  <div class="admin-sidebar-footer" <?= isset($previewRole) ? 'inert' : '' ?>>
    <a class="admin-user" href="/admin/profile" title="My profile">
      <div class="avatar"><?= e(mb_strtoupper(mb_substr($adminName, 0, 1))) ?></div>
      <div class="meta">
        <strong><?= e($adminName) ?></strong>
        <span><?= e($accountTypeLabel) ?></span>
      </div>
    </a>
    <form method="post" action="/admin/logout">
      <?= csrf_field() ?>
      <button type="submit" class="admin-logout">Sign out</button>
    </form>
  </div>
</aside>
