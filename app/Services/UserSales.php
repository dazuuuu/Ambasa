<?php

namespace App\Services;

use PDO;

final class UserSales
{
    public const DAILY = [
        'ticket_mpesa' => 'Ticket M-Pesa', 'parcel_mpesa' => 'Parcel M-Pesa',
        'extra_mpesa' => 'Extra Sales M-Pesa', 'cash' => 'Cash Received', 'banking' => 'Expected Banking (Total)',
    ];
    public const SALES = [
        'tickets' => 'Ticket Sales', 'vouchers' => 'Voucher Tickets', 'parcels' => 'Parcel Sales',
        'cargo' => 'Cargo', 'upgrades' => 'Upgrade Seats', 'transfers' => 'Seat Transfer',
        'luggage' => 'Extra Luggage', 'other' => 'Other Income', 'sales' => 'Sales',
        'banking' => 'Expected Banking',
    ];

    public static function report(PDO $pdo, string $from, string $to, int $staff, int $office, bool $onlineOnly = false, bool $withHistory = false): array
    {
        $tickets = RecordCleanup::TICKETS;
        $history = $withHistory && !$onlineOnly ? RecordCleanup::personalHistory($pdo,$from,$to,$staff,$office) : [];
        $priorUsers = $history ? ' OR u.id IN ('.implode(',',array_map('intval',array_keys($history))).')' : '';
        // Aggregate each source separately so a ticket and a parcel never multiply each other.
        $stmt = $pdo->prepare("
            SELECT u.id, u.name, u.account_type, u.office_id, o.name office, o.main_location,
                   t.tickets, t.ticket_mpesa, p.parcels, p.parcel_mpesa,
                   COALESCE(t.cash,0) + COALESCE(p.cash,0) + COALESCE(a.cash,0) cash, x.transfers,
                   a.vouchers, a.cargo, a.upgrades, a.luggage, a.other, a.extra_mpesa, a.extras
            FROM admin_users u
            LEFT JOIN offices o ON o.id = u.office_id
            LEFT JOIN (
                SELECT created_by, SUM(amount_paid) tickets,
                       SUM(IF(payment_method='mpesa',amount_paid,0)) ticket_mpesa,
                       SUM(IF(payment_method='cash',amount_paid,0)) cash
                FROM $tickets sales WHERE channel='office' AND payment_status != 'failed'
                  AND created_at BETWEEN ? AND ? GROUP BY created_by
            ) t ON t.created_by = u.id
            LEFT JOIN (
                SELECT recorded_by, SUM(amount_paid) parcels,
                       SUM(IF(payment_method='mpesa',amount_paid,0)) parcel_mpesa,
                       SUM(IF(payment_method='cash',amount_paid,0)) cash
                FROM parcels WHERE payment_status != 'failed' AND status != 'refunded'
                  AND created_at BETWEEN ? AND ? GROUP BY recorded_by
            ) p ON p.recorded_by = u.id
            LEFT JOIN (
                SELECT transferred_by, COUNT(*) transfers FROM seat_transfers
                WHERE created_at BETWEEN ? AND ? GROUP BY transferred_by
            ) x ON x.transferred_by = u.id
            LEFT JOIN (
                SELECT seller_id, SUM(amount) extras,
                    SUM(IF(category='vouchers',amount,0)) vouchers,
                    SUM(IF(category='cargo',amount,0)) cargo,
                    SUM(IF(category='upgrades',amount,0)) upgrades,
                    SUM(IF(category='luggage',amount,0)) luggage,
                    SUM(IF(category='other',amount,0)) other,
                    SUM(IF(method='cash',amount,0)) cash,
                    SUM(IF(method='mpesa',amount,0)) extra_mpesa
                FROM extra_sales WHERE created_at BETWEEN ? AND ? GROUP BY seller_id
            ) a ON a.seller_id=u.id
            WHERE (? = 0 OR u.id = ?) AND (? = 0 OR u.office_id = ?)
              AND (u.account_type='frontdesk' OR (u.account_type='conductor' AND ?=u.id) OR t.tickets > 0 OR p.parcels > 0 OR x.transfers > 0 OR a.extras > 0 $priorUsers)
            ORDER BY o.main_location, o.name, u.name");
        $dates = [$from.' 00:00:00', $to.' 23:59:59'];
        $stmt->execute([...$dates, ...$dates, ...$dates, ...$dates, $staff, $staff, $office, $office, $staff]);
        // Key by office ID so identically named offices never share a subtotal.
        $groups = $headings = [];
        if (!$onlineOnly) {
            if (!$staff) {
                $branches = $pdo->prepare('SELECT id, name, main_location FROM offices
                    WHERE ?=0 OR id=? ORDER BY main_location, name, id');
                $branches->execute([$office, $office]);
                foreach ($branches as $branch) {
                    $id = $branch['id'];
                    $groups[$id] = [];
                    $headings[$id] = [$branch['main_location'] ?: 'Location not set', $branch['name']];
                }
            }
            foreach ($stmt as $row) {
                $id = (int)$row['office_id'];
                $headings[$id] = [$row['main_location'] ?: 'Location not set', $row['office'] ?: 'Unassigned'];
                foreach ($history[$row['id']] ?? [] as $column => $value) {
                    $row[$column] = ($row[$column] ?? 0) + $value;
                }
                $groups[$id][] = $row;
            }
            uasort($headings, static fn($a,$b) => strcasecmp($a[0],$b[0]) ?: strnatcasecmp($a[1],$b[1]));
        }
        if (!$staff && (!$office || $onlineOnly)) {
            $online = $pdo->prepare("SELECT 'Website' name, SUM(p.amount_paid) tickets,
                    SUM(IF(p.payment_method='mpesa',p.amount_paid,0)) ticket_mpesa,
                    SUM(IF(p.payment_method='cash',p.amount_paid,0)) cash
                FROM $tickets p JOIN trips t ON t.id=p.trip_id
                WHERE p.channel='online' AND p.payment_status != 'failed'
                  AND p.created_at BETWEEN ? AND ? AND (? = 0 OR t.office_id = ?)");
            $online->execute([...$dates, $office, $office]);
            $headings['Online'] = ['Online', null];
            $groups['Online'][] = $online->fetch();
        }

        $empty = array_fill_keys(array_keys(self::DAILY + self::SALES), 0);
        $totals = $empty;
        $subtotals = [];
        $rows = $locations = [];
        foreach ($headings as $heading => [$location, $officeName]) {
            $locationKey = $heading === 'Online' ? 'web' : 'town:'.mb_strtolower($location);
            $locations[$locationKey]['title'] ??= $location;
            $locations[$locationKey]['offices'][$heading] = $officeName;
            $rows[$heading] = [];
            $users = $groups[$heading];
            $subtotals[$heading] = $empty;
            foreach ($users as $user) {
                $user['sales'] = $user['banking'] = round(($user['tickets'] ?? 0) + ($user['parcels'] ?? 0) + ($user['extras'] ?? 0), 2);
                foreach ($totals as $key => $value) {
                    $user[$key] ??= 0;
                    $subtotals[$heading][$key] = round($subtotals[$heading][$key] + $user[$key], 2);
                    $totals[$key] = round($value + $user[$key], 2);
                }
                $rows[$heading][] = $user;
            }
        }
        return ['locations' => $locations, 'groups' => $rows, 'subtotals' => $subtotals, 'totals' => $totals];
    }

    public static function csv(array $report, bool $payments = false): void
    {
        $columns = $payments ? self::DAILY : self::SALES;
        $out = fopen('php://output', 'w');
        $write = static function (string $label, ?array $values) use ($columns, $out) {
            $label = preg_replace('/^([=+@-])/', "'$1", ltrim($label));
            $cells = array_map(fn($key) => $values[$key] ?? '', array_keys($columns));
            fputcsv($out, [$label, ...$cells], ',', '"', '');
        };
        foreach ($report['locations'] as $location) {
            $write($location['title'], null);
            foreach ($location['offices'] as $id => $officeName) {
                if ($officeName !== null) $write($officeName, null);
                $write('User', $columns);
                foreach ($report['groups'][$id] as $user) {
                    $write($user['name'], $user);
                }
                $write('Sub-Totals', $report['subtotals'][$id]);
            }
        }
        $write('Totals', $report['totals']);
        fclose($out);
    }
}
