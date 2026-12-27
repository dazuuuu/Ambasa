<?php
namespace App\Services;

use PDO;

/**
 * Powers the admin "Finance report" page: one shared layout, four
 * switchable datasets (passengers, frontdesk ticket sales, frontdesk
 * parcel sales, finances/all-transactions), scoped by office/agent and a
 * from–to date range, with the same breakdown tables under every dataset.
 */
final class TransactionRegister
{
    public const DATASETS = [
        'passengers'        => 'Passengers',
        'frontdesk_sales'   => 'Frontdesk Sales',
        'frontdesk_parcels' => 'Frontdesk Parcel Sales',
        'finances'          => 'Finances',
    ];

    public static function report(PDO $db, string $dataset, string $from, string $to, int $officeId, int $agentId): array
    {
        $rows = match ($dataset) {
            'frontdesk_sales'   => self::passengerRows($db, $from, $to, $officeId, $agentId, true),
            'frontdesk_parcels' => self::parcelRows($db, $from, $to, $officeId, $agentId),
            'finances'          => array_merge(
                self::passengerRows($db, $from, $to, $officeId, $agentId, false),
                self::parcelRows($db, $from, $to, $officeId, $agentId),
                self::expenseRows($db, $from, $to, $officeId, $agentId)
            ),
            default             => self::passengerRows($db, $from, $to, $officeId, $agentId, false),
        };
        usort($rows, static fn ($a, $b) => $b['date'] <=> $a['date']);
        return ['rows' => $rows, 'breakdown' => self::breakdown($rows)];
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'paid', 'approved' => 'Approved',
            'failed', 'rejected' => 'Rejected',
            default => 'Pending',
        };
    }

    private static function methodLabel(?string $method): string
    {
        return match ($method) {
            'mpesa' => 'M-Pesa',
            'cash' => 'Cash',
            'manual' => 'Bank Transfer',
            'card' => 'Credit Card',
            'cheque' => 'Cheque',
            default => 'Other',
        };
    }

    private static function passengerRows(PDO $db, string $from, string $to, int $officeId, int $agentId, bool $frontdeskOnly): array
    {
        $tickets = RecordCleanup::TICKETS;
        $sql = "SELECT p.id, CONCAT('TKT-', p.id) ref,
                DATE(p.created_at) day, t.office_id, o.name office_name,
                CONCAT(t.origin, ' to ', t.destination) route,
                p.channel, p.payment_method, p.payment_status, p.amount_paid, p.created_by,
                u.name agent_name
            FROM $tickets p
            JOIN trips t ON t.id = p.trip_id
            LEFT JOIN offices o ON o.id = t.office_id
            LEFT JOIN admin_users u ON u.id = p.created_by
            WHERE DATE(p.created_at) BETWEEN ? AND ? AND p.amount_paid > 0 AND p.payment_status != 'failed'
              AND (? = 0 OR t.office_id = ?) AND (? = 0 OR p.created_by = ?)"
            . ($frontdeskOnly ? " AND p.channel = 'office'" : '')
            . ' ORDER BY p.created_at DESC';
        $q = $db->prepare($sql);
        $q->execute([$from, $to, $officeId, $officeId, $agentId, $agentId]);
        $rows = [];
        foreach ($q as $r) {
            $rows[] = [
                'id' => $r['ref'],
                'date' => $r['day'],
                'office' => $r['office_name'] ?: 'Unassigned',
                'department' => $r['route'] ?: '—',
                'type' => $r['channel'] === 'online' ? 'Online Sale' : 'Frontdesk Sale',
                'category' => 'Ticket',
                'amount' => (float) $r['amount_paid'],
                'method' => $r['channel'] === 'online' ? 'Online' : self::methodLabel($r['payment_method']),
                'approval' => self::statusLabel($r['payment_status']),
                'person' => $r['agent_name'] ?: ($r['channel'] === 'online' ? 'Online' : 'Unassigned'),
                'sign' => (float) $r['amount_paid'],
                'notes' => $r['ref'],
            ];
        }
        return $rows;
    }

    private static function parcelRows(PDO $db, string $from, string $to, int $officeId, int $agentId): array
    {
        $sql = "SELECT p.parcel_code, DATE(p.created_at) day, p.origin_office_id, o.name office_name,
                CONCAT(p.origin, ' to ', p.destination) route, p.item_name,
                p.payment_method, p.payment_status, p.amount_paid, p.recorded_by, u.name agent_name,
                p.waybill_number
            FROM parcels p
            LEFT JOIN offices o ON o.id = p.origin_office_id
            LEFT JOIN admin_users u ON u.id = p.recorded_by
            WHERE DATE(p.created_at) BETWEEN ? AND ? AND p.amount_paid > 0 AND p.payment_status != 'failed'
              AND (? = 0 OR p.origin_office_id = ?) AND (? = 0 OR p.recorded_by = ?)
            ORDER BY p.created_at DESC";
        $q = $db->prepare($sql);
        $q->execute([$from, $to, $officeId, $officeId, $agentId, $agentId]);
        $rows = [];
        foreach ($q as $r) {
            $rows[] = [
                'id' => $r['parcel_code'],
                'date' => $r['day'],
                'office' => $r['office_name'] ?: 'Unassigned',
                'department' => $r['route'] ?: '—',
                'type' => 'Parcel Sale',
                'category' => $r['item_name'] ?: 'Parcel',
                'amount' => (float) $r['amount_paid'],
                'method' => self::methodLabel($r['payment_method']),
                'approval' => self::statusLabel($r['payment_status']),
                'person' => $r['agent_name'] ?: 'Unassigned',
                'sign' => (float) $r['amount_paid'],
                'notes' => $r['waybill_number'] ?: $r['parcel_code'],
            ];
        }
        return $rows;
    }

    private static function expenseRows(PDO $db, string $from, string $to, int $officeId, int $agentId): array
    {
        $sql = "SELECT e.id, e.expense_date day, e.office_id, o.name office_name, e.category, e.description,
                e.amount, e.approval_status, e.recorded_by, u.name agent_name
            FROM expenses e
            LEFT JOIN offices o ON o.id = e.office_id
            LEFT JOIN admin_users u ON u.id = e.recorded_by
            WHERE e.expense_date BETWEEN ? AND ?
              AND (? = 0 OR e.office_id = ?) AND (? = 0 OR e.recorded_by = ?)
            ORDER BY e.expense_date DESC";
        $q = $db->prepare($sql);
        $q->execute([$from, $to, $officeId, $officeId, $agentId, $agentId]);
        $rows = [];
        foreach ($q as $r) {
            $rows[] = [
                'id' => 'EXP-' . $r['id'],
                'date' => $r['day'],
                'office' => $r['office_name'] ?: 'Unassigned',
                'department' => '—',
                'type' => 'Expense',
                'category' => $r['category'] ?: 'Other Expense',
                'amount' => (float) $r['amount'],
                'method' => 'Other',
                'approval' => self::statusLabel($r['approval_status']),
                'person' => $r['agent_name'] ?: 'Unassigned',
                'sign' => -(float) $r['amount'],
                'notes' => $r['description'] ?: '',
            ];
        }
        return $rows;
    }

    private static function breakdown(array $rows): array
    {
        $groups = ['office' => [], 'department' => [], 'category' => [], 'approval' => [], 'person' => [], 'method' => [], 'month' => []];
        $overall = ['transactions' => 0, 'revenue' => 0.0, 'expenses' => 0.0, 'approved_revenue' => 0.0, 'approved_expenses' => 0.0];
        foreach ($rows as $r) {
            $keys = [
                'office' => $r['office'],
                'department' => $r['department'],
                'category' => $r['category'],
                'approval' => $r['approval'],
                'person' => $r['person'],
                'method' => $r['method'],
                'month' => date('M', strtotime($r['date'])),
            ];
            $isRevenue = $r['sign'] >= 0;
            foreach ($keys as $group => $label) {
                $groups[$group][$label] ??= ['transactions' => 0, 'revenue' => 0.0, 'expenses' => 0.0, 'approved_revenue' => 0.0, 'approved_expenses' => 0.0];
                $groups[$group][$label]['transactions']++;
                if ($isRevenue) {
                    $groups[$group][$label]['revenue'] += $r['sign'];
                    if ($r['approval'] === 'Approved') $groups[$group][$label]['approved_revenue'] += $r['sign'];
                } else {
                    $groups[$group][$label]['expenses'] += abs($r['sign']);
                    if ($r['approval'] === 'Approved') $groups[$group][$label]['approved_expenses'] += abs($r['sign']);
                }
            }
            $overall['transactions']++;
            if ($isRevenue) {
                $overall['revenue'] += $r['sign'];
                if ($r['approval'] === 'Approved') $overall['approved_revenue'] += $r['sign'];
            } else {
                $overall['expenses'] += abs($r['sign']);
                if ($r['approval'] === 'Approved') $overall['approved_expenses'] += abs($r['sign']);
            }
        }
        $groups['overall'] = $overall;
        return $groups;
    }
}
