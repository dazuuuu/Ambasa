<?php
namespace App\Services;

use App\Core\View;

final class DashboardPreview
{
    public const ROLES = ['frontdesk'=>'Frontdesk', 'conductor'=>'Conductor', 'manager'=>'Manager', 'admin'=>'Admin'];

    public static function roles(array $viewer): array
    {
        if (!empty($viewer['preview_original'])) return [];
        if (($viewer['admin_role'] ?? '') === 'superadmin') return self::ROLES;
        if (($viewer['admin_account_type'] ?? '') !== 'admin' || empty($viewer['admin_office_id'])) return [];
        return array_intersect_key(self::ROLES, array_flip(['frontdesk','conductor']));
    }

    // Apply the same office and role limits to the picker, switch and ongoing session.
    public static function accounts(\PDO $db, array $viewer, ?string $type, ?int $target = null): array
    {
        $roles = self::roles($viewer);
        if (!$roles || ($type !== null && !isset($roles[$type]))) return [];
        $params = [$viewer['admin_id'], $viewer['admin_role']];
        $sql = "SELECT u.id,u.name,u.role,u.account_type,u.permissions,u.office_id,o.name office
            FROM admin_users u JOIN admin_users actor ON actor.id=? AND actor.role=?
            LEFT JOIN offices o ON o.id=u.office_id
            WHERE actor.status='active' AND actor.must_change_password=0
              AND u.status='active' AND u.role='admin' AND u.id<>actor.id
              AND u.account_type IN ('frontdesk','conductor','manager','admin')";
        if ($viewer['admin_role'] !== 'superadmin') {
            $sql .= " AND actor.account_type='admin' AND actor.office_id=? AND u.office_id=actor.office_id
                      AND u.account_type IN ('frontdesk','conductor')";
            $params[] = $viewer['admin_office_id'];
        }
        if ($type !== null) {
            $sql .= ' AND u.account_type=?';
            $params[] = $type;
        }
        if ($target !== null) {
            $sql .= ' AND u.id=?';
            $params[] = $target;
        }
        $query = $db->prepare($sql.' ORDER BY u.name');
        $query->execute($params);
        return $query->fetchAll();
    }

    public static function audit(string $action): void
    {
        $entry = sprintf("%s actor=%d account=%d action=%s\n", date(DATE_ATOM),
            $_SESSION['preview_original']['admin_id'], $_SESSION['admin_id'], $action);
        $directory = BASE_PATH.'/storage/logs';
        if ((!is_dir($directory) && !@mkdir($directory,0700,true) && !is_dir($directory))
            || @file_put_contents($directory.'/preview.log',$entry,FILE_APPEND|LOCK_EX) === false) {
            error_log('Live preview '.$entry);
        }
    }

    // Only link to known staff pages when entering a real account from the preview.
    public static function destination(mixed $url): ?string
    {
        if (!is_string($url)) return null;
        [$path,$query] = array_pad(explode('?', $url, 2), 2, '');
        if (!in_array($path, ['/admin/dashboard','/admin/bookings','/admin/tickets','/admin/travel-list',
            '/admin/booking-list','/admin/staff-seats','/admin/online-approvals',
            '/admin/reports','/admin/reports/menu','/admin/reports/manifest-trips','/admin/reports/ticket-teller',
            '/admin/reports/parcel-items','/admin/reports/parcel-dispatched','/admin/reports/parcel-received',
            '/admin/reports/parcel-collection','/admin/reports/parcel-counter-wise','/admin/reports/my-sales',
            '/admin/parcels','/admin/parcels/send','/admin/parcels/receive','/admin/parcels/item-prices',
            '/admin/parcels/waiting','/admin/luggage','/admin/my-expenses','/admin/profile','/admin/notifications',
            '/admin/credentials'],true)) return null;
        parse_str($query,$values);
        $filters = array_intersect_key($values,array_flip(['date','from','to','tab']));
        foreach ($filters as $value) if (!is_string($value)) return null;
        return $path . ($filters ? '?'.http_build_query($filters) : '');
    }

    public static function render(string $role, array $operators = [], ?\PDO $db = null): string
    {
        $data = [
            'previewRole'=>$role, 'activeNav'=>'dashboard', 'operators'=>$operators,
            'adminName'=>'Demo '.self::ROLES[$role],
        ];
        if ($role === 'frontdesk') {
            return View::render('frontdesk/dashboard', $data + [
                'pageTitle'=>'Dashboard', 'from'=>date('Y-m-d'), 'to'=>date('Y-m-d'),
            ], 'frontdesk');
        }
        if ($role === 'conductor') {
            // Real trips across every bus today, not fake sample rows — lets
            // whoever is looking (superadmin exploring, or picking a trip to
            // act on) see every route's real passengers and open any of
            // their manifests straight from here.
            $trips = [];
            if ($db) {
                $trips = $db->query(
                    "SELECT trips.*, buses.name AS bus_name, buses.plate_number,
                            (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS passenger_count,
                            (SELECT COUNT(*) FROM parcels p WHERE p.trip_id = trips.id) AS parcel_count
                     FROM trips LEFT JOIN buses ON buses.id = trips.bus_id
                     WHERE trips.travel_date = CURDATE()
                     ORDER BY trips.departure_time ASC"
                )->fetchAll();
            }
            return View::render('admin/conductor-dashboard', $data + [
                'pageTitle' => 'Conductor — Ambasa Liner',
                'linked' => true,
                'allRoutes' => true,
                'bus' => null,
                'trips' => $trips,
            ], 'conductor');
        }

        $scale = $role === 'manager' ? 1 : 4;
        $week = [];
        foreach ([18000,24500,16000,28000,22000,35400,32000] as $day=>$amount) {
            $week[date('Y-m-d', strtotime('-'.(6-$day).' days'))] = $amount * $scale;
        }
        return View::render('admin/dashboard', $data + [
            'pageTitle'=>self::ROLES[$role].' dashboard preview', 'scoped'=>$role === 'manager',
            'todayCount'=>32*$scale, 'todayRevenue'=>32000*$scale, 'activeTrips'=>3*$scale,
            'monthRevenue'=>480000*$scale, 'forecastRevenue'=>720000*$scale,
            'newPassengers'=>9*$scale, 'totalBookings'=>480*$scale, 'revenueByDay'=>$week,
            'byStatus'=>[['status'=>'paid','c'=>452*$scale],['status'=>'pending','c'=>28*$scale]],
            'byMethod'=>[['payment_method'=>'mobile_money','c'=>312*$scale],['payment_method'=>'cash','c'=>168*$scale]],
            'trend'=>[14,19,12,24,16,22,28,18,25,16,28,22,35,32],
            'topRoutes'=>[['label'=>'Nairobi to Mombasa','count'=>220*$scale],
                ['label'=>'Nairobi to Voi','count'=>160*$scale],['label'=>'Nairobi to Mariakani','count'=>100*$scale]],
            'recentBookings'=>[
                ['passenger_name'=>'Amina K.','origin'=>'Nairobi','destination'=>'Mombasa','payment_status'=>'paid'],
                ['passenger_name'=>'David M.','origin'=>'Nairobi','destination'=>'Voi','payment_status'=>'pending'],
            ],
        ], 'admin');
    }
}
