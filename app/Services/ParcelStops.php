<?php
namespace App\Services;

use DomainException;
use PDO;

final class ParcelStops
{
    public static function routes(PDO $db): array
    {
        $routes = RouteStops::activeRoutes($db);
        // Parcel prices are entered per item. A point needs no passenger fare.
        $points = $db->prepare("SELECT p.id,p.name,p.town,COALESCE(f.position,p.id*10) position_key,
                (SELECT MIN(o.id) FROM offices o WHERE o.is_major=0 AND o.name=p.name HAVING COUNT(*)=1) office_id
            FROM pickup_points p LEFT JOIN point_fares f ON f.pickup_point_id=p.id
                AND f.first_office_id=? AND f.second_office_id=?
            WHERE p.is_active=1 AND (p.route_id IS NULL OR p.route_id=?)
            ORDER BY position_key,p.id");
        foreach ($routes as &$route) {
            $from = (int)$route['office_id'];
            $to = (int)$route['arrival_office_id'];
            $points->execute([min($from,$to),max($from,$to),$route['id']]);
            $saved = $points->fetchAll();
            if ($from>$to) $saved=array_reverse($saved);

            // Preserve the route's explicit order. Insert unpriced points before
            // their next configured neighbour in the shared stop list.
            $stops = $route['stops'];
            $names = [];
            foreach ($stops as $key=>$stop) $names[mb_strtolower(trim($stop['name']))]=$key;
            $names[mb_strtolower(trim($route['origin']))]='start';
            $names[mb_strtolower(trim($route['destination']))]='end';
            $pending = $before = [];
            foreach ($saved as $point) {
                $key='point_'.$point['id'];
                $name=mb_strtolower(trim($point['name']));
                $anchor=isset($stops[$key]) ? $key : ($names[$name] ?? null);
                if ($anchor !== null) {
                    if (isset($stops[$anchor])) {
                        $before[$anchor]=$pending;
                        $pending=[];
                    }
                    continue;
                }
                $pending[$key]=['key'=>$key,'name'=>$point['name'],'office_id'=>$point['office_id']];
                $names[$name]=$key;
            }
            $list = [];
            foreach ($stops as $key=>$stop) {
                $list += $before[$key] ?? [];
                $list[$key]=$stop;
            }
            $route['stops']=$list+$pending;
        }
        return $routes;
    }

    public static function segment(array $route, string $pickup, string $dropoff): array
    {
        if ($pickup==='office_'.$route['office_id']) $pickup='direct';
        if ($dropoff==='office_'.$route['arrival_office_id']) $dropoff='direct';
        $stops=$route['stops'];
        $start=$pickup==='direct' ? ['name'=>$route['origin'],'office_id'=>$route['office_id']] : ($stops[$pickup] ?? null);
        $end=$dropoff==='direct' ? ['name'=>$route['destination'],'office_id'=>$route['arrival_office_id']] : ($stops[$dropoff] ?? null);
        if (!$start || !$end || ($pickup!=='direct' && $dropoff!=='direct' &&
            array_search($pickup,array_keys($stops),true)>=array_search($dropoff,array_keys($stops),true))) {
            throw new DomainException('Choose a pickup and a later drop-off on the selected route.');
        }
        // The endpoint desks handle points without a local office. Keep the
        // actual place names on the parcel, receipt and customer messages.
        $start['office_id'] ??= $route['office_id'];
        $end['office_id'] ??= $route['arrival_office_id'];
        return compact('start','end');
    }
}
