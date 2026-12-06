<?php
/** @var string $activeNav, string $adminName */
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? 'Admin';
$initial = strtoupper(substr($adminName, 0, 1));
$role = $_SESSION['admin_role'] ?? 'admin';
$permissions = $_SESSION['admin_permissions'] ?? [];

$nav = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/admin/dashboard', 'icon' => 'home'],
    ['key' => 'routes', 'label' => 'Routes', 'href' => '/admin/routes', 'icon' => 'map'],
    ['key' => 'bookings', 'label' => 'Bookings', 'href' => '/admin/bookings', 'icon' => 'ticket'],
    ['key' => 'fleet', 'label' => 'Fleet', 'href' => '/admin/fleet', 'icon' => 'bus'],
    ['key' => 'analytics', 'label' => 'Analytics', 'href' => '/admin/analytics', 'icon' => 'chart'],
];

if ($role === 'superadmin') {
    $nav[] = ['key' => 'users', 'label' => 'Users', 'href' => '/admin/users', 'icon' => 'users'];
}

$icons = [
    'home' => '<path d="M3 11l9-7 9 7"/><path d="M5 10v9a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1v-9"/>',
    'map' => '<path d="M9 3L3 6v15l6-3 6 3 6-3V3l-6 3-6-3z"/><path d="M9 3v15M15 6v15"/>',
    'ticket' => '<path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4z"/>',
    'bus' => '<rect x="3" y="6" width="18" height="11" rx="2"/><path d="M3 11h18M7 17v2M17 17v2"/>',
    'chart' => '<path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/>',
    'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="18" cy="9" r="2.3"/><path d="M15.5 20c0-2.2 1.8-4 4.5-4"/>',
];
?>
<div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>
<aside class="admin-sidebar" id="adminSidebar">
  <div class="admin-brand">
    <img src="/assets/img/logo-ambasa-liner.png" alt="Ambasa Liner">
    <span>Admin Panel</span>
  </div>

  <nav class="admin-nav">
    <?php foreach ($nav as $item):
        $allowed = $role === 'superadmin' || in_array($item['key'], $permissions, true); ?>
      <?php if ($allowed): ?>
        <a href="<?= e($item['href']) ?>" class="<?= $activeNav === $item['key'] ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$item['icon']] ?></svg>
          <?= e($item['label']) ?>
        </a>
      <?php else: ?>
        <span class="admin-nav-disabled" title="Not enabled for your account" style="display:flex; align-items:center; gap:12px; padding:11px 14px; color:#4a4f66; font-size:0.86rem; font-weight:600;">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$item['icon']] ?></svg>
          <?= e($item['label']) ?>
        </span>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <div class="admin-sidebar-footer">
    <div class="admin-user">
      <div class="avatar"><?= e($initial) ?></div>
      <div class="meta">
        <strong><?= e($adminName) ?></strong>
        <span><?= $role === 'superadmin' ? 'Superadmin' : 'Administrator' ?></span>
      </div>
    </div>
    <form method="post" action="/admin/logout">
      <button type="submit" class="admin-logout">Sign out</button>
    </form>
  </div>
</aside>
