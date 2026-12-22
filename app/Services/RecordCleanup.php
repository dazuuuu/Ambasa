<?php
namespace App\Services;

use DomainException;
use PDO;

final class RecordCleanup
{
    public const OPTIONS = [
        'bookings'=>['Bookings only','RESET BOOKINGS','Permanently remove all tickets, reservations, seat transfer details and attached booking items, including future journeys. Free booked seats. Keep financial sales, customer contacts, seat locks and schedules.'],
        'finances'=>['Finances only','RESET FINANCES','Permanently clear ticket and parcel amounts, payment references, extra sales, expenses, seat transfer details and cash handovers. Existing seats, reservation states and parcel deliveries stay in place. Receipts will no longer show their original amounts.'],
        'combined'=>['Bookings and finances','RESET BOTH','Permanently clear bookings and finances together, including future tickets, reservations, sales, expenses and handovers. Keep scheduled trips, parcel deliveries and customer contacts.'],
        'customers'=>['Customers only','RESET CUSTOMERS','Clear the customer directory and passenger suggestions. Original names and contact details remain on operational tickets and parcels. New activity repopulates the directory.'],
        'routes'=>['Routes only','RESET ROUTES','Remove route templates, stop assignments and rotations. Detach trips and cancel upcoming linked departures. Preserve buses, offices, pickup points, point fares and historical tickets. Resolve upcoming bookings and parcels first.'],
        'reports'=>['All current reports','RESET REPORTS','Permanently clear source tickets, reservations, sales, expenses, handovers and transfers. Restart trip and parcel reports. Preserve schedules, parcel deliveries, contacts and staff totals.'],
    ];

