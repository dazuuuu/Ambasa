<?php

namespace App\Services;

use PDO;

final class SeatTransfer
{
    public static function allowed(array $session, array $trip, array $passenger): bool
    {
        $role = $session['admin_account_type'] ?? '';
        return !empty($session['admin_id']) && $trip['status'] === 'scheduled'
            && $passenger['payment_status'] === 'paid' && !$passenger['boarded']
            && (in_array($role, ['admin', 'superadmin'], true)
                || ($role === 'frontdesk' && $passenger['channel'] === 'office'
                    && (int) $passenger['created_by'] === (int) $session['admin_id']));
    }

    public static function transfer(PDO $pdo, array $session, int $id, string $previous, string $name, string $phone): int
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT p.*, t.office_id, t.status FROM trip_passengers p
                JOIN trips t ON t.id=p.trip_id WHERE p.id=? FOR UPDATE');
            $stmt->execute([$id]);
            $p = $stmt->fetch();
            if (!$p || !self::allowed($session, $p, $p) || $p['passenger_name'] !== $previous) {
                throw new \DomainException('Seat unavailable for transfer. Refresh the travel list.');
            }
            if (!$name || mb_strlen($name) > 150 || strcasecmp($name, $previous) === 0
                || !preg_match('/^\+?[0-9]{7,15}$/D', $phone)) {
                throw new \DomainException('Enter a different passenger name and a valid phone number.');
            }
            $duplicate = $pdo->prepare("SELECT id FROM trip_passengers WHERE trip_id=? AND id!=?
                AND payment_status!='failed' AND (passenger_name=? OR phone=?)");
            $duplicate->execute([$p['trip_id'], $id, $name, $phone]);
            if ($duplicate->fetchColumn()) {
                throw new \DomainException('A passenger with this name or phone already has a seat on this trip.');
            }

            $pdo->prepare('INSERT INTO seat_transfers
                (passenger_id, receipt_number, previous_name, new_name, transferred_by) VALUES (?,?,?,?,?)')
                ->execute([$id, $p['receipt_number'], $previous, $name, $session['admin_id']]);
            $pdo->prepare('UPDATE trip_passengers SET passenger_name=?, phone=?, id_number=NULL, gender=NULL WHERE id=?')
                ->execute([$name, $phone, $id]);
            $pdo->commit();
            return (int) $p['trip_id'];
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}
