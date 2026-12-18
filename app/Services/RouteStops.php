<?php
namespace App\Services;

use PDO;
use DomainException;

final class RouteStops
{
    public static function formatFare(float $price): string
    {
        return number_format($price, $price === floor($price) ? 0 : 2);
    }

    public static function endpoints(PDO $db, int $from, int $to): array
    {
        $stmt = $db->prepare('SELECT * FROM offices WHERE is_major=1 AND id IN (?,?)');
        $stmt->execute([$from,$to]);
        $names = [];
        foreach ($stmt as $office) $names[$office['id']] = ($office['main_location'] ?? '') ?: $office['name'];
        if ($from === $to || !isset($names[$from],$names[$to])) {
            throw new DomainException('Select two different major offices.');
        }
        return [$names[$from],$names[$to]];
    }

    public static function replace(PDO $db, int $route, array $choices, array $prices, array $onward = []): void
    {
        $db->prepare('DELETE FROM route_stops WHERE route_id=?')->execute([$route]);
        $insert = $db->prepare('INSERT INTO route_stops
            (route_id,office_id,pickup_point_id,stop_name,stop_order,price,pickup_price) VALUES (?,?,?,?,?,?,?)');
        $seen = [];
        foreach ($choices as $index=>$choice) {
            if ($choice === '') continue;
            if (!preg_match('/^(office|point):(\d+)$/D', $choice, $match)) {
                throw new DomainException('Invalid stop selection.');
            }
            $id = (int)$match[2];
            $point = $match[1] === 'point';
            $stmt = $db->prepare($point
                ? 'SELECT name,price FROM pickup_points WHERE id=? AND is_active=1 AND (route_id IS NULL OR route_id=?)'
                : 'SELECT name,0 AS price FROM offices WHERE id=? AND is_major=0');
            $stmt->execute($point ? [$id,$route] : [$id]);
            $row = $stmt->fetch();
            if (!$row || mb_strlen($row['name']) > 100) throw new DomainException('Choose an active pickup point or a non-major office on this route.');
            $price = trim((string)($prices[$index] ?? ''));
            if ($price === '') $price = (string)$row['price'];
            $name = trim($row['name']);
            if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/D',$price) || $price <= 0) {
                throw new DomainException("Enter a positive fare for $name.");
            }
            $next = trim((string)($onward[$index] ?? ''));
            if ($next !== '' && (!preg_match('/^\d{1,6}(\.\d{1,2})?$/D',$next) || $next <= 0)) {
                throw new DomainException("Enter a positive onward fare from $name.");
            }
            $key = mb_strtolower($name);
            if (isset($seen[$key])) throw new DomainException("Choose $name only once.");
            $seen[$key] = true;
            $insert->execute([$route,$point ? null : $id,$point ? $id : null,$name,count($seen),$price,$next === '' ? null : $next]);
        }
    }

    // A named point uses the matching stop office for parcel collection and arrival alerts.
    public static function list(PDO $db, int $route): array
    {
        $stmt = $db->prepare("SELECT s.office_id,s.pickup_point_id,s.price,s.pickup_price,
                COALESCE(o.name,p.name) AS name,
                COALESCE(o.id,(SELECT MIN(m.id) FROM offices m WHERE m.is_major=0
                    AND m.name=p.name HAVING COUNT(*)=1)) AS collection_id
            FROM route_stops s LEFT JOIN offices o ON o.id=s.office_id
            LEFT JOIN pickup_points p ON p.id=s.pickup_point_id
            WHERE s.route_id=? AND s.price>0 AND (o.is_major=0 OR
              (p.is_active=1 AND (p.route_id IS NULL OR p.route_id=s.route_id)))
            ORDER BY s.stop_order");
        $stmt->execute([$route]);
        $stops = [];
        foreach ($stmt as $row) {
            $key = $row['office_id'] ? 'office_'.$row['office_id'] : 'point_'.$row['pickup_point_id'];
            $stops[$key] = ['key'=>$key,'name'=>$row['name'],'price'=>(float)$row['price'],
                'pickup_price'=>(float)($row['pickup_price'] ?? $row['price']),
                'office_id'=>$row['collection_id'] ? (int)$row['collection_id'] : null];
        }
        return $stops;
    }

    public static function segment(array $route, array $stops, string $pickup, string $dropoff): array
    {
        $start = ['name'=>$route['origin'],'office_id'=>$route['office_id']];
        $end = ['name'=>$route['destination'],'office_id'=>$route['arrival_office_id']];
        $price = (float)$route['price'];
        if ($pickup !== 'direct') {
            $start = $stops[$pickup] ?? throw new DomainException('Choose a pickup on this route.');
            $price = $start['pickup_price'] ?? $start['price'];
        }
        if ($dropoff !== 'direct') {
            $end = $stops[$dropoff] ?? throw new DomainException('Choose a drop-off on this route.');
            if ($pickup !== 'direct' && array_search($pickup,array_keys($stops),true) >= array_search($dropoff,array_keys($stops),true)) {
                throw new DomainException('Drop-off must be after pickup on this route.');
            }
            $price = $end['price'];
        }
        return ['start'=>$start,'end'=>$end,'price'=>$price];
    }

    public static function activeRoutes(PDO $db): array
    {
        $routes = $db->query('SELECT r.* FROM routes r
            JOIN offices o ON o.id=r.office_id AND o.is_major=1
            JOIN offices d ON d.id=r.arrival_office_id AND d.is_major=1
            JOIN buses b ON b.id=r.bus_id WHERE r.is_active=1 AND r.price>0 AND o.id<>d.id ORDER BY r.origin,r.destination,r.departure_time')->fetchAll();
        foreach ($routes as &$route) {
            $route['stops'] = self::list($db,(int)$route['id']);
        }
        return array_column($routes,null,'id');
    }
}
