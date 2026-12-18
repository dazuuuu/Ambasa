<?php
use App\Core\Database;

/** @var string $activeNav, string $adminName */
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? 'Admin';
$initial = strtoupper(substr($adminName, 0, 1));
$role = $_SESSION['admin_role'] ?? 'admin';
$permissions = $_SESSION['admin_permissions'] ?? [];
$tierLabels = [
    'frontdesk' => 'Frontdesk', 'conductor' => 'Conductor', 'manager' => 'Manager',
    'admin' => 'Admin', 'superadmin' => 'Superadmin',
];
$accountTypeLabel = $tierLabels[$_SESSION['admin_account_type'] ?? ''] ?? ($role === 'superadmin' ? 'Superadmin' : 'Admin');
$professions = $role === 'superadmin'
    ? Database::connection()->query('SELECT id, name FROM professions ORDER BY name ASC')->fetchAll()
    : [];

if (($_SESSION['admin_account_type'] ?? '') === 'conductor') {
    $nav = [
        ['key' => 'conductor', 'label' => "Today's Trips", 'href' => '/admin/conductor', 'icon' => 'bus', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'printer-setup', 'label' => 'Printer Setup', 'href' => '/admin/printer-setup', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'],
        ['key'=>'profile','label'=>'My profile','href'=>'/admin/profile','icon'=>'users','alwaysAllowed'=>true,'group'=>'System'],
        ['key' => 'notifications', 'label' => 'Notifications', 'href' => '/admin/notifications', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'System'],
    ];
} else {
    $nav = [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/admin/dashboard', 'icon' => 'home', 'group' => 'Main'],
        ['key' => 'routes', 'label' => 'Routes', 'href' => '/admin/routes', 'icon' => 'map', 'group' => 'Main'],
        ['key' => 'bookings', 'label' => 'Bookings', 'href' => '/admin/bookings', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'travel-list', 'label' => 'Travel List', 'href' => '/admin/travel-list', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-send', 'label' => 'Parcels: Send', 'href' => '/admin/parcels/send', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-receive', 'label' => 'Parcels: Receive', 'href' => '/admin/parcels/receive', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-waiting', 'label' => 'Parcels: Waiting', 'href' => '/admin/parcels/waiting', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels', 'label' => 'Parcels: Records', 'href' => '/admin/parcels', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'fleet', 'label' => 'Buses', 'href' => '/admin/fleet', 'icon' => 'bus', 'group' => 'Main'],
        ...(($role==='superadmin' || (!empty($_SESSION['admin_office_id']) && in_array('reports',$permissions,true)
            && in_array($_SESSION['admin_account_type'] ?? '',['admin','manager'],true)))
            ? [['key'=>'finances','label'=>'Finances','href'=>'/admin/finances','icon'=>'chart','alwaysAllowed'=>true,'group'=>'Reports']] : []),
        ['key' => 'analytics', 'label' => 'Analytics', 'href' => '/admin/analytics', 'icon' => 'chart', 'group' => 'Reports'],
        ...((($_SESSION['admin_account_type'] ?? '')==='admin' && !empty($_SESSION['admin_office_id']) && !in_array('reports',$permissions,true))
            ? [['key'=>'expenses','label'=>'Expense history','href'=>'/admin/reports?tab=expenses','icon'=>'reports','alwaysAllowed'=>true,'group'=>'Reports']] : []),
        ['key' => 'reports', 'label' => 'Reports', 'href' => '/admin/reports', 'icon' => 'reports', 'alwaysAllowed' => in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'manager'], true), 'group' => 'Reports'],
        ['key' => 'customers', 'label' => 'Customers', 'href' => '/admin/customers', 'icon' => 'users', 'group' => 'Reports'],
        // Gated on the same 'customers' permission as the Customers page (Manager
        // tier and above) — the route itself checks the same thing.
        ['key'=>'passenger-sms','label'=>'Bulk Passenger SMS','href'=>'/admin/passenger-sms','icon'=>'ticket',
         'alwaysAllowed'=>!empty($_SESSION['admin_office_id']) && in_array($_SESSION['admin_account_type'] ?? '',['admin','manager'],true)
             && in_array('customers',$permissions,true),'group'=>'Reports'],
        ['key' => 'staff-sms', 'label' => 'Message Staff', 'href' => '/admin/staff/sms', 'icon' => 'ticket', 'alwaysAllowed' => in_array('customers', $permissions, true), 'group' => 'Reports'],
        ['key' => 'complaints', 'label' => 'Complaints', 'href' => '/admin/complaints', 'icon' => 'reports', 'alwaysAllowed' => in_array('customers', $permissions, true), 'group' => 'Reports'],
        ['key' => 'printer-setup', 'label' => 'Printer Setup', 'href' => '/admin/printer-setup', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'],
        ['key'=>'profile','label'=>'My profile','href'=>'/admin/profile','icon'=>'users','alwaysAllowed'=>true,'group'=>'System'],
        ['key' => 'notifications', 'label' => 'Notifications', 'href' => '/admin/notifications', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'System'],
    ];

    if (in_array($_SESSION['admin_account_type'] ?? '', ['admin', 'superadmin'], true)) {
        $nav[] = ['key'=>'extra', 'label'=>'Extra Sales', 'href'=>'/admin/extra-sales', 'icon'=>'ticket', 'alwaysAllowed'=>true, 'group'=>'Reports'];
        $nav[] = ['key' => 'website', 'label' => 'Website', 'href' => '/admin/website', 'icon' => 'home', 'alwaysAllowed' => true, 'group' => 'System'];
    }
    if ($role === 'superadmin') {
        $nav[] = ['key' => 'offices', 'label' => 'Offices', 'href' => '/admin/offices', 'icon' => 'map', 'group' => 'Main'];
        $nav[] = ['key' => 'staff', 'label' => 'Staff (all)', 'href' => '/admin/staff', 'icon' => 'staff', 'group' => 'Staff'];
        // One direct link per profession (Drivers, Conductors, ...) so there's no
        // extra click through a tiles page — a dedicated page people can bookmark.
        foreach ($professions as $p) {
            $nav[] = [
                'key' => 'staff-profession-' . (int) $p['id'],
                'label' => $p['name'],
                'href' => '/admin/staff/profession/' . (int) $p['id'],
                'icon' => 'staff',
                'group' => 'Staff',
            ];
        }
        $nav[] = ['key' => 'users', 'label' => 'All Accounts', 'href' => '/admin/users', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key' => 'users-frontdesk', 'label' => 'Frontdesk', 'href' => '/admin/users?type=frontdesk', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key' => 'users-manager', 'label' => 'Managers', 'href' => '/admin/users?type=manager', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key' => 'users-admin', 'label' => 'Admins', 'href' => '/admin/users?type=admin', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key'=>'users-superadmin','label'=>'Superadmins','href'=>'/admin/users?type=superadmin','icon'=>'users','group'=>'Accounts'];
        $nav[] = ['key' => 'pickup-points', 'label' => 'Pickup/Drop-off Points', 'href' => '/admin/pickup-points', 'icon' => 'map', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'sms-templates', 'label' => 'SMS Templates', 'href' => '/admin/sms-templates', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'settings', 'label' => 'Settings', 'href' => '/admin/settings', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'];
    } elseif (!empty($_SESSION['admin_office_id']) && in_array($_SESSION['admin_account_type'] ?? '', ['manager', 'admin'], true)) {
        // Not for Frontdesk/Conductor — that office-overview page (office
        // totals, staff list) isn't something their portal needs to show.
        $nav[] = ['key' => 'myoffice', 'label' => 'My Office', 'href' => '/admin/offices/' . (int) $_SESSION['admin_office_id'], 'icon' => 'map', 'alwaysAllowed' => true, 'group' => 'Main'];
    }
}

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
    <img src="/assets/img/logo-ambasa-liner.png" alt="Ambasa Liner">
    <span>Admin Panel</span>
  </div>

  <nav class="admin-nav">
    <?php
    $visibleNav = array_values(array_filter($nav, function ($item) use ($role, $permissions) {
        return !empty($item['alwaysAllowed']) || $role === 'superadmin' || in_array($item['key'], $permissions, true);
    }));
    $lastGroup = null;
    ?>
    <?php foreach ($visibleNav as $item):
        $group = $item['group'] ?? null;
        if ($group !== null && $group !== $lastGroup):
            $lastGroup = $group; ?>
          <div class="admin-nav-group-title"><?= e($group) ?></div>
        <?php endif; ?>
        <a href="<?= e($item['href']) ?>" class="<?= $activeNav === $item['key'] ? 'active' : '' ?>">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icons[$item['icon']] ?></svg>
          <?= e($item['label']) ?>
        </a>
    <?php endforeach; ?>
  </nav>

  <div class="admin-sidebar-footer">
    <a class="admin-user" href="/admin/profile" title="My profile">
      <div class="avatar"><?= e($initial) ?></div>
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
