<?php
// Run against an empty, migrated test_cleanup_* database.
use App\Services\{RecordCleanup as Cleanup, ManagementAccount, UserSales};
foreach (['RecordCleanup','Sms','ManagementAccount','UserSales'] as $service) require __DIR__."/../../app/Services/$service.php";
$db=new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'),[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if (!str_starts_with($db->query('SELECT DATABASE()')->fetchColumn(),'test_cleanup_') || $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn()) throw new RuntimeException('Disposable database required.');
function checkCleanup(bool $ok): void {
    if (!$ok) throw new RuntimeException('Check failed on line '.debug_backtrace()[0]['line']);
}
foreach (ManagementAccount::TYPES as $type) {
    $input=['name'=>'Test','email'=>"$type@example.org",'phone'=>'0712345678',
        'id_number'=>'12345678','id_document_path'=>'id.pdf','passport_path'=>'passport.jpg'];
    $sent=ManagementAccount::create($db,$type,$input,function($phone,$message) use (&$sms) {
        checkCleanup($phone==='254712345678');
        $sms=$message;
        return true;
    });
    $user=$db->query("SELECT * FROM admin_users WHERE account_type='$type'")->fetch();
    checkCleanup($user['id_number']==='12345678' && $user['id_document_path']==='id.pdf' && $user['passport_path']==='passport.jpg');
    preg_match('/password ([a-f0-9]{18})/',$sms,$m);
    checkCleanup($sent && password_verify($m[1],$user['password_hash']) && $user['must_change_password'] && !$user['pin_hash']);
    checkCleanup(($user['role']==='superadmin')===($type==='superadmin') && str_contains($sms,'/admin/superadmin')===($type==='superadmin'));
}
$db->exec("UPDATE admin_users SET must_change_password=0,password_hash='".password_hash('test',PASSWORD_BCRYPT)."';
INSERT INTO offices(name) VALUES ('Test');
INSERT INTO buses(name,plate_number) VALUES ('Test','Mock');
INSERT INTO routes(office_id,bus_id,origin,destination,departure_time,price) SELECT MIN(o.id),MIN(b.id),'A','B','12:00',400 FROM offices o CROSS JOIN buses b;
INSERT INTO trips(bus_id,route_id,origin,destination,travel_date,departure_time,price) SELECT bus_id,id,'A','B',CURDATE(),'12:00',400 FROM routes;
INSERT INTO expenses(category,amount,expense_date) VALUES ('Test',80,CURDATE());
INSERT INTO parcels(parcel_code,receipt_number,origin,destination,item_name,packaging_type,cost,sender_name,sender_phone,recipient_name,recipient_phone,recorded_by,payment_method,payment_status,amount_paid)
SELECT 'X','Y','A','B','Item','box',200,'A','0','B','1',id,'mpesa','paid',200 FROM admin_users WHERE role='superadmin';");
$actor=(int)$db->query("SELECT id FROM admin_users WHERE role='superadmin'")->fetchColumn();
$ticket=function() use ($db,$actor) {
    $db->exec("INSERT INTO trip_passengers(trip_id,seat_number,passenger_name,channel,created_by,payment_method,payment_status,amount,amount_paid,receipt_number)
        SELECT id,1,'Test','office',$actor,'cash','paid',400,400,'test' FROM trips");
};
$ticket();
$run=fn($key)=>Cleanup::run($db,$actor,$key,Cleanup::OPTIONS[$key][1],'test');
$day=$db->query('SELECT CURRENT_DATE')->fetchColumn();
$total=fn($history=false)=>UserSales::report($db,$day,$day,$actor,0,false,$history)['totals']['sales'];
foreach (['routes','password','admin','phrase'] as $bad) {
    try {
        $scope=$bad==='routes'?'routes':'bookings';
        Cleanup::run($db,$bad==='admin'?$actor+1:$actor,$scope,$bad==='phrase'?'RESET EVERYTHING':Cleanup::OPTIONS[$scope][1],$bad==='password'?'wrong':'test');
        throw new RuntimeException('Unsafe action');
    } catch (DomainException $e) {}
}
checkCleanup($total()==600 && Cleanup::counts($db)['routes']===1);
$run('bookings');
checkCleanup($total()==600 && Cleanup::counts($db)['trip_passengers']===0 && $db->query('SELECT COUNT(*) FROM retained_contacts')->fetchColumn()==1);
$run('routes');
checkCleanup(Cleanup::counts($db)['routes']===0 && $db->query("SELECT status FROM trips")->fetchColumn()==='cancelled');
$ticket();
$run('customers');
checkCleanup($total()==1000 && !$db->query('SELECT COUNT(*) FROM retained_contacts')->fetchColumn());
$run('finances');
checkCleanup($total()==0 && $total(true)==1000 && Cleanup::counts($db)['trip_passengers']===1 && Cleanup::counts($db)['expenses']===0);
$run('combined');
checkCleanup(!$db->query('SELECT COUNT(*) FROM retained_contacts')->fetchColumn() && $total(true)==1000);
$ticket();
$db->exec("INSERT INTO extra_sales(receipt,seller_id,category,description,amount,method) VALUES ('X',$actor,'cargo','Test',50,'cash')");
$run('reports');
$rows=[['id'=>$actor,'bookings'=>0,'collected'=>0]];
Cleanup::staffHistory($db,$rows);
checkCleanup($rows[0]['bookings']==3 && $rows[0]['collected']==1200);
checkCleanup($total(true)==1450 && $total()==0 && Cleanup::counts($db)['parcels']===1 && !$db->query('SELECT COUNT(*) FROM trip_passengers')->fetchColumn());
checkCleanup($db->query('SELECT COUNT(*) FROM cleanup_log')->fetchColumn()==6 && $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn()==3);
echo "Six cleanup scopes, access checks, user history and management SMS simulation passed.\n";
