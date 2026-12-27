<?php
namespace App\Services;

use App\Support\BusLayout;
use PDO;

final class FrontdeskBooking
{
    // $channel: 'office' (frontdesk/admin, excludes online-only trips) or
    // 'online' (public site, excludes office-only trips) — the same bus can
    // be restricted to either audience from the admin Manifest page.
    public static function schedule(PDO $db, string $date, int $office, array $query, ?array $selected = null, string $channel = 'office'): array
    {
        $excluded = $channel === 'online' ? 'office' : 'online';
        // A route can have several scheduled buses. Keep each trip ID and seat inventory.
        $stmt = $db->prepare("SELECT t.*, b.name bus_name, b.plate_number, COALESCE(b.total_seats,49) AS total_seats, b.seat_layout,
                (SELECT GROUP_CONCAT(DISTINCT p.seat_number) FROM trip_passengers p
                 WHERE p.trip_id=t.id AND p.payment_status!='failed'
                 AND NOT (p.payment_status='pending' AND (
                   (p.channel='online' AND p.payment_method!='manual' AND p.created_at < NOW() - INTERVAL 15 MINUTE) OR
                   (p.channel='online' AND p.payment_method='manual' AND p.created_at < NOW() - INTERVAL 6 HOUR) OR
                   (p.channel='office' AND CONCAT(t.travel_date,' 15:00:00')<=NOW())
                 ))) occupied
            FROM trips t LEFT JOIN buses b ON b.id=t.bus_id
            JOIN routes r ON r.id=t.route_id AND r.is_active=1 AND r.price>0
            WHERE t.travel_date=? AND (t.status='scheduled' OR t.travel_date < CURDATE()) AND t.price>0
              AND t.office_id=r.office_id AND t.arrival_office_id=r.arrival_office_id
              AND t.visibility != '{$excluded}'
            ORDER BY t.departure_time,t.id");
        $stmt->execute([$date]);
        $trips = $stmt->fetchAll();
        $stops = [];
        foreach ($trips as $run) {
            $id = (int)$run['route_id'];
            $stops[$id] ??= RouteStops::list($db,$id);
        }
        return self::choices($trips,$stops,$office,$query,$selected);
    }

    public static function choices(array $trips, array $stops, int $office, array $query, ?array $selected): array
    {
        $pickups = $destinations = $runs = [];
        $preferred = null;
        $normalize = static fn(string $name) => mb_strtolower(trim($name));
        foreach ($trips as $run) {
            $key = $normalize($run['origin']);
            $pickups[$key] = $run['origin'];
            if ($office && $office === (int)$run['office_id']) $preferred ??= $key;
        }
        foreach ($stops as $points) {
            foreach ($points as $stop) {
                $key = $normalize($stop['name']);
                $pickups[$key] = $stop['name'];
                if ($office && $office === $stop['office_id']) $preferred ??= $key;
            }
        }
        $pickup = is_string($query['pickup'] ?? null) ? $normalize($query['pickup']) : '';
        $dropoff = is_string($query['dropoff'] ?? null) ? $normalize($query['dropoff']) : '';
        if (!isset($pickups[$pickup])) $pickup = $preferred ?? array_key_first($pickups) ?? '';
        if ($selected && (!isset($query['pickup']) || !isset($query['dropoff']))) {
            $pickup = $normalize($selected['origin']);
            $dropoff = $normalize($selected['destination']);
        }
        foreach ($trips as $run) {
            $points = $stops[$run['route_id']];
            $originKey = $normalize($run['origin']);
            $destKey = $normalize($run['destination']);
            // The exact reverse of the chosen pair — e.g. pickup=Nairobi,
            // dropoff=Moyale also matches a Moyale->Nairobi run — shown as
            // its own schedule row alongside the forward direction's.
            if ($pickup !== '' && $dropoff !== '' && $originKey === $dropoff && $destKey === $pickup) {
                $layout = BusLayout::decode($run['seat_layout'], (int)$run['total_seats']);
                $open = array_diff(array_keys(BusLayout::labels($layout)),
                    explode(',',(string)$run['occupied']), explode(',',(string)$run['locked_seats']));
                $runs[$run['id']] = [
                    'id'=>$run['id'], 'route'=>$run['origin'].'–'.$run['destination'],
                    'bus'=>$run['bus_name'].' · '.$run['plate_number'], 'time'=>$run['departure_time'],
                    'available'=>count($open), 'start'=>'direct','end'=>'direct',
                    'fare'=>RouteStops::segment($run,$points,'direct','direct')['price'],
                ];
                continue;
            }
            $start = $originKey === $pickup ? 'direct' : null;
            $end = null;
            foreach ($points as $point) {
                $key = $normalize($point['name']);
                if ($start === null) {
                    if ($key === $pickup) $start = $point['key'];
                    continue;
                }
                if ($key === $pickup) continue;
                $destinations[$key] ??= ['name'=>$point['name'],'trip'=>$run['id']];
                if ($key === $dropoff) $end = $point['key'];
            }
            if ($start === null) continue;
            $key = $normalize($run['destination']);
            if ($key !== $pickup) {
                $destinations[$key] ??= ['name'=>$run['destination'],'trip'=>$run['id']];
                if ($key === $dropoff) $end = 'direct';
            }
            if ($end === null) continue;
            $layout = BusLayout::decode($run['seat_layout'], (int)$run['total_seats']);
            $open = array_diff(array_keys(BusLayout::labels($layout)),
                explode(',',(string)$run['occupied']), explode(',',(string)$run['locked_seats']));
            $runs[$run['id']] = [
                'id'=>$run['id'], 'route'=>$run['origin'].'–'.$run['destination'],
                'bus'=>$run['bus_name'].' · '.$run['plate_number'], 'time'=>$run['departure_time'],
                'available'=>count($open), 'start'=>$start,'end'=>$end,
                'fare'=>RouteStops::segment($run,$points,$start,$end)['price'],
            ];
        }
        return compact('pickups','pickup','destinations','dropoff','runs');
    }
}
