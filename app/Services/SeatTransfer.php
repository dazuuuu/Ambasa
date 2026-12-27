<?php

namespace App\Services;

use PDO;

final class SeatTransfer
{
    public static function allowed(array $session, array $trip, array $passenger): bool
    {
        $role = $session['admin_account_type'] ?? '';
        return !empty($session['admin_id']) && $trip['status'] === 'scheduled'
            && $passenger['payment_status'] === 'paid'
            && (in_array($role, ['admin', 'superadmin'], true)
                || ($role === 'frontdesk' && $passenger['channel'] === 'office'
                    && (int) $passenger['created_by'] === (int) $session['admin_id']));
    }

    public static function transfer(PDO $pdo, array $session, int $id, string $previous, int $newSeat, ?int $expectedSeat = null, ?int $expectedOffice = null): int
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT p.*, t.office_id, t.status, t.bus_id FROM trip_passengers p
                JOIN trips t ON t.id=p.trip_id WHERE p.id=? FOR UPDATE');
            $stmt->execute([$id]);
            $p = $stmt->fetch();
            if (!$p || !self::allowed($session, $p, $p) || $p['passenger_name'] !== $previous
                || ($expectedSeat !== null && (int)$p['seat_number'] !== $expectedSeat)
                || ($expectedOffice !== null && (int)$p['office_id'] !== $expectedOffice)) {
                throw new \DomainException('Seat unavailable for transfer. Refresh the travel list.');
            }
            if (!\App\Services\TripSeats::available($pdo, (int) $p['trip_id'], [$newSeat])) {
                throw new \DomainException('That seat is not available.');
            }

            $bus = $pdo->prepare('SELECT seat_layout, COALESCE(total_seats,49) AS total_seats FROM buses WHERE id=?');
            $bus->execute([$p['bus_id']]);
            $busRow = $bus->fetch();
            $layout = \App\Support\BusLayout::decode($busRow['seat_layout'] ?? null, (int) $busRow['total_seats']);
            $newLabel = \App\Support\BusLayout::labels($layout)[$newSeat] ?? (string) $newSeat;

            $pdo->prepare('INSERT INTO seat_transfers
                (passenger_id, receipt_number, previous_name, new_name, transferred_by, from_trip_id, to_trip_id) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id, $p['receipt_number'], $p['seat_label'] ?: $p['seat_number'], $newLabel, $session['admin_id'], $p['trip_id'], $p['trip_id']]);
            $pdo->prepare('UPDATE trip_passengers SET seat_number=?, seat_label=? WHERE id=?')
                ->execute([$newSeat, $newLabel, $id]);
            $pdo->commit();
            return (int) $p['trip_id'];
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }

    // Moves a passenger onto a different trip entirely (a different date,
    // time or route) — not just a different seat on the same bus.
    public static function transferToTrip(PDO $pdo, array $session, int $id, int $toTripId, int $newSeat): array
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT p.*, t.office_id, t.status, t.bus_id FROM trip_passengers p
                JOIN trips t ON t.id=p.trip_id WHERE p.id=? FOR UPDATE');
            $stmt->execute([$id]);
            $p = $stmt->fetch();
            if (!$p || !self::allowed($session, $p, $p)) {
                throw new \DomainException('This booking can no longer be switched. Refresh and try again.');
            }

            $toTrip = $pdo->prepare("SELECT * FROM trips WHERE id = ? AND status = 'scheduled' FOR UPDATE");
            $toTrip->execute([$toTripId]);
            $toTripRow = $toTrip->fetch();
            if (!$toTripRow) {
                throw new \DomainException('That trip is not available for booking.');
            }
            if (!\App\Services\TripSeats::available($pdo, $toTripId, [$newSeat])) {
                throw new \DomainException('That seat is not available on the chosen trip.');
            }

            $bus = $pdo->prepare('SELECT seat_layout, COALESCE(total_seats,49) AS total_seats FROM buses WHERE id=?');
            $bus->execute([$toTripRow['bus_id']]);
            $busRow = $bus->fetch();
            $layout = \App\Support\BusLayout::decode($busRow['seat_layout'] ?? null, (int) $busRow['total_seats']);
            $newLabel = \App\Support\BusLayout::labels($layout)[$newSeat] ?? (string) $newSeat;

            $pdo->prepare('INSERT INTO seat_transfers
                (passenger_id, receipt_number, previous_name, new_name, transferred_by, from_trip_id, to_trip_id) VALUES (?,?,?,?,?,?,?)')
                ->execute([$id, $p['receipt_number'], $p['seat_label'] ?: $p['seat_number'], $newLabel, $session['admin_id'], $p['trip_id'], $toTripId]);
            // Moving to a different trip entirely means a different physical
            // boarding event — reset boarded so the passenger shows up to be
            // checked onto the new bus, instead of still reading as boarded
            // on a trip they were never physically on.
            $pdo->prepare('UPDATE trip_passengers SET trip_id=?, seat_number=?, seat_label=?, boarded=0 WHERE id=?')
                ->execute([$toTripId, $newSeat, $newLabel, $id]);
            $pdo->commit();
            return ['from_trip_id' => (int) $p['trip_id'], 'to_trip_id' => $toTripId, 'passenger_name' => $p['passenger_name']];
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }
}
