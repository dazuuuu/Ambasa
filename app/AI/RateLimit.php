<?php
namespace App\AI;

use PDO;
use RuntimeException;

final class RateLimit
{
    public static function allow(PDO $db, Context $user): bool
    {
        $database=(string)$db->query('SELECT DATABASE()')->fetchColumn();
        $lock='ambasa_ai_'.substr(hash('sha256',$database.':'.$user->id),0,48);
        $gate=$db->prepare('SELECT GET_LOCK(?,2)');
        $gate->execute([$lock]);
        if ((int)$gate->fetchColumn()!==1) return false;
        try {
            $count=$db->prepare("SELECT COUNT(*) FROM activity_logs WHERE admin_id=? AND path='/admin/ai/request' AND created_at>=NOW()-INTERVAL 60 SECOND");
            $count->execute([$user->id]);
            if ((int)$count->fetchColumn()>=12) return false;
            $insert=$db->prepare("INSERT INTO activity_logs(admin_id,account_type,method,path) VALUES (?,?,'POST','/admin/ai/request')");
            if (!$insert->execute([$user->id,$user->type])) throw new RuntimeException('AI rate limit unavailable');
            return true;
        } finally {
            $release=$db->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lock]);
        }
    }
}
