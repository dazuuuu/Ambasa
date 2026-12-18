<?php
namespace App\Services;

use DomainException;
use PDO;

final class PointFares
{
    public static function schedules(PDO $db): array
    {
        $schedules = [];
        foreach ($db->query('SELECT f.*,p.name,p.is_active FROM point_fares f
            JOIN pickup_points p ON p.id=f.pickup_point_id WHERE p.route_id IS NULL
            ORDER BY f.position,p.id') as $row) {
            $schedules[$row['first_office_id'].'-'.$row['second_office_id']][$row['pickup_point_id']] = $row;
        }
        return $schedules;
    }

    private static function price(string $value): ?string
    {
        if ($value === '') return null;
        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/D',$value) || $value <= 0) {
            throw new DomainException('Enter a positive fare up to KES 999,999.99 or leave it blank.');
        }
        return $value;
    }

    // Called within the same transaction as the schedule or route edit.
    public static function sync(PDO $db, int $route, int $from, int $to): void
    {
        $reverse = $from > $to;
        $query = $db->prepare('SELECT f.*,p.name FROM point_fares f JOIN pickup_points p
            ON p.id=f.pickup_point_id WHERE first_office_id=? AND second_office_id=?
            AND p.route_id IS NULL ORDER BY f.position,p.id FOR UPDATE');
        $query->execute([min($from,$to),max($from,$to)]);
        $rows = $query->fetchAll();
        $db->prepare('DELETE FROM route_stops WHERE route_id=? AND automatic=1')->execute([$route]);
        $manual = $db->prepare('SELECT id,stop_order,stop_name FROM route_stops WHERE route_id=? ORDER BY stop_order FOR UPDATE');
        $manual->execute([$route]);
        $names = [];
        $order = 0;
        foreach ($manual as $stop) {
            $names[mb_strtolower(trim($stop['stop_name']))] = $stop['id'];
            $order = (int)$stop['stop_order'];
        }
        $insert = $db->prepare('INSERT INTO route_stops
            (route_id,pickup_point_id,stop_name,stop_order,price,pickup_price,automatic) VALUES (?,?,?,?,?,?,1)');
        $remove = $db->prepare('DELETE FROM route_stops WHERE id=?');
        foreach ($reverse ? array_reverse($rows) : $rows as $row) {
            $fare = $row[$reverse ? 'from_second' : 'from_first'];
            if ($fare === null) continue;
            $key = mb_strtolower(trim($row['name']));
            if (isset($names[$key])) {
                // A previously manual stop now takes its price from the shared schedule.
                if (!$names[$key]) throw new DomainException('Two priced points have the same name. Choose one.');
                $remove->execute([$names[$key]]);
            }
            $names[$key] = 0;
            $insert->execute([$route,$row['pickup_point_id'],$row['name'],++$order,$fare,
                $row[$reverse ? 'to_first' : 'to_second'] ?? $row[$reverse ? 'from_first' : 'from_second']]);
        }
    }

    public static function save(PDO $db, int $first, int $second, array $rows, ?string $revision = null): void
    {
        if ($first >= $second || !$rows) throw new DomainException('Choose a pair of major offices and at least one point.');
        $lock = $db->prepare('SELECT id FROM offices WHERE id IN (?,?) ORDER BY id FOR UPDATE');
        $lock->execute([$first,$second]);
        $lock->fetchAll();
        RouteStops::endpoints($db,$first,$second);
        if ($revision !== null && $revision !== hash('sha256',json_encode(self::schedules($db)["$first-$second"] ?? []))) {
            throw new DomainException('These fares changed while the page was open. Review the latest values and try again.');
        }
        $routes = $db->prepare('SELECT id,office_id,arrival_office_id FROM routes WHERE
            (office_id=? AND arrival_office_id=?) OR (office_id=? AND arrival_office_id=?) FOR UPDATE');
        $routes->execute([$first,$second,$second,$first]);
        $matching = $routes->fetchAll();
        $points = $db->query('SELECT id,name FROM pickup_points WHERE route_id IS NULL FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
        $delete = $db->prepare('DELETE FROM point_fares WHERE first_office_id=? AND second_office_id=? AND pickup_point_id=?');
        $insert = $db->prepare('INSERT INTO point_fares (first_office_id,second_office_id,pickup_point_id,position,from_first,from_second,to_first,to_second)
            VALUES (?,?,?,?,?,?,?,?)');
        $seen = [];
        foreach ($rows as $id=>$row) {
            if (!isset($points[$id],$row['position'],$row['first'],$row['second']) || !preg_match('/^[1-9]\d{0,5}$/D',$row['position'])) {
                throw new DomainException('Check stop positions and reload if the list has changed.');
            }
            $a = self::price(trim($row['first']));
            $b = self::price(trim($row['second']));
            $toFirst = self::price(trim($row['to_first'] ?? ''));
            $toSecond = self::price(trim($row['to_second'] ?? ''));
            if (($toSecond !== null && $a === null) || ($toFirst !== null && $b === null)) {
                throw new DomainException('Enter the fare to '.$points[$id].' before setting the onward fare in that direction.');
            }
            $delete->execute([$first,$second,$id]);
            if ($a === null && $b === null) continue;
            $name = mb_strtolower(trim($points[$id]));
            if (isset($seen[$name])) throw new DomainException('Use only one point named '.$points[$id].'.');
            $seen[$name] = true;
            $insert->execute([$first,$second,$id,$row['position'],$a,$b,$toFirst,$toSecond]);
        }
        foreach ($matching as $route) {
            self::sync($db,$route['id'],$route['office_id'],$route['arrival_office_id']);
        }
    }
}
