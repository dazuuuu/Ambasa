<?php
use App\Core\Database;

/** @var string $activeNav, string $adminName */
$activeNav = $activeNav ?? '';
$adminName = $adminName ?? 'Admin';
$viewer = isset($previewRole) ? [
    'admin_role'=>'admin', 'admin_account_type'=>$previewRole,
    'admin_office_id'=>$previewRole === 'manager' ? 1 : null,
    'admin_permissions'=>['dashboard','analytics','reports','customers','mark_departed'],
] : $_SESSION;
$role = $viewer['admin_role'] ?? 'admin';
$permissions = $viewer['admin_permissions'] ?? [];
$tierLabels = [
    'frontdesk' => 'Frontdesk', 'conductor' => 'Conductor', 'manager' => 'Manager',
    'admin' => 'Admin', 'superadmin' => 'Superadmin',
];
$accountTypeLabel = $tierLabels[$viewer['admin_account_type'] ?? ''] ?? ($role === 'superadmin' ? 'Superadmin' : 'Admin');
$professions = $role === 'superadmin'
    ? Database::connection()->query('SELECT id, name FROM professions ORDER BY name ASC')->fetchAll()
    : [];

if (($viewer['admin_account_type'] ?? '') === 'conductor') {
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
        ['key' => 'bookings', 'label' => 'Bookings', 'href' => '/admin/booking-list', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'online-approvals', 'label' => 'Online Approvals', 'href' => '/admin/online-approvals', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'staff-seats', 'label' => 'Staff Seats', 'href' => '/admin/staff-seats', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'travel-list', 'label' => 'Travel List', 'href' => '/admin/travel-list', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'switch-seat', 'label' => 'Switch Seat', 'href' => '/admin/switch-seat', 'icon' => 'ticket',
            'alwaysAllowed' => in_array($viewer['admin_account_type'] ?? '', ['admin', 'superadmin'], true), 'group' => 'Main'],
        ['key' => 'parcels-send', 'label' => 'Parcels: Send', 'href' => '/admin/parcels/send', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-receive', 'label' => 'Parcels: Receive', 'href' => '/admin/parcels/receive', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-waiting', 'label' => 'Parcels: Waiting', 'href' => '/admin/parcels/waiting', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-dispatch', 'label' => 'Parcels: Dispatch', 'href' => '/admin/parcels/dispatch', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels', 'label' => 'Parcel List', 'href' => '/admin/parcels', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'parcels-item-prices', 'label' => 'Parcels: Item Prices', 'href' => '/admin/parcels/item-prices', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Main'],
        ['key' => 'fleet', 'label' => 'Fleet', 'href' => '/admin/fleet', 'icon' => 'bus', 'group' => 'Main'],
        ['key' => 'manifest', 'label' => 'Manifest', 'href' => '/admin/manifest', 'icon' => 'map', 'group' => 'Main'],
        ['key' => 'route-phones', 'label' => 'Frontdesk Phone Numbers', 'href' => '/admin/route-phones', 'icon' => 'ticket', 'group' => 'Main'],
        ...(in_array($viewer['admin_account_type'] ?? '', ['manager', 'admin', 'superadmin'], true)
            ? [['key'=>'cancel-requests','label'=>'Cancel Requests','href'=>'/admin/cancel-requests','icon'=>'ticket','alwaysAllowed'=>true,'group'=>'Main']] : []),
        ...(($role==='superadmin' || (!empty($viewer['admin_office_id']) && in_array('reports',$permissions,true)
            && in_array($viewer['admin_account_type'] ?? '',['admin','manager'],true)))
            ? [['key'=>'finances','label'=>'Finances','href'=>'/admin/finances','icon'=>'chart','alwaysAllowed'=>true,'group'=>'Reports']] : []),
        ['key' => 'analytics', 'label' => 'Analytics', 'href' => '/admin/analytics', 'icon' => 'chart', 'group' => 'Reports'],
        ...((($viewer['admin_account_type'] ?? '')==='admin' && !empty($viewer['admin_office_id']) && !in_array('reports',$permissions,true))
            ? [['key'=>'expenses','label'=>'Expense history','href'=>'/admin/reports?tab=expenses','icon'=>'reports','alwaysAllowed'=>true,'group'=>'Reports']] : []),
        ['key' => 'reports', 'label' => 'Reports', 'href' => '/admin/reports', 'icon' => 'reports', 'alwaysAllowed' => in_array($viewer['admin_account_type'] ?? '', ['frontdesk', 'manager'], true), 'group' => 'Reports'],
        ...(in_array($viewer['admin_account_type'] ?? '', ['manager', 'admin', 'superadmin'], true)
            ? [['key'=>'manifest-trips','label'=>'Passenger Manifest','href'=>'/admin/reports/manifest-trips','icon'=>'reports','alwaysAllowed'=>true,'group'=>'Reports']] : []),
        ['key' => 'reports-travel', 'label' => 'Passengers Travel Report', 'href' => '/admin/reports/travel', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'Reports'],
        ['key' => 'reports-parcel-manifest', 'label' => 'Parcel Manifest Report', 'href' => '/admin/reports/parcel-manifest', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Reports'],
        ['key' => 'reports-parcel-items', 'label' => 'Parcel Items Report', 'href' => '/admin/reports/parcel-items', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Reports'],
        ['key' => 'reports-parcel-agent-sales', 'label' => 'Parcel Agent Sales', 'href' => '/admin/reports/parcel-agent-sales', 'icon' => 'parcel', 'alwaysAllowed' => true, 'group' => 'Reports'],
        ['key' => 'customers', 'label' => 'Customers', 'href' => '/admin/customers', 'icon' => 'users', 'group' => 'Reports'],
        // Gated on the same 'customers' permission as the Customers page (Manager
        // tier and above) — the route itself checks the same thing.
        ['key'=>'passenger-sms','label'=>'Bulk Passenger SMS','href'=>'/admin/passenger-sms','icon'=>'ticket',
         'alwaysAllowed'=>!empty($viewer['admin_office_id']) && in_array($viewer['admin_account_type'] ?? '',['admin','manager'],true)
             && in_array('customers',$permissions,true),'group'=>'Reports'],
        ['key' => 'staff-sms', 'label' => 'Message Staff', 'href' => '/admin/staff/sms', 'icon' => 'ticket', 'alwaysAllowed' => in_array('customers', $permissions, true), 'group' => 'Reports'],
        ['key' => 'complaints', 'label' => 'Complaints', 'href' => '/admin/complaints', 'icon' => 'reports', 'alwaysAllowed' => in_array('customers', $permissions, true), 'group' => 'Reports'],
        ['key' => 'printer-setup', 'label' => 'Printer Setup', 'href' => '/admin/printer-setup', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'],
        ['key'=>'profile','label'=>'My profile','href'=>'/admin/profile','icon'=>'users','alwaysAllowed'=>true,'group'=>'System'],
        ['key' => 'notifications', 'label' => 'Notifications', 'href' => '/admin/notifications', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'System'],
    ];

    if (in_array($viewer['admin_account_type'] ?? '', ['admin', 'superadmin'], true)) {
        $nav[] = ['key'=>'extra', 'label'=>'Extra Sales', 'href'=>'/admin/extra-sales', 'icon'=>'ticket', 'alwaysAllowed'=>true, 'group'=>'Reports'];
        $nav[] = ['key' => 'website', 'label' => 'Website', 'href' => '/admin/website', 'icon' => 'home', 'alwaysAllowed' => true, 'group' => 'System'];
    }
    if (!isset($previewRole) && $role !== 'superadmin' && App\Services\DashboardPreview::roles($viewer)) {
        $nav[] = ['key'=>'preview','label'=>'Dashboard previews','href'=>'/admin/preview','icon'=>'home',
                  'group'=>'Accounts','alwaysAllowed'=>true];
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
        $nav[] = ['key'=>'preview','label'=>'Dashboard previews','href'=>'/admin/preview','icon'=>'home','group'=>'Accounts'];
        $nav[] = ['key'=>'users-conductor','label'=>'Conductors','href'=>'/admin/users?type=conductor','icon'=>'users','group'=>'Accounts'];
        $nav[] = ['key' => 'users-frontdesk', 'label' => 'Frontdesk', 'href' => '/admin/users?type=frontdesk', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key' => 'users-manager', 'label' => 'Managers', 'href' => '/admin/users?type=manager', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key' => 'users-admin', 'label' => 'Admins', 'href' => '/admin/users?type=admin', 'icon' => 'users', 'group' => 'Accounts'];
        $nav[] = ['key'=>'users-superadmin','label'=>'Superadmins','href'=>'/admin/users?type=superadmin','icon'=>'users','group'=>'Accounts'];
        $nav[] = ['key' => 'pickup-points', 'label' => 'Pickup/Drop-off Points', 'href' => '/admin/pickup-points', 'icon' => 'map', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'sms-templates', 'label' => 'SMS Templates', 'href' => '/admin/sms-templates', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'settings', 'label' => 'Settings', 'href' => '/admin/settings', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'system-update', 'label' => 'Update', 'href' => '/admin/system/update', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'activity-logs', 'label' => 'Activity Logs', 'href' => '/admin/activity-logs', 'icon' => 'reports', 'alwaysAllowed' => true, 'group' => 'System'];
        $nav[] = ['key' => 'seat-issues', 'label' => 'Seat Issues', 'href' => '/admin/seat-issues', 'icon' => 'ticket', 'alwaysAllowed' => true, 'group' => 'System'];
    } elseif (!empty($viewer['admin_office_id']) && in_array($viewer['admin_account_type'] ?? '', ['manager', 'admin'], true)) {
        // Not for Frontdesk/Conductor — that office-overview page (office
        // totals, staff list) isn't something their portal needs to show.
        $nav[] = ['key' => 'myoffice', 'label' => 'My Office', 'href' => '/admin/offices/' . (int) $viewer['admin_office_id'], 'icon' => 'map', 'alwaysAllowed' => true, 'group' => 'Main'];
    }
}

$visibleNav = array_values(array_filter($nav, function ($item) use ($role, $permissions) {
    return !empty($item['alwaysAllowed']) || $role === 'superadmin' || in_array($item['key'], $permissions, true);
}));
$panel = 'Admin Panel';
