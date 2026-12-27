<?php
namespace App\Services;

use DomainException;
use PDO;

final class OnlineApproval
{
    /**
     * Confirm or reject an online booking group atomically. The assistant supplies
     * the office and the exact reviewed snapshot; existing approval screens use
     * the same transaction with their own route-level authorization.
     */
    public static function decide(PDO $db, int $actor, string $token, bool $approve,
        ?int $office = null, ?array $expected = null): bool
    {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT tp.*,t.office_id,t.origin trip_origin,t.destination trip_destination,
                t.travel_date,t.departure_time,b.name bus_name
                FROM trip_passengers tp JOIN trips t ON t.id=tp.trip_id LEFT JOIN buses b ON b.id=t.bus_id
                WHERE tp.group_token=? AND tp.channel='online' AND tp.payment_status='pending' FOR UPDATE");
            $stmt->execute([$token]);
            $group=$stmt->fetchAll();
            if (!$group) {
                $db->rollBack();
                return false;
            }
            if ($expected !== null) {
                $snapshot=self::snapshot($group);
                if ($snapshot!==$expected) throw new DomainException('The booking payment has changed. Review it again.');
                foreach ($group as $passenger) {
                    if ($passenger['payment_method']!=='manual' || ($office!==null && (int)$passenger['office_id']!==$office)) {
                        throw new DomainException('Payment approval is unavailable for this account.');
                    }
                }
            }
            if ($approve) {
                $db->prepare("UPDATE trip_passengers SET payment_status='paid',amount_paid=amount,approved_by=?,approved_at=NOW()
                    WHERE group_token=? AND channel='online' AND payment_status='pending'")->execute([$actor,$token]);
            } else {
                $db->prepare("UPDATE trip_passengers SET payment_status='failed'
                    WHERE group_token=? AND channel='online' AND payment_status='pending'")->execute([$token]);
            }
            $db->commit();
        } catch (\Throwable $error) {
            if ($db->inTransaction()) $db->rollBack();
            throw $error;
        }
        if ($approve) foreach ($group as $passenger) {
            if (empty($passenger['phone'])) continue;
            try {
                Sms::sendTemplate('ticket_booked',$passenger['phone'],[
                    'name'=>$passenger['passenger_name'],'seat'=>$passenger['seat_label'],
                    'origin'=>$passenger['pickup_point'] ?: $passenger['trip_origin'],
                    'destination'=>$passenger['dropoff_point'] ?: $passenger['trip_destination'],
                    'pickup'=>$passenger['pickup_point'] ?: $passenger['trip_origin'],
                    'travel_date'=>date('d M Y',strtotime($passenger['travel_date'])),
                    'departure_time'=>date('H:i',strtotime($passenger['departure_time'])),
                    'pnr'=>$passenger['pnr'],'booking_id'=>$passenger['id'],'cost'=>money($passenger['amount']),
                    'receipt'=>$passenger['receipt_number'],'bus'=>$passenger['bus_name'],
                ]);
            } catch (\Throwable $error) {
                // Approval is already committed. A gateway error cannot undo payment.
                error_log('Ambasa ticket notification failed after online approval.');
            }
        }
        return true;
    }

    public static function snapshot(array $group): array
    {
        $rows=[];
        foreach ($group as $passenger) {
            $rows[(int)$passenger['id']]=[(int)$passenger['trip_id'],(int)$passenger['office_id'],
                (int)round((float)$passenger['amount']*100),(string)$passenger['payment_method']];
        }
        ksort($rows);
        return $rows;
    }
}
