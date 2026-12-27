<?php
namespace App\Services;

use App\Support\BusLayout;

/**
 * The per-trip summary block shown under every passenger list: seat types,
 * fare collected by payment method, checked-in counts, and occupancy broken
 * down by each passenger's ACTUAL pickup/drop-off stop (not just the trip's
 * overall route) so a short-hop rider never gets folded into the full-route
 * destination count.
 */
final class TripSummary
{
    public static function build(array $trip, array $passengers): array
    {
        $active = array_values(array_filter($passengers, fn($p) => ($p['payment_status'] ?? '') !== 'failed'));

        $vipSeats = [];
        $layout = BusLayout::decode($trip['seat_layout'] ?? null, (int) ($trip['total_seats'] ?? 0));
        foreach ($layout['seats'] as $s) {
            if (!empty($s['vip'])) $vipSeats[(int) $s['number']] = true;
        }

        $seatTypes = [];
        $fareByMethod = [];
        $fareByChannel = [];
        $advanceCount = 0;
        $advanceAmount = 0.0;
        $advanceByMethod = [];
        $tripOffice = $trip['office_name'] ?? null;
        $totalCollected = 0.0;
        $checkedIn = 0;
        $occupancy = [];

        foreach ($active as $p) {
            $type = !empty($vipSeats[(int) $p['seat_number']]) ? 'VIP' : 'Normal';
            $seatTypes[$type]['count'] = ($seatTypes[$type]['count'] ?? 0) + 1;
            $seatTypes[$type]['amount'] = ($seatTypes[$type]['amount'] ?? 0) + (float) $p['amount_paid'];

            $method = $p['payment_method'] ?: 'pending';
            $label = $method === 'pending' ? 'Pending' : ucfirst($method);
            $fareByMethod[$label]['count'] = ($fareByMethod[$label]['count'] ?? 0) + 1;
            $fareByMethod[$label]['amount'] = ($fareByMethod[$label]['amount'] ?? 0) + (float) $p['amount_paid'];

            $channelLabel = $p['channel'] === 'office' ? ($p['pickup_point'] ?: $trip['origin']) : 'Online';
            $fareByChannel[$channelLabel]['count'] = ($fareByChannel[$channelLabel]['count'] ?? 0) + 1;
            $fareByChannel[$channelLabel]['amount'] = ($fareByChannel[$channelLabel]['amount'] ?? 0) + (float) $p['amount_paid'];

            $totalCollected += (float) $p['amount_paid'];

            // A booking sold by an office other than the trip's own counts as an
            // "advance" sale — recorded ahead of time at a different branch.
            $bookedOffice = $p['booked_by_office_name'] ?? null;
            if ($bookedOffice && $tripOffice && $bookedOffice !== $tripOffice) {
                $advanceCount++;
                $advanceAmount += (float) $p['amount_paid'];
                $advanceByMethod[$label]['count'] = ($advanceByMethod[$label]['count'] ?? 0) + 1;
                $advanceByMethod[$label]['amount'] = ($advanceByMethod[$label]['amount'] ?? 0) + (float) $p['amount_paid'];
            }
            if (!empty($p['boarded'])) {
                $checkedIn++;
            }

            $pickup = $p['pickup_point'] ?: $trip['origin'];
            $dropoff = $p['dropoff_point'] ?: $trip['destination'];
            $key = $pickup . '|' . $dropoff;
            $occupancy[$key]['pickup'] = $pickup;
            $occupancy[$key]['dropoff'] = $dropoff;
            $occupancy[$key]['count'] = ($occupancy[$key]['count'] ?? 0) + 1;
        }

        $total = count($active);
        foreach ($occupancy as &$o) {
            $o['percentage'] = $total ? round($o['count'] / $total * 100, 1) : 0.0;
        }
        unset($o);
        usort($occupancy, fn($a, $b) => $b['count'] <=> $a['count']);

        return [
            'seatTypes' => $seatTypes,
            'fareByMethod' => $fareByMethod,
            'fareByChannel' => $fareByChannel,
            'totalCollected' => $totalCollected,
            'advanceBookings' => $advanceCount,
            'advanceAmount' => $advanceAmount,
            'advanceByMethod' => $advanceByMethod,
            'totalBooked' => $total,
            'checkedIn' => $checkedIn,
            'notCheckedIn' => $total - $checkedIn,
            'occupancy' => array_values($occupancy),
        ];
    }

    /**
     * Same per-destination split as build()'s occupancy block, but for any
     * report that spans many trips/dates at once (a sales/revenue report)
     * rather than one single trip — grouped by each booking's actual
     * pickup/drop-off, with how much was actually collected per group.
     *
     * @param array $rows trip_passengers rows (joined with trips for
     *     origin/destination fallback), already filtered to the report's
     *     date range and non-failed bookings.
     */
    public static function destinationBreakdown(array $rows): array
    {
        $groups = [];
        $byMethod = [];
        $totalCollected = 0.0;
        foreach ($rows as $r) {
            $pickup = $r['pickup_point'] ?: ($r['origin'] ?? '');
            $dropoff = $r['dropoff_point'] ?: ($r['destination'] ?? '');
            $key = $pickup . '|' . $dropoff;
            $groups[$key]['pickup'] = $pickup;
            $groups[$key]['dropoff'] = $dropoff;
            $groups[$key]['count'] = ($groups[$key]['count'] ?? 0) + 1;
            $paid = (float) ($r['amount_paid'] ?? 0);
            $groups[$key]['collected'] = ($groups[$key]['collected'] ?? 0) + $paid;

            $method = $r['payment_method'] ?? 'pending';
            $label = $method === 'pending' || !$method ? 'Pending' : ucfirst($method);
            $byMethod[$label]['count'] = ($byMethod[$label]['count'] ?? 0) + 1;
            $byMethod[$label]['amount'] = ($byMethod[$label]['amount'] ?? 0) + $paid;

            $totalCollected += $paid;
        }

        $total = count($rows);
        foreach ($groups as &$g) {
            $g['percentage'] = $total ? round($g['count'] / $total * 100, 1) : 0.0;
        }
        unset($g);
        usort($groups, fn($a, $b) => $b['count'] <=> $a['count']);

        return [
            'groups' => array_values($groups),
            'byMethod' => $byMethod,
            'totalCollected' => $totalCollected,
        ];
    }
}
