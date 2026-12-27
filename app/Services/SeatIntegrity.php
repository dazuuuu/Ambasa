<?php
namespace App\Services;

use App\Support\BusLayout;
use PDO;

// Finds active (non-failed) passengers who, for whatever reason, no longer
// sit on a real passenger seat on their trip's current bus — either because
// their seat_number maps to a staff-only seat (e.g. a bus got swapped under
// them) or because two passengers ended up sharing the same seat_number.
// Nothing here ever deletes a row; passengers are only ever reassigned a
// real seat or soft-removed (payment_status='failed' + a removed_* stamp),
// so every booking's full history stays on file permanently.
final class SeatIntegrity
{
    public static function findProblems(PDO $pdo): array
    {
        $trips = $pdo->query(
            "SELECT trips.id, trips.travel_date, trips.departure_time, trips.origin, trips.destination,
                    buses.id AS bus_id, buses.name AS bus_name, buses.seat_layout, COALESCE(buses.total_seats,49) AS total_seats
             FROM trips LEFT JOIN buses ON buses.id = trips.bus_id
             WHERE trips.status = 'scheduled' AND trips.travel_date >= CURDATE()"
        )->fetchAll();

        $problems = [];
        foreach ($trips as $trip) {
            $layout = BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']);
            $validSeats = [];
            foreach ($layout['seats'] ?? [] as $s) {
                if (empty($s['staff'])) $validSeats[(int) $s['number']] = true;
            }
            $currentLabels = BusLayout::labels($layout);

            $stmt = $pdo->prepare(
                "SELECT id, seat_number, seat_label, passenger_name, phone, receipt_number
                 FROM trip_passengers WHERE trip_id = :trip AND payment_status != 'failed'
                 ORDER BY seat_number ASC"
            );
            $stmt->execute(['trip' => $trip['id']]);
            $passengers = $stmt->fetchAll();

            $bySeat = [];
            foreach ($passengers as $p) $bySeat[(int) $p['seat_number']][] = $p;

            foreach ($bySeat as $seatNum => $group) {
                if (!isset($validSeats[$seatNum])) {
                    foreach ($group as $p) {
                        $problems[] = self::row($p, $trip, 'invalid', "Seat {$p['seat_label']} is not a real passenger seat on this trip's bus ({$trip['bus_name']}).");
                    }
                } elseif (count($group) > 1) {
                    foreach ($group as $p) {
                        $problems[] = self::row($p, $trip, 'conflict', "More than one passenger is booked onto seat {$p['seat_label']} on this trip.");
                    }
                } else {
                    // The seat position itself is real and theirs alone, but
                    // its printed letter has drifted from what this bus's own
                    // layout actually says now — e.g. the trip went without a
                    // bus for a while and got a different one assigned later.
                    // Nobody needs to move seats here, the label text just
                    // needs to catch up to reality.
                    $realLabel = $currentLabels[$seatNum] ?? null;
                    $p = $group[0];
                    if ($realLabel !== null && $realLabel !== $p['seat_label']) {
                        $problems[] = self::row($p, $trip, 'relabeled',
                            "This seat prints as \"{$p['seat_label']}\" on the ticket, but this bus's current layout calls it \"{$realLabel}\".");
                    }
                }
            }
        }

        return $problems;
    }

    public static function countProblems(PDO $pdo): int
    {
        return count(self::findProblems($pdo));
    }

    private static function row(array $p, array $trip, string $reason, string $explanation): array
    {
        return [
            'id' => (int) $p['id'],
            'passenger_name' => $p['passenger_name'],
            'phone' => $p['phone'],
            'receipt_number' => $p['receipt_number'],
            'seat_number' => (int) $p['seat_number'],
            'seat_label' => $p['seat_label'],
            'trip_id' => (int) $trip['id'],
            'trip_label' => date('d M Y', strtotime($trip['travel_date'])) . ' ' . date('H:i', strtotime($trip['departure_time']))
                . ' · ' . $trip['origin'] . ' → ' . $trip['destination'] . ' (' . $trip['bus_name'] . ')',
            'reason' => $reason,
            'explanation' => $explanation,
        ];
    }
}
