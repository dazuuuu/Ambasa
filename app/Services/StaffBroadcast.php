<?php
namespace App\Services;

use PDO;

final class StaffBroadcast
{
    public static function allowed(PDO $db,int $sender): bool
    {
        $q=$db->prepare("SELECT 1 FROM admin_users WHERE id=? AND role='superadmin' AND status='active'");
        $q->execute([$sender]);
        return (bool)$q->fetchColumn();
    }

    // Address current accounts individually so future hires cannot read earlier broadcasts.
    public static function notify(PDO $db,int $sender,string $message): int
    {
        $q=$db->prepare("INSERT INTO admin_notifications(sender_id,recipient_id,recipient_scope,message)
            SELECT s.id,u.id,'user',? FROM admin_users s JOIN admin_users u ON u.id<>s.id
            WHERE s.id=? AND s.role='superadmin' AND s.status='active' AND u.status='active'");
        $q->execute([$message,$sender]);
        return $q->rowCount();
    }

    public static function phones(PDO $db,int $sender): array
    {
        if (!self::allowed($db,$sender)) return [];
        // Prefer the login phone when a staff record has been linked to an account.
        $q=$db->prepare("SELECT u.phone FROM admin_users u WHERE u.status='active' AND u.id<>?
            UNION ALL
            SELECT s.phone FROM staff_members s LEFT JOIN admin_users u ON u.id=s.admin_user_id
            WHERE s.status='active' AND (s.admin_user_id IS NULL OR
                (u.status='active' AND u.id<>? AND COALESCE(TRIM(u.phone),'')=''))");
        $q->execute([$sender,$sender]);
        $phones=[];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $phone) {
            $number=Sms::normalizePhone((string)$phone);
            if ($number!=='') $phones[]=$number;
        }
        return array_values(array_unique($phones));
    }
}
