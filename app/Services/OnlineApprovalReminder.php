<?php

namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * A manual-Paybill online booking sits pending until staff approve it. If
 * nobody has approved/rejected it within 10 minutes, the customer gets one
 * reminder SMS with the payment details and an office number to call —
 * separate from the ticket SMS sent once it's actually approved. There's no
 * real cron here (see the 15-min/6-hour cleanups elsewhere in the booking
 * flow), so this runs lazily wherever a customer or staff member is likely
 * to be looking at the booking: the payment page and the approvals list.
 */
final class OnlineApprovalReminder
{
    public static function sweep(PDO $pdo): void
    {
        $stmt = $pdo->prepare(
            "SELECT group_token FROM trip_passengers
             WHERE channel = 'online' AND payment_method = 'manual' AND payment_status = 'pending'
               AND reminder_sent_at IS NULL AND created_at <= NOW() - INTERVAL 10 MINUTE
             GROUP BY group_token"
        );
        $stmt->execute();
        $tokens = $stmt->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tokens as $token) {
            self::remindGroup($pdo, $token);
        }
    }

    private static function remindGroup(PDO $pdo, string $token): void
    {
        // Claim this group first so two concurrent sweeps can't both send it.
        $claimed = $pdo->prepare(
            "UPDATE trip_passengers SET reminder_sent_at = NOW()
             WHERE group_token = :token AND payment_status = 'pending' AND reminder_sent_at IS NULL"
        );
        $claimed->execute(['token' => $token]);
        if ($claimed->rowCount() === 0) return;

        $stmt = $pdo->prepare(
            "SELECT tp.*, t.route_id FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.group_token = :token"
        );
        $stmt->execute(['token' => $token]);
        $passengers = $stmt->fetchAll();
        if (!$passengers) return;

        $amount = array_sum(array_column($passengers, 'amount'));
        $paybill = setting('online_paybill', '');

        $routePhones = [];
        if (!empty($passengers[0]['route_id'])) {
            $phoneStmt = $pdo->prepare('SELECT phone FROM route_phones WHERE route_id = :id ORDER BY id ASC LIMIT 1');
            $phoneStmt->execute(['id' => $passengers[0]['route_id']]);
            $routePhones = $phoneStmt->fetchAll(PDO::FETCH_COLUMN);
        }
        $officePhone = $routePhones[0] ?? '';

        $seen = [];
        foreach ($passengers as $p) {
            if (!$p['phone'] || isset($seen[$p['phone']])) continue;
            $seen[$p['phone']] = true;
            Sms::sendTemplate('booking_payment_reminder', $p['phone'], [
                'receipt' => $p['receipt_number'],
                'paybill' => $paybill,
                'account' => mb_strtoupper(trim($p['passenger_name'])),
                'amount' => money($amount),
                'phone' => $officePhone,
            ]);
        }
    }
}
