<?php
namespace App\Services;

use PDO;

final class Inbox
{
    // Check current assignment and role on every request, including polling and deletion.
    private const AUDIENCE = " FROM admin_notifications n
        JOIN admin_users me ON me.id=? AND me.status='active'
        JOIN admin_users sender ON sender.id=n.sender_id
        LEFT JOIN admin_notification_reads r ON r.admin_id=me.id AND r.notification_id=n.id
        WHERE r.deleted_at IS NULL AND n.sender_id<>me.id AND (
            (n.event_type IN ('confirmed','collected') AND (me.role='superadmin' OR
                (me.account_type IN ('manager','admin') AND me.office_id=n.recipient_office_id)))
            OR (n.event_type='departure' AND n.recipient_office_id=me.office_id AND me.account_type='frontdesk')
            OR (n.event_type='message' AND (
                (n.recipient_scope='user' AND n.recipient_id=me.id)
                OR (n.recipient_scope='office_staff' AND n.recipient_office_id=me.office_id)
                OR (n.recipient_scope='managers' AND me.account_type='manager')
            ))
        )";

    public static function post(PDO $db,int $sender,int $office,string $event,string $message,?string $day=null): void
    {
        $db->prepare("INSERT INTO admin_notifications
            (sender_id,recipient_office_id,recipient_scope,event_type,message,sale_date)
            VALUES (?,?,'office_staff',?,?,?)")->execute([$sender,$office,$event,$message,$day]);
    }

    public static function sales(PDO $db,int $actor,int $seller,int $office,string $day,float $amount,bool $collected): void
    {
        $q = $db->prepare('SELECT u.name,o.name office FROM admin_users u JOIN offices o ON o.id=? WHERE u.id=?');
        $q->execute([$office,$seller]);
        $staff = $q->fetch();
        if (!$staff) return;
        $sum = number_format($amount,2);
        $message = $collected
            ? "KES $sum collected from {$staff['name']} at {$staff['office']} for $day."
            : "{$staff['name']} confirmed KES $sum in gross sales at {$staff['office']} for $day. Review expenses and collect funds.";
        self::post($db,$actor,$office,$collected?'collected':'confirmed',$message,$day);
    }

    public static function poll(PDO $db,int $user,int $since): array
    {
        $q = $db->prepare('SELECT COUNT(*) unread, COALESCE(MAX(n.id),0) latest'.self::AUDIENCE.' AND r.read_at IS NULL');
        $q->execute([$user]);
        $row = $q->fetch();
        $latest = (int)$row['latest'];
        $items = [];
        if ($latest>$since && $since>=0) {
            $q = $db->prepare('SELECT n.id,n.message,sender.name sender_name'.self::AUDIENCE.
                ' AND r.read_at IS NULL AND n.id>? AND n.id<=? ORDER BY n.id DESC LIMIT 3');
            $q->execute([$user,$since,$latest]);
            $items = $q->fetchAll();
        }
        return ['unread'=>(int)$row['unread'],'latest'=>$latest,'items'=>$items];
    }

    public static function open(PDO $db,int $user,int $before): array
    {
        $q = $db->prepare('SELECT n.id,n.message,n.event_type,n.sale_date,n.recipient_office_id,n.created_at,
            sender.name sender_name,r.read_at'.self::AUDIENCE.' AND (?=0 OR n.id<?) ORDER BY n.id DESC LIMIT 51');
        $q->execute([$user,$before,$before]);
        $items = $q->fetchAll();
        $next = count($items)>50 ? (int)$items[49]['id'] : 0;
        $items = array_slice($items,0,50);
        $unread = [];
        foreach ($items as $item) {
            if (!$item['read_at']) $unread[] = (int)$item['id'];
        }
        if ($unread) {
            $values = implode(',',array_fill(0,count($unread),'(?,?)'));
            $args = [];
            foreach ($unread as $id) array_push($args,$id,$user);
            $db->prepare("INSERT IGNORE INTO admin_notification_reads(notification_id,admin_id) VALUES $values")->execute($args);
        }
        return compact('items','next');
    }

    public static function dismiss(PDO $db,int $user,int $id): void
    {
        $q = $db->prepare('SELECT n.id'.self::AUDIENCE.' AND n.id=?');
        $q->execute([$user,$id]);
        if (!$q->fetchColumn()) return;
        $db->prepare('INSERT INTO admin_notification_reads(notification_id,admin_id,deleted_at)
            VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE deleted_at=NOW()')->execute([$id,$user]);
    }
}
