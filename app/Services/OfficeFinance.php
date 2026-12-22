<?php
namespace App\Services;

use DomainException;
use PDO;

final class OfficeFinance
{
    private const EMPTY = [
        'bookings'=>0, 'parcels'=>0, 'online'=>0, 'extras'=>0, 'gross'=>0,
        'approved'=>0, 'pending'=>0, 'rejected'=>0, 'net'=>0, 'handover'=>0,
        'mpesa_paybill'=>0, 'mpesa_agent'=>0,
    ];

    public static function report(PDO $db, int $actor, string $from, string $to, int $selected): array
    {
        $scope = ExpenseLedger::reviewerScope($db,$actor);
        if (!ExpenseLedger::validDay($from) || !ExpenseLedger::validDay($to) || $from>$to) {
            throw new DomainException('Choose a valid date range ending today or earlier.');
        }
        $office = $scope ?: $selected;
        $list = $db->prepare("SELECT id, name, main_location FROM offices WHERE ?=0 OR id=?
            ORDER BY main_location, name, id");
        $list->execute([$scope,$scope]);
        $choices = array_column($list->fetchAll(),null,'id');
        if ($office && !isset($choices[$office])) throw new DomainException('Office unavailable.');
        $branches = [];
        foreach ($choices as $id=>$branch) {
            if (!$office || $id===$office) $branches[$id] = $branch + ['totals'=>self::EMPTY,'days'=>[]];
        }

        // Use the selling office, even when the passenger travels in the reverse direction.
        // Keep the original parcel receipt in gross. Its refund is recorded as an expense.
        $tickets = RecordCleanup::TICKETS;
        $sql = "SELECT COALESCE(u.office_id,entries.fallback_office) branch, day_key, kind, ROUND(SUM(value_kes)*100) cents
            FROM (
                SELECT IF(p.channel='online',NULL,p.created_by) seller, t.office_id fallback_office,
                    DATE(p.created_at) day_key, IF(p.channel='online','online','bookings') kind, p.amount_paid value_kes
                FROM $tickets p JOIN trips t ON t.id=p.trip_id
                WHERE p.created_at>=? AND p.created_at<? AND p.payment_status!='failed' AND p.amount_paid>0
                UNION ALL
                SELECT p.recorded_by,p.origin_office_id,DATE(p.created_at),'parcels',p.amount_paid
                FROM parcels p
                WHERE p.created_at>=? AND p.created_at<? AND p.payment_status!='failed' AND p.amount_paid>0
                UNION ALL
                SELECT s.seller_id,NULL,DATE(s.created_at),'extras',s.amount
                FROM extra_sales s
                WHERE s.created_at>=? AND s.created_at<?
                UNION ALL
                SELECT NULL,office_id,expense_date,approval_status,amount FROM expenses
                WHERE expense_date>=? AND expense_date<?
                UNION ALL
                SELECT NULL,office_id,sale_date,'handover',COALESCE(net_collected,grand_total)
                FROM frontdesk_sales_confirmations WHERE sale_date>=? AND sale_date<? AND status='collected'
                UNION ALL
                SELECT IF(p.channel='online',NULL,p.created_by), t.office_id, DATE(p.created_at),
                    CONCAT('mpesa_',p.mpesa_mode), p.amount_paid
                FROM $tickets p JOIN trips t ON t.id=p.trip_id
                WHERE p.created_at>=? AND p.created_at<? AND p.payment_status!='failed' AND p.amount_paid>0 AND p.mpesa_mode IS NOT NULL
                UNION ALL
                SELECT p.recorded_by, p.origin_office_id, DATE(p.created_at), CONCAT('mpesa_',p.mpesa_mode), p.amount_paid
                FROM parcels p
                WHERE p.created_at>=? AND p.created_at<? AND p.payment_status!='failed' AND p.amount_paid>0 AND p.mpesa_mode IS NOT NULL
            ) entries LEFT JOIN admin_users u ON u.id=entries.seller
            WHERE ?=0 OR COALESCE(u.office_id,entries.fallback_office)=?
            GROUP BY branch,day_key,kind ORDER BY day_key DESC";
        $range = [$from,(new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d')];
        $query = $db->prepare($sql);
        $query->execute([...$range,...$range,...$range,...$range,...$range,...$range,...$range,$office,$office]);
        $online = ['id'=>null,'main_location'=>'Online','name'=>'Website','totals'=>self::EMPTY,'days'=>[]];
        foreach ($query as $row) {
            // Split only after the office access filter has been applied.
            if ($row['kind'] === 'online') {
                $online['days'][$row['day_key']] ??= self::EMPTY;
                $online['days'][$row['day_key']]['online'] += (int)$row['cents'];
                continue;
            }
            $id = (int)$row['branch'];
            if (!isset($branches[$id])) {
                if ($office) continue;
                $id = 0;
                $branches[0] ??= ['id'=>0,'main_location'=>'General','name'=>'No assigned office','totals'=>self::EMPTY,'days'=>[]];
            }
            $day = $row['day_key'];
            $branches[$id]['days'][$day] ??= self::EMPTY;
            $branches[$id]['days'][$day][$row['kind']] += (int)$row['cents'];
        }
        if (!$office || $online['days']) $branches['online'] = $online;
        $totals = self::EMPTY;
        foreach ($branches as &$branch) {
            foreach ($branch['days'] as &$day) {
                $day['gross'] = $day['bookings']+$day['parcels']+$day['online']+$day['extras'];
                $day['net'] = $day['gross']-$day['approved'];
                foreach ($day as $key=>$amount) {
                    $branch['totals'][$key] += $amount;
                    $totals[$key] += $amount;
                }
            }
            unset($day);
        }
        unset($branch);
        return compact('branches','totals','choices','office','scope','from','to');
    }
}
