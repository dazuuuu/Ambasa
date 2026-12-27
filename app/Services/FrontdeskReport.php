<?php
namespace App\Services;

use PDO;

final class FrontdeskReport
{
    // Every tile on the Reports home grid, in the order it's shown. A null
    // url means the report isn't built yet — the tile shows as "Coming soon".
    public const TILES = [
        'passenger_manifest' => ['Passenger Manifest', '/admin/reports/manifest-trips'],
        'submit_agent_expenses' => ['Submit Agent Expenses', '/admin/my-expenses'],
        'parcel_cnote_control' => ['Parcel C.Note Control', '/admin/reports?tab=notes'],
        'ticket_teller_sales_report' => ['Ticket Teller Sales Report', '/admin/reports/ticket-teller'],
        'expenses_report' => ['Expenses Report', null],
        'parcel_teller_report' => ['Parcel Teller Report', null],
        'parcels_manifest_report' => ['Parcels Manifest Report', '/admin/reports?tab=manifest'],
        'teller_report' => ['Teller Report', null],
        'parcel_branch_sales' => ['Parcel Branch Sales', null],
        'parcels_teller_sales_report' => ['Parcels Teller Sales Report', null],
        'occupancy_report' => ['Occupancy Report', null],
        'revenue_per_km' => ['Revenue per KM', null],
        'parcel_items_summary' => ['Parcel Items Summary', '/admin/reports/parcel-items'],
        'daily_route_wise_report' => ['Daily Route Wise Report', null],
        'fleet_usage_report' => ['Fleet Usage Report', null],
        'my_sales' => ['My Sales', '/admin/reports/my-sales'],
        'daily_route_bookings_report' => ['Daily Route Bookings Report', null],
        'parcels_dispatched_report' => ['Parcels Dispatched Report', '/admin/reports/parcel-dispatched'],
        'branch_bookings_collection_report' => ['Branch Bookings Collection Report', null],
        'parcels_received_report' => ['Parcels Received Report', '/admin/reports/parcel-received'],
        'parcel_summary' => ['Parcel Summary', null],
        'parcels_collection_report' => ['Parcels Collection Report', '/admin/reports/parcel-collection'],
        'parcel_agent_sales' => ['Parcel Agent Sales', '/admin/reports/parcel-agent-sales'],
        'parcels_per_route_report' => ['Parcels Per Route Report', null],
        'parcel_counter_wise' => ['Parcel Counter Wise', '/admin/reports/parcel-counter-wise'],
        'finance_report' => ['Finance Report', '/admin/finances'],
    ];

    // Maps a legacy ?tab= value (or the /admin/my-expenses path) to the tile
    // slug it corresponds to, so existing routes can be permission-checked.
    public const TAB_SLUGS = [
        'passengers' => 'passenger_manifest', 'notes' => 'parcel_cnote_control',
        'manifest' => 'parcels_manifest_report', 'items' => 'parcel_items_summary',
        'collections' => 'parcels_collection_report', 'sales' => 'my_sales',
    ];