    public const TICKETS = '(SELECT id,trip_id,created_by,created_at,channel,payment_method,payment_status,amount,amount_paid,mpesa_mode,1 is_current
        FROM trip_passengers UNION ALL SELECT id,trip_id,created_by,created_at,channel,payment_method,payment_status,amount,amount_paid,mpesa_mode,0 FROM retained_ticket_sales)';

    public static function staffHistory(PDO $db, array &$rows): void
    {
        $history = $db->query("SELECT seller,SUM(qty),SUM(money) FROM (
            SELECT seller,quantity qty,total money FROM staff_report_totals WHERE kind IN ('bookings','tickets')
            UNION ALL SELECT created_by,0,amount_paid FROM retained_ticket_sales WHERE channel='office'
        ) h GROUP BY seller")->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_NUM);
        foreach ($rows as &$row) {
            [$count,$amount] = $history[$row['id']][0] ?? [0,0];
            $row['bookings'] += $count;
            $row['collected'] += $amount;
        }
    }

    public static function personalHistory(PDO $db, string $from, string $to, int $staff, int $office): array
    {
        $q = $db->prepare("SELECT seller,kind,method,SUM(total) total,SUM(quantity) qty
            FROM staff_report_totals JOIN admin_users u ON u.id=seller
            WHERE sale_day BETWEEN ? AND ? AND (?=0 OR seller=?) AND (?=0 OR u.office_id=?)
              AND kind!='bookings' GROUP BY seller,kind,method");
        $q->execute([$from,$to,$staff,$staff,$office,$office]);
        $history = [];
        foreach ($q as $entry) {
            $kind = $entry['kind'];
            $id = $entry['seller'];
            if ($kind==='transfers') {
                $history[$id]['transfers'] = (int)$entry['qty'];
                continue;
            }
            $source = ['tickets'=>'ticket','parcels'=>'parcel'][$kind] ?? 'extra';
            $keys = [$kind];
            if ($source==='extra') $keys[]='extras';
            if ($entry['method']==='cash') $keys[]='cash';
            if ($entry['method']==='mpesa') $keys[]=$source.'_mpesa';
            foreach ($keys as $key) {
                $history[$id][$key] = ($history[$id][$key] ?? 0) + $entry['total'];
            }
        }
        return $history;
    }

    public static function counts(PDO $db): array
    {
        $counts=[];
        foreach (['trip_passengers','bookings','retained_ticket_sales','parcels','expenses','extra_sales','frontdesk_sales_confirmations','passenger_profiles','routes','route_stops'] as $table) {
            $counts[$table]=(int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        }
        return $counts;
    }

    private static function mark(PDO $db,string $scope,string $table): void
    {
        $id=(int)$db->query("SELECT COALESCE(MAX(id),0) FROM $table")->fetchColumn();
        $db->prepare('INSERT INTO settings (setting_key,setting_value) VALUES (?,?)
            ON DUPLICATE KEY UPDATE setting_value=GREATEST(CAST(setting_value AS UNSIGNED),?)')
            ->execute(["cleanup_{$scope}_$table",$id,$id]);
    }

    private static function finances(PDO $db): void
    {
        // Retain de-identified daily totals for each user's personal report.
        $db->exec("INSERT INTO staff_report_totals
            SELECT created_by,DATE(created_at),'tickets',payment_method,0,SUM(amount_paid)
            FROM ".self::TICKETS." s WHERE created_by IS NOT NULL AND channel='office' AND payment_status!='failed' AND amount_paid>0
            GROUP BY created_by,DATE(created_at),payment_method
            UNION ALL SELECT recorded_by,DATE(created_at),'parcels',payment_method,0,SUM(amount_paid)
            FROM parcels WHERE recorded_by IS NOT NULL AND payment_status!='failed' AND status!='refunded' AND amount_paid>0
            GROUP BY recorded_by,DATE(created_at),payment_method
            UNION ALL SELECT seller_id,DATE(created_at),category,method,0,SUM(amount) FROM extra_sales
            GROUP BY seller_id,DATE(created_at),category,method
            UNION ALL SELECT transferred_by,DATE(created_at),'transfers','',COUNT(*),0 FROM seat_transfers
            GROUP BY transferred_by,DATE(created_at)");
        $db->exec("UPDATE trip_passengers SET amount=0,amount_paid=0,parcel_price=NULL,
            mpesa_checkout_id=NULL,mpesa_receipt=NULL,payment_reference=NULL");
        $db->exec("UPDATE bookings SET amount=0");
        $db->exec("UPDATE booking_parcels SET price=NULL");
        $db->exec("UPDATE parcels SET cost=0,amount_paid=0,mpesa_checkout_id=NULL,mpesa_receipt=NULL,payment_reference=NULL");
        foreach (['retained_ticket_sales','seat_transfers','extra_sales','expenses','frontdesk_sales_confirmations'] as $table) {
            $db->exec("DELETE FROM $table");
        }
    }

    private static function bookings(PDO $db,bool $keepMoney): void
    {
        $after=$db->query("SELECT setting_value FROM settings WHERE setting_key='cleanup_customers_trip_passengers'")->fetchColumn();
        $db->prepare("INSERT INTO retained_contacts
            SELECT passenger_name,COALESCE(phone,''),MAX(created_at) FROM trip_passengers
            WHERE payment_status!='failed' AND id>? GROUP BY passenger_name,COALESCE(phone,'')
            ON DUPLICATE KEY UPDATE last_activity=GREATEST(last_activity,VALUES(last_activity))")->execute([(int)$after]);
        $db->exec("INSERT INTO staff_report_totals SELECT created_by,DATE(created_at),'bookings','',COUNT(*),0
            FROM trip_passengers WHERE created_by IS NOT NULL AND channel='office' AND payment_status!='failed'
            GROUP BY created_by,DATE(created_at)");
        if ($keepMoney) {
            $db->exec("INSERT INTO retained_ticket_sales
                SELECT id,trip_id,created_by,created_at,channel,payment_method,payment_status,amount,amount_paid,mpesa_mode
                FROM trip_passengers WHERE payment_status!='failed'");
            $db->exec("INSERT INTO staff_report_totals SELECT transferred_by,DATE(created_at),'transfers','',COUNT(*),0
                FROM seat_transfers GROUP BY transferred_by,DATE(created_at)");
            $db->exec('DELETE FROM seat_transfers');
            $db->exec('UPDATE extra_sales SET ticket_id=NULL WHERE ticket_id IS NOT NULL');
        }
        foreach (['booking_parcels','trip_passengers','bookings'] as $table) $db->exec("DELETE FROM $table");
    }

    private static function routes(PDO $db): void
    {
        $used=$db->query("SELECT t.id FROM trips t JOIN routes r ON r.id=t.route_id
            WHERE t.status IN ('scheduled','departed') AND (t.travel_date>=CURDATE() OR t.status='departed')
            AND (EXISTS (SELECT 1 FROM trip_passengers p WHERE p.trip_id=t.id AND p.payment_status!='failed')
            OR EXISTS (SELECT 1 FROM parcels p WHERE p.trip_id=t.id)) LIMIT 1 FOR UPDATE")->fetchColumn();
        if ($used) throw new DomainException('Route cleanup stopped. Trip #'.$used.' still has passengers or parcels.');
        $db->exec("UPDATE trips t JOIN routes r ON r.id=t.route_id
            SET t.status=IF(t.status='scheduled' AND t.travel_date>=CURDATE(),'cancelled',t.status),t.route_id=NULL");
        $db->exec('UPDATE pickup_points SET route_id=NULL WHERE route_id IS NOT NULL');
        foreach (['route_stops','route_bus_rotation','routes'] as $table) $db->exec("DELETE FROM $table");
    }

    public static function run(PDO $db,int $actor,string $scope,string $confirm,string $password): void
    {
        if (!isset(self::OPTIONS[$scope]) || $confirm!==self::OPTIONS[$scope][1]) {
            throw new DomainException('Enter the exact confirmation phrase for this action.');
        }
        $db->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $db->beginTransaction();
        try {
            $q=$db->prepare("SELECT password_hash FROM admin_users WHERE id=? AND role='superadmin' AND status='active' AND must_change_password=0 FOR UPDATE");
            $q->execute([$actor]);
            if (!password_verify($password,(string)$q->fetchColumn())) throw new DomainException('Verify your superadmin password.');
            $counts=self::counts($db);
            if ($scope==='customers') {
                self::mark($db,'customers','trip_passengers');
                self::mark($db,'customers','parcels');
                $db->exec('DELETE FROM retained_contacts');
                $db->exec('DELETE FROM passenger_profiles');
            }
            if ($scope==='reports') {
                self::mark($db,'reports','trips');
                self::mark($db,'reports','parcels');
            }
            if (in_array($scope,['reports','combined','finances'],true)) self::finances($db);
            if (in_array($scope,['reports','combined','bookings'],true)) self::bookings($db,$scope==='bookings');
            if ($scope==='routes') self::routes($db);
            $db->prepare('INSERT INTO cleanup_log (actor_id,scope,counts) VALUES (?,?,?)')
                ->execute([$actor,$scope,json_encode($counts,JSON_THROW_ON_ERROR)]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
