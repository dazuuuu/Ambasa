<?php
use App\Services\DashboardPreview;

require __DIR__.'/../../app/Services/DashboardPreview.php';
$db = new PDO('sqlite::memory:');
$db->exec("CREATE TEMPORARY TABLE offices (id INT,name TEXT);
    CREATE TEMPORARY TABLE admin_users (id INT,name TEXT,role TEXT,account_type TEXT,office_id INT,
        status TEXT,permissions TEXT,must_change_password INT DEFAULT 0);
    INSERT INTO admin_users(id,name,role,account_type,office_id,status) VALUES
        (1,'Super','superadmin','superadmin',NULL,'active'),
        (2,'Office admin','admin','admin',1,'active'),
        (3,'Desk','admin','frontdesk',1,'active'),
        (4,'Other','admin','frontdesk',2,'active'),
        (5,'Inactive','admin','frontdesk',1,'suspended'),
        (6,'Crew','admin','conductor',1,'active'),
        (7,'Manager','admin','manager',1,'active')");
$super = ['admin_id'=>1,'admin_role'=>'superadmin','admin_account_type'=>'superadmin'];
$admin = ['admin_id'=>2,'admin_role'=>'admin','admin_account_type'=>'admin','admin_office_id'=>1];
$check = function (array $actor, ?string $role, ?int $target, array $expected) use ($db) {
    $rows = DashboardPreview::accounts($db,$actor,$role,$target);
    if (array_map('intval',array_column($rows,'id')) !== $expected) throw new RuntimeException('Unexpected account access');
};
$check($admin,'frontdesk',null,[3]);
$check($admin,'frontdesk',4,[]);
$check($admin,'frontdesk',5,[]);
$check($admin,'frontdesk',6,[]);
$check($admin,'conductor',6,[6]);
$check($admin,null,7,[]);
$check($super,'frontdesk',null,[3,4]);
$check($super,null,7,[7]);
$check($super,null,1,[]);
$check($admin+['preview_original'=>$super],'frontdesk',3,[]);
$db->exec("UPDATE admin_users SET status='suspended' WHERE id=2");
$check($admin,'frontdesk',3,[]);
echo "Live dashboard access checks passed.\n";