    public static function manifestTrips(PDO $db, int $officeId, string $date): array
    {
        $stmt = $db->prepare("SELECT t.id, b.name bus_name, b.plate_number, COALESCE(b.total_seats,49) AS total_seats, t.departure_time,
                t.origin, t.destination,
                stop.arrived_at,
                TRIM(CONCAT(driver.first_name,' ',COALESCE(driver.last_name,''))) AS driver_name,
                TRIM(CONCAT(conductor.first_name,' ',COALESCE(conductor.last_name,''))) AS conductor_name,
                (SELECT COUNT(*) FROM trip_passengers p WHERE p.trip_id = t.id AND p.payment_status != 'failed') total_tickets
            FROM trips t LEFT JOIN buses b ON b.id = t.bus_id
            LEFT JOIN staff_members driver ON driver.id = t.driver_staff_id
            LEFT JOIN staff_members conductor ON conductor.id = t.conductor_staff_id
            LEFT JOIN trip_stop_events stop ON stop.trip_id = t.id AND stop.office_id = t.arrival_office_id
            WHERE t.office_id = ? AND t.travel_date = ? ORDER BY t.departure_time");
        $stmt->execute([$officeId, $date]);
        return $stmt->fetchAll();
    }

    public static function ticketTellerSales(PDO $db, int $officeId, string $from, string $to, int $staffId, array $methods): array
    {
        $where = ["tp.channel='office'", "tp.payment_status != 'failed'", 'tp.created_at BETWEEN ? AND ?'];
        $params = [$from.' 00:00:00', $to.' 23:59:59'];
        if ($officeId) { $where[] = 't.office_id = ?'; $params[] = $officeId; }
        if ($staffId) { $where[] = 'tp.created_by = ?'; $params[] = $staffId; }
        if ($methods) {
            $where[] = 'tp.payment_method IN (' . implode(',', array_fill(0, count($methods), '?')) . ')';
            array_push($params, ...$methods);
        }
        $sql = "SELECT u.name teller_name, tp.id, tp.created_at booked_on, o.name counter,
                CONCAT(t.origin,'-',t.destination) route,
                COALESCE(NULLIF(tp.pickup_point,''),t.origin) pickup, COALESCE(NULLIF(tp.dropoff_point,''),t.destination) dropoff,
                t.travel_date, t.departure_time, tp.created_at booking_time,
                COALESCE(tp.seat_label,tp.seat_number) seat_no, tp.passenger_name,
                tp.amount seat_amt, GREATEST(tp.amount - tp.amount_paid,0) discount_amt, tp.amount_paid final_amt,
                tp.payment_method
            FROM trip_passengers tp
            JOIN trips t ON t.id = tp.trip_id
            LEFT JOIN admin_users u ON u.id = tp.created_by
            LEFT JOIN offices o ON o.id = t.office_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY tp.payment_method, tp.created_at";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Per-agent (recorded_by) parcel sales totals — staffId=0 shows every
    // agent (admin/superadmin view), a specific id scopes to just that agent
    // (frontdesk view, where only your own figures should ever show).
    public static function parcelAgentSales(PDO $db, string $from, string $to, int $officeId = 0, int $staffId = 0): array
    {
        $where = ['DATE(p.created_at) BETWEEN ? AND ?', "p.status != 'refunded'"];
        $params = [$from, $to];
        if ($officeId) { $where[] = 'p.origin_office_id = ?'; $params[] = $officeId; }
        if ($staffId) { $where[] = 'p.recorded_by = ?'; $params[] = $staffId; }
        $sql = "SELECT u.id AS agent_id, COALESCE(u.name,'—') AS agent_name, COALESCE(o.name,'—') AS office_name,
                    COUNT(*) AS parcel_count, COALESCE(SUM(p.cost),0) AS total_cost, COALESCE(SUM(p.amount_paid),0) AS total_paid
                FROM parcels p
                LEFT JOIN admin_users u ON u.id = p.recorded_by
                LEFT JOIN offices o ON o.id = p.origin_office_id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY u.id, o.id
                ORDER BY office_name, agent_name";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Every frontdesk account on file — feeds the "Select a user" dropdown
    // on the frontdesk Parcel Agent Sales report, so any desk can switch to
    // see another desk's totals, not just a list of whoever has already
    // recorded a parcel. Scoped to one office (officeId > 0) so a desk can
    // only switch between its own office's co-workers, never another
    // office's — parcel sales must never mix across offices.
    public static function frontdeskAgents(PDO $db, int $officeId = 0): array
    {
        $where = "account_type = 'frontdesk' AND status = 'active'" . ($officeId ? ' AND office_id = ?' : '');
        $stmt = $db->prepare("SELECT id, name FROM admin_users WHERE $where ORDER BY name");
        $stmt->execute($officeId ? [$officeId] : []);
        return $stmt->fetchAll();
    }

    // Every agent who has ever recorded a parcel — feeds the "Select a
    // user" dropdown on the Parcel Agent Sales report, scoped to one office
    // for a non-superadmin so they only ever see their own office's agents.
    public static function parcelAgents(PDO $db, int $officeId = 0): array
    {
        $where = $officeId ? 'WHERE p.origin_office_id = ?' : '';
        $sql = "SELECT DISTINCT u.id, u.name FROM parcels p JOIN admin_users u ON u.id = p.recorded_by $where ORDER BY u.name";
        $stmt = $db->prepare($sql);
        $stmt->execute($officeId ? [$officeId] : []);
        return $stmt->fetchAll();
    }

    // One row per parcel for a single agent — the detailed version of
    // parcelAgentSales() above, which only gives per-agent totals.
    public static function parcelAgentSalesDetail(PDO $db, string $from, string $to, int $staffId, int $officeId = 0): array
    {
        $where = ['DATE(p.created_at) BETWEEN ? AND ?', 'p.recorded_by = ?'];
        $params = [$from, $to, $staffId];
        if ($officeId) { $where[] = 'p.origin_office_id = ?'; $params[] = $officeId; }
        $sql = "SELECT p.*, oo.name AS origin_office_name, do.name AS destination_office_name, u.name AS agent_name
                FROM parcels p
                LEFT JOIN offices oo ON oo.id = p.origin_office_id
                LEFT JOIN offices do ON do.id = p.destination_office_id
                LEFT JOIN admin_users u ON u.id = p.recorded_by
                WHERE " . implode(' AND ', $where) . '
                ORDER BY p.created_at DESC';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function parcelDisplayStatus(array $p): string
    {
        if ($p['status'] === 'picked_up') return 'Picked Up';
        if ($p['status'] === 'lost') return 'Lost';
        if ($p['status'] === 'refunded') return 'Refunded';
        if ($p['status'] === 'arrived') return 'Received';
        if ($p['status'] === 'in_transit') return 'Dispatched';
        return 'Waiting dispatch';
    }

    public static function parcelItems(PDO $db, int $seller, int $officeId, string $from, string $to, string $status): array
    {
        $where = ['p.recorded_by = ?', 'DATE(p.created_at) BETWEEN ? AND ?'];
        $params = [$seller, $from, $to];
        if ($officeId) { $where[] = 'p.destination_office_id = ?'; $params[] = $officeId; }
        $stmt = $db->prepare("SELECT p.*, u.name created_by_name FROM parcels p
            LEFT JOIN admin_users u ON u.id = p.recorded_by
            WHERE " . implode(' AND ', $where) . ' ORDER BY p.created_at DESC');
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        if ($status !== '') $rows = array_values(array_filter($rows, fn($p) => self::parcelDisplayStatus($p) === $status));
        return $rows;
    }

    // "Dispatched" = parcels this office recorded (took in from a sender) on
    // the day — a parcel goes in_transit toward its destination the moment
    // it's booked, since there's no separate hold-then-dispatch step yet.
    // $seller is unused now — this report is global (every agent's
    // dispatches), not scoped to whoever happens to be viewing it.
    public static function parcelDispatched(PDO $db, int $seller, ?int $sendingOffice, ?int $receivingOffice, string $from, string $to): array
    {
        $where = ['DATE(p.created_at) BETWEEN ? AND ?'];
        $params = [$from, $to];
        if ($sendingOffice) { $where[] = 'p.origin_office_id = ?'; $params[] = $sendingOffice; }
        if ($receivingOffice) { $where[] = 'p.destination_office_id = ?'; $params[] = $receivingOffice; }
        $stmt = $db->prepare("SELECT p.*, u.name agent_name FROM parcels p
            LEFT JOIN admin_users u ON u.id = p.recorded_by
            WHERE " . implode(' AND ', $where) . ' ORDER BY p.created_at DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // "Received" = parcels this office's staff received off an incoming bus
    // via the existing Receive Parcels action (status in_transit -> arrived).
    public static function parcelReceived(PDO $db, int $seller, ?int $sendingOffice, ?int $receivingOffice, string $from, string $to): array
    {
        $where = ['p.received_at IS NOT NULL', 'DATE(p.received_at) BETWEEN ? AND ?'];
        $params = [$from, $to];
        if ($sendingOffice) { $where[] = 'p.origin_office_id = ?'; $params[] = $sendingOffice; }
        if ($receivingOffice) { $where[] = 'p.destination_office_id = ?'; $params[] = $receivingOffice; }
        $stmt = $db->prepare("SELECT p.*, u.name agent_name FROM parcels p
            LEFT JOIN admin_users u ON u.id = p.received_by
            WHERE " . implode(' AND ', $where) . ' ORDER BY p.received_at DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function parcelCollection(PDO $db, int $seller, ?int $sendingOffice, ?int $receivingOffice, string $from, string $to): array
    {
        $where = ["p.status = 'picked_up'", 'DATE(p.picked_up_at) BETWEEN ? AND ?'];
        $params = [$from, $to];
        if ($sendingOffice) { $where[] = 'p.origin_office_id = ?'; $params[] = $sendingOffice; }
        if ($receivingOffice) { $where[] = 'p.destination_office_id = ?'; $params[] = $receivingOffice; }
        $stmt = $db->prepare("SELECT p.*, u.name agent_name FROM parcels p
            LEFT JOIN admin_users u ON u.id = p.picked_up_by
            WHERE " . implode(' AND ', $where) . ' ORDER BY p.picked_up_at DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // $method narrows the whole report to one payment method only (e.g. just
    // cash, or just mpesa) — '' shows every method, broken out by column.
    public static function parcelCounterWise(PDO $db, int $officeId, string $from, string $to, string $method = ''): array
    {
        $where = ['(? = 0 OR p.origin_office_id = ?)', 'DATE(p.created_at) BETWEEN ? AND ?',
            "p.payment_status != 'failed'", "p.status != 'refunded'"];
        $params = [$officeId, $officeId, $from, $to];
        if (in_array($method, ['cash', 'mpesa'], true)) {
            $where[] = 'p.payment_method = ?';
            $params[] = $method;
        }
        $stmt = $db->prepare("SELECT o.name counter, COALESCE(NULLIF(o.main_location,''),o.name) branch,
                COUNT(*) parcels,
                SUM(IF(p.payment_method='cash',p.amount_paid,0)) cash,
                SUM(IF(p.payment_method='mpesa',p.amount_paid,0)) mpesa,
                SUM(p.amount_paid) total
            FROM parcels p JOIN offices o ON o.id = p.origin_office_id
            WHERE " . implode(' AND ', $where) . "
            GROUP BY o.id, o.name, branch ORDER BY branch, o.name");
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function mySalesSummary(PDO $db, int $staff, string $day): array
    {
        $tickets = \App\Services\RecordCleanup::TICKETS;
        $stmt = $db->prepare("SELECT
                COALESCE((SELECT SUM(amount_paid) FROM parcels
                    WHERE recorded_by = ? AND payment_status != 'failed' AND status != 'refunded'
                      AND DATE(created_at) = ?), 0) parcel_sales,
                COALESCE((SELECT SUM(amount_paid) FROM $tickets sales
                    WHERE created_by = ? AND channel = 'office' AND payment_status != 'failed'
                      AND DATE(created_at) = ?), 0) ticket_sales,
                COALESCE((SELECT SUM(amount) FROM expenses
                    WHERE recorded_by = ? AND expense_date = ?), 0) total_expenses,
                COALESCE((SELECT SUM(amount) FROM cash_forwards
                    WHERE from_user = ? AND forward_date = ?), 0) forwarded");
        $stmt->execute([$staff, $day, $staff, $day, $staff, $day, $staff, $day]);
        $row = $stmt->fetch();
        $ticketSwap = 0.0;
        $totalNet = round((float) $row['parcel_sales'] + (float) $row['ticket_sales'] + $ticketSwap, 2);
        $cashInHand = round($totalNet - (float) $row['total_expenses'] - (float) $row['forwarded'], 2);
        return [
            'parcel_sales' => (float) $row['parcel_sales'],
            'ticket_sales' => (float) $row['ticket_sales'],
            'ticket_swap_sales' => $ticketSwap,
            'total_net' => $totalNet,
            'total_expenses' => (float) $row['total_expenses'],
            'forwarded' => (float) $row['forwarded'],
            'cash_in_hand' => $cashInHand,
        ];
    }

    public static function mySalesSummaryRange(PDO $db, int $staff, string $from, string $to): array
    {
        $tickets = \App\Services\RecordCleanup::TICKETS;
        $stmt = $db->prepare("SELECT
                COALESCE((SELECT SUM(amount_paid) FROM parcels
                    WHERE recorded_by = ? AND payment_status != 'failed' AND status != 'refunded'
                      AND DATE(created_at) BETWEEN ? AND ?), 0) parcel_sales,
                COALESCE((SELECT SUM(amount_paid) FROM $tickets sales
                    WHERE created_by = ? AND channel = 'office' AND payment_status != 'failed'
                      AND DATE(created_at) BETWEEN ? AND ?), 0) ticket_sales,
                COALESCE((SELECT SUM(amount) FROM expenses
                    WHERE recorded_by = ? AND expense_date BETWEEN ? AND ?), 0) total_expenses,
                COALESCE((SELECT SUM(amount) FROM cash_forwards
                    WHERE from_user = ? AND forward_date BETWEEN ? AND ?), 0) forwarded");
        $stmt->execute([$staff, $from, $to, $staff, $from, $to, $staff, $from, $to, $staff, $from, $to]);
        $row = $stmt->fetch();
        $ticketSwap = 0.0;
        $totalNet = round((float) $row['parcel_sales'] + (float) $row['ticket_sales'] + $ticketSwap, 2);
        $cashInHand = round($totalNet - (float) $row['total_expenses'] - (float) $row['forwarded'], 2);
        return [
            'parcel_sales' => (float) $row['parcel_sales'],
            'ticket_sales' => (float) $row['ticket_sales'],
            'ticket_swap_sales' => $ticketSwap,
            'total_net' => $totalNet,
            'total_expenses' => (float) $row['total_expenses'],
            'forwarded' => (float) $row['forwarded'],
            'cash_in_hand' => $cashInHand,
        ];
    }

    public static function cashForwardRecipients(PDO $db, int $officeId): array
    {
        $stmt = $db->prepare("SELECT id, name, account_type FROM admin_users
            WHERE status = 'active' AND account_type IN ('manager','admin','superadmin')
              AND (account_type IN ('admin','superadmin') OR office_id = ?)
            ORDER BY name");
        $stmt->execute([$officeId]);
        return $stmt->fetchAll();
    }

    public static function recordCashForward(PDO $db, int $from, int $to, string $day, string $amount, string $comment): void
    {
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $amount) || (float) $amount <= 0) {
            throw new \DomainException('Enter a positive KES amount with up to two decimal places.');
        }
        $comment = trim($comment);
        if (mb_strlen($comment) > 255) throw new \DomainException('Comment is too long.');
        $stmt = $db->prepare('INSERT INTO cash_forwards (from_user, to_user, forward_date, amount, comment)
            VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$from, $to, $day, $amount, $comment !== '' ? $comment : null]);
    }

    // Every frontdesk account sees every report — this is staff at a real
    // business, not individually rationed permissions; the per-slug
    // allow-list this used to check is no longer enforced.
    public static function allowed(?string $raw, string $slug): bool
    {
        return true;
    }

    public const TABS = ['sales'=>'Overall sales', 'bookings'=>'Bookings', 'online'=>'Online Bookings Approved', 'parcels'=>'Parcels'];
    public const DETAILS = [
        'passengers'=>'Passenger Manifest', 'loading'=>'Loading Sheet', 'notes'=>'Parcel C.note Control',
        'collections'=>'Parcel Collection Report', 'items'=>'Parcel Items Summary', 'manifest'=>'Parcel Manifest Report',
    ];

    // Use travel dates for manifests, pickup dates for collections and issue dates for receipts.
    public static function details(PDO $db, int $seller, string $from, string $to, string $tab, int $tripId = 0): array
    {
        if ($seller < 1 || !isset(self::DETAILS[$tab])) throw new \InvalidArgumentException('Invalid personal report.');
        $sql = match ($tab) {
            'passengers'=>"SELECT t.travel_date AS Travel, t.departure_time AS Departure, b.name AS Bus,
                COALESCE(NULLIF(p.pickup_point,''),t.origin) AS Pickup,
                COALESCE(NULLIF(p.dropoff_point,''),t.destination) AS Destination,
                COALESCE(p.seat_label,p.seat_number) AS Seat, p.passenger_name AS Passenger, p.receipt_number AS Ticket
                FROM trip_passengers p JOIN trips t ON t.id=p.trip_id LEFT JOIN buses b ON b.id=t.bus_id
                WHERE p.created_by=? AND p.channel='office' AND p.payment_status='paid'
                  AND t.travel_date BETWEEN ? AND ? ".($tripId ? 'AND t.id=?' : '')."
                  ORDER BY t.travel_date,t.departure_time,t.id,p.seat_number",
            'notes'=>"SELECT created_at AS Issued, receipt_number AS Receipt, parcel_code AS Code,
                sender_name AS Sender, destination AS Destination, payment_status AS Payment, amount_paid AS KES
                FROM parcels WHERE recorded_by=? AND DATE(created_at) BETWEEN ? AND ? ORDER BY created_at DESC",
            'collections'=>"SELECT picked_up_at AS Collected, parcel_code AS Code, item_name AS Item,
                destination AS Destination, recipient_name AS Recipient
                FROM parcels WHERE (recorded_by=? OR received_by=?) AND status='picked_up'
                AND DATE(picked_up_at) BETWEEN ? AND ? ORDER BY picked_up_at DESC",
            'items'=>"SELECT item_name AS Item, COUNT(*) AS Parcels, SUM(quantity) AS Quantity,
                SUM(amount_paid) AS KES FROM parcels WHERE recorded_by=? AND DATE(created_at) BETWEEN ? AND ?
                AND payment_status!='failed' AND status!='refunded' GROUP BY item_name ORDER BY item_name",
            'loading','manifest'=>"SELECT t.travel_date AS Travel, t.departure_time AS Departure, b.name AS Bus,
                p.parcel_code AS Code, p.origin AS Origin, p.destination AS Destination, p.item_name AS Item,
                p.quantity AS Quantity, p.status AS Status
                FROM parcels p JOIN trips t ON t.id=p.trip_id LEFT JOIN buses b ON b.id=t.bus_id
                WHERE p.recorded_by=? AND t.travel_date BETWEEN ? AND ? AND p.payment_status!='failed'
                AND p.status!='refunded' ".($tab==='loading' ? "AND p.status='in_transit'" : "")."
                ORDER BY t.travel_date,t.departure_time,t.id,p.destination,p.id",
        };
        $query = $db->prepare($sql);
        $params = $tab==='collections' ? [$seller,$seller,$from,$to] : [$seller,$from,$to];
        if ($tab === 'passengers' && $tripId) $params[] = $tripId;
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public const COLUMNS = [
        'bookings'=>['day'=>'Booking date','tickets'=>'Tickets','paid'=>'Paid','pending'=>'Pending','collected'=>'Collected (KES)'],
        'online'=>['day'=>'Approval date','tickets'=>'Tickets','paid'=>'Paid','pending'=>'Pending','collected'=>'Collected (KES)'],
        'parcels'=>['day'=>'Activity date','sent'=>'Sent','received'=>'Received','collected'=>'Collected (KES)'],
    ];

    public static function daily(PDO $db, int $seller, string $from, string $to, string $tab): array
    {
        if ($seller < 1 || !isset(self::COLUMNS[$tab])) throw new \InvalidArgumentException('Invalid personal report.');
        $range = [$seller, $from.' 00:00:00', $to.' 23:59:59'];
        if ($tab === 'bookings') {
            $query = $db->prepare("SELECT DATE(created_at) day, COUNT(*) tickets,
                    SUM(payment_status='paid') paid, SUM(payment_status='pending') pending, SUM(amount_paid) collected
                FROM trip_passengers WHERE created_by=? AND channel='office' AND created_at BETWEEN ? AND ?
                    AND payment_status!='failed' GROUP BY DATE(created_at) ORDER BY day DESC");
            $query->execute($range);
        } elseif ($tab === 'online') {
            // Online bookings this frontdesk account itself approved (manual
            // M-Pesa Paybill confirmation), grouped by the day they approved it.
            $query = $db->prepare("SELECT DATE(approved_at) day, COUNT(*) tickets,
                    SUM(payment_status='paid') paid, SUM(payment_status='pending') pending, SUM(amount_paid) collected
                FROM trip_passengers WHERE approved_by=? AND channel='online' AND approved_at BETWEEN ? AND ?
                    AND payment_status!='failed' GROUP BY DATE(approved_at) ORDER BY day DESC");
            $query->execute($range);
        } else {
            // Receiving a parcel is activity, but only the sender records the payment.
            $query = $db->prepare("SELECT day, SUM(sent) sent, SUM(received) received, SUM(collected) collected
                FROM (
                    SELECT DATE(created_at) day, 1 sent, 0 received,
                        IF(payment_status!='failed' AND status!='refunded',amount_paid,0) collected
                    FROM parcels WHERE recorded_by=? AND created_at BETWEEN ? AND ?
                    UNION ALL
                    SELECT DATE(received_at), 0, 1, 0 FROM parcels WHERE received_by=? AND received_at BETWEEN ? AND ?
                ) activity GROUP BY day ORDER BY day DESC");
            $query->execute([...$range,...$range]);
        }
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function csv(string $tab, array $rows): void
    {
        $out = fopen('php://output', 'w');
        fputcsv($out, array_values(self::COLUMNS[$tab]), ',', '"', '');
        foreach ($rows as $row) fputcsv($out, array_values($row), ',', '"', '');
        fclose($out);
    }
}
