<?php
namespace App\Services;

use DomainException;
use PDO;

final class PassengerSms
{
    public static function scope(PDO $db,int $id): int
    {
        $q=$db->prepare("SELECT role,account_type,office_id,permissions FROM admin_users WHERE id=? AND status='active'");
        $q->execute([$id]);
        $actor=$q->fetch();
        if ($actor && $actor['role']==='superadmin') return 0;
        if (!$actor || !$actor['office_id'] || !in_array($actor['account_type'],['admin','manager'],true)
            || !in_array('customers',explode(',',(string)$actor['permissions']),true)) {
            throw new DomainException('Passenger messaging is unavailable for this account.');
        }
        return (int)$actor['office_id'];
    }

    public static function preview(PDO $db,int $actor,array $input): array
    {
        $scope=self::scope($db,$actor);
        $office=filter_var($input['office'] ?? null,FILTER_VALIDATE_INT);
        $mode=$input['audience'] ?? '';
        $day=(string)($input['day'] ?? '');
        $message=trim((string)($input['message'] ?? ''));
        if ($office===false || $office<0 || ($scope && ($office!==$scope || $mode!=='active'))) {
            throw new DomainException('Choose an office you can access.');
        }
        if (!in_array($mode,['active','all'],true)) throw new DomainException('Choose the passenger group.');
        if ($mode==='active' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day) ||
            !checkdate((int)substr($day,5,2),(int)substr($day,8,2),(int)substr($day,0,4)))) {
            throw new DomainException('Choose a valid travel date.');
        }
        if ($message==='' || mb_strlen($message)>500) throw new DomainException('Enter a message of up to 500 characters.');
        $branch='All offices';
        if ($office) {
            $q=$db->prepare('SELECT name FROM offices WHERE id=?');
            $q->execute([$office]);
            $branch=$q->fetchColumn();
            if (!$branch) throw new DomainException('Office unavailable.');
        }
        $sql="SELECT DISTINCT p.phone FROM trip_passengers p JOIN trips t ON t.id=p.trip_id
            WHERE p.phone IS NOT NULL AND p.payment_status<>'failed'
              AND (p.payment_status='paid' OR p.boarded=1) AND t.status<>'cancelled'";
        $params=[];
        if ($mode==='active') {
            $sql.=" AND t.travel_date=? AND t.status IN ('scheduled','departed')";
            $params[]=$day;
        }
        if ($office) {
            // A stop can be booked from another desk or online. Attribute it by pickup.
            $sql.=" AND COALESCE((
                SELECT IF(COUNT(DISTINCT o.id)>1,0,MIN(o.id)) FROM route_stops s
                LEFT JOIN pickup_points pt ON pt.id=s.pickup_point_id
                JOIN offices o ON o.id=s.office_id OR (s.office_id IS NULL AND o.name=pt.name AND o.is_major=0)
                WHERE s.route_id=t.route_id AND o.name=p.pickup_point AND p.pickup_point<>t.origin
            ),t.office_id)=?";
            $params[]=$office;
        }
        $q=$db->prepare($sql);
        $q->execute($params);
        $numbers=[];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $phone) {
            $number=Sms::normalizePhone($phone);
            if (preg_match('/^[17]\d{8}$/D',$number)) $number='254'.$number;
            if (preg_match('/^[1-9]\d{8,14}$/D',$number)) $numbers[]=$number;
        }
        $numbers=array_values(array_unique($numbers));
        sort($numbers,SORT_STRING);
        $label=$branch.' · '.($mode==='active'?'Active trips on '.date('j M Y',strtotime($day)):'All passenger history');
        return compact('actor','office','mode','day','message','numbers','label','scope');
    }
}
