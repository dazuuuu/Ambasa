<?php
namespace App\Services;

use PDO;

final class PassengerProfiles
{
    // Preserve distinct passengers who share a name or a family contact number.
    public static function save(PDO $db, int $id): void
    {
        $db->prepare("INSERT INTO passenger_profiles (passenger_name,phone,id_number,gender,last_booking)
            SELECT TRIM(passenger_name),COALESCE(phone,''),COALESCE(id_number,''),COALESCE(gender,''),id
            FROM trip_passengers WHERE id=? AND payment_status!='failed'
            ON DUPLICATE KEY UPDATE last_booking=GREATEST(last_booking,?)")->execute([$id,$id]);
    }

    public static function suggest(PDO $db, string $name, array &$choices): array
    {
        $name = trim($name);
        if (mb_strlen($name)<3 || mb_strlen($name)>150) return [];
        $stmt = $db->prepare("SELECT id,passenger_name,phone,id_number FROM passenger_profiles
            WHERE passenger_name LIKE ? ESCAPE '!' ORDER BY last_booking DESC LIMIT 8");
        $stmt->execute([strtr($name,['!'=>'!!','%'=>'!%','_'=>'!_']).'%']);
        $results = [];
        foreach ($stmt as $p) {
            $token = bin2hex(random_bytes(16));
            $choices[$token] = [(int)$p['id'],time()+300];
            $results[] = ['token'=>$token,'name'=>$p['passenger_name'],
                'hint'=>($p['phone'] ? ' · phone ending '.substr($p['phone'],-4) : '')
                    .($p['id_number'] ? ' · ID ending '.substr($p['id_number'],-3) : '')];
        }
        $choices = array_slice($choices,-64,null,true);
        return $results;
    }

    public static function details(PDO $db, string $token, array $choices): ?array
    {
        if (($choices[$token][1] ?? 0) < time()) return null;
        $stmt = $db->prepare('SELECT passenger_name AS name,phone,id_number,gender FROM passenger_profiles WHERE id=?');
        $stmt->execute([$choices[$token][0]]);
        return $stmt->fetch() ?: null;
    }
}
