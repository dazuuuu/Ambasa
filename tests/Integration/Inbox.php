<?php
// Run against a test database with database/schema.sql loaded.
use App\Services\Inbox;
use App\Services\StaffBroadcast;
require __DIR__.'/../../app/Services/StaffBroadcast.php';
require __DIR__.'/../../app/Services/Sms.php';
require __DIR__.'/../../app/Services/Inbox.php';

function checkInbox(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected inbox visibility');
}
$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->beginTransaction();
try {
    $db->exec("INSERT INTO offices(name) VALUES ('Inbox A')");
    $a = (int)$db->lastInsertId();
    $db->exec("INSERT INTO offices(name) VALUES ('Inbox B')");
    $b = (int)$db->lastInsertId();
    $user = static function ($type,$office) use ($db) {
        $db->prepare("INSERT INTO admin_users(name,password_hash,role,account_type,office_id)
            VALUES ('Test','disabled',?,?,?)")->execute([$type==='superadmin'?$type:'admin',$type,$office]);
        return (int)$db->lastInsertId();
    };
    $desk = $user('frontdesk',$a);
    $receiver = $user('frontdesk',$b);
    $other = $user('frontdesk',$b);
    $admin = $user('admin',$a);
    $manager = $user('manager',$a);
    $outside = $user('manager',$b);
    $director = $user('superadmin',null);
    $since = (int)$db->query('SELECT COALESCE(MAX(id),0) FROM admin_notifications')->fetchColumn();
    Inbox::post($db,$admin,$b,'departure','Bus departed');
    $id = (int)$db->lastInsertId();
    $recent = static fn($user)=>Inbox::poll($db,$user,$since)['items'];
    checkInbox(count($recent($receiver))===1 && !$recent($desk));
    Inbox::open($db,$receiver,0);
    checkInbox(!$recent($receiver));
    Inbox::dismiss($db,$receiver,$id);
    checkInbox(!Inbox::open($db,$receiver,0)['items'] && count($recent($other))===1);
    Inbox::sales($db,$desk,$desk,$a,'2026-01-01',500,false);
    foreach ([$admin,$manager,$director] as $actor) checkInbox(count($recent($actor))===1);
    checkInbox(!$recent($outside) && !$recent($desk));
    Inbox::sales($db,$manager,$desk,$a,'2026-01-01',400,true);
    checkInbox(count($recent($director))===2 && !$recent($outside));
    $db->exec("UPDATE admin_users SET status='suspended' WHERE id=$other");
    $db->exec("UPDATE admin_users SET phone='0700123456' WHERE id=$desk");
    $db->exec("UPDATE admin_users SET phone='+254700123456' WHERE id=$receiver");
    checkInbox(StaffBroadcast::notify($db,$manager,'Not permitted')===0);
    checkInbox(StaffBroadcast::phones($db,$admin)===[]);
    checkInbox(count(array_keys(StaffBroadcast::phones($db,$director),'254700123456',true))===1);
    $since = (int)$db->query('SELECT MAX(id) FROM admin_notifications')->fetchColumn();
    $expected = (int)$db->query("SELECT COUNT(*) FROM admin_users WHERE id<>$director AND status='active'")->fetchColumn();
    checkInbox(StaffBroadcast::notify($db,$director,'All offices')===$expected);
    foreach ([$desk,$receiver,$outside] as $actor) checkInbox(Inbox::poll($db,$actor,$since)['items'][0]['message']==='All offices');
    checkInbox(!Inbox::poll($db,$director,$since)['items']);
    checkInbox(!Inbox::poll($db,$user('frontdesk',$b),$since)['items']);
    echo "Staff broadcasts and phone deduplication passed.\n";
    echo "Notification scope, read state, individual deletion and collections passed.\n";
} finally {
    $db->rollBack();
}
