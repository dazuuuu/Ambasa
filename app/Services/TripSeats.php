<?php
namespace App\Services;

use App\Support\BusLayout;
use PDO;

final class TripSeats
{
    public static function canLock(): bool
    {
        return in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'manager', 'admin', 'superadmin'], true);
    }

    public static function version(array $trip): string
    {
        return hash('sha256', serialize([$trip['bus_id'], $trip['locked_seats'], $trip['locked_seats_groups'] ?? $trip['locked_seats_comment']]));
    }

    // Both booking channels and lock edits take the trip row first, then
    // check current availability before writing in the same transaction.
    public static function available(PDO $db, int $id, array $seats, ?string $lockVersion = null): bool
    {
        if (!$db->inTransaction()) throw new \LogicException('Seat checks require a transaction.');
        $stmt = $db->prepare('SELECT t.bus_id, t.status, t.locked_seats, t.locked_seats_comment, t.locked_seats_groups,
            COALESCE(b.total_seats,49) AS total_seats, b.seat_layout FROM trips t LEFT JOIN buses b ON b.id=t.bus_id WHERE t.id=? FOR UPDATE');
        $stmt->execute([$id]);
        $trip = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$trip || count($seats) !== count(array_unique($seats))) return false;
        if ($lockVersion !== null) {
            if ($trip['status'] !== 'scheduled' || $lockVersion !== self::version($trip)) return false;
        } elseif (!$seats || array_intersect($seats, explode(',', (string)$trip['locked_seats']))) {
            return false;
        }
        $layout = BusLayout::decode($trip['seat_layout'], (int)$trip['total_seats']);
        $valid = array_column(array_filter($layout['seats'], fn($seat) => empty($seat['staff'])), 'number');
        if (array_diff($seats, $valid)) return false;
        $taken = $db->prepare("SELECT seat_number FROM trip_passengers WHERE trip_id=? AND payment_status!='failed' FOR UPDATE");
        $taken->execute([$id]);
        return !array_intersect($seats, $taken->fetchAll(PDO::FETCH_COLUMN));
    }
}
