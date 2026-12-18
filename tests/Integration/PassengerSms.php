<?php
use App\Services\PassengerSms;
require __DIR__.'/../../app/Services/Sms.php';
require __DIR__.'/../../app/Services/PassengerSms.php';

$db=new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->exec("CREATE TEMPORARY TABLE admin_users (id INT, role TEXT, account_type TEXT, office_id INT, permissions TEXT, status TEXT);
    INSERT INTO admin_users VALUES (1,'superadmin','superadmin',NULL,NULL,'active'),
        (2,'admin','manager',1,'customers','active'),(3,'admin','frontdesk',1,'customers','active');
    CREATE TEMPORARY TABLE offices(id INT,name TEXT,is_major INT);
    INSERT INTO offices VALUES (1,'Origin',1),(2,'Stop',0);
    CREATE TEMPORARY TABLE pickup_points(id INT,name TEXT);
    CREATE TEMPORARY TABLE route_stops(route_id INT,office_id INT,pickup_point_id INT);
    INSERT INTO route_stops VALUES (1,2,NULL);
    CREATE TEMPORARY TABLE trips(id INT,route_id INT,office_id INT,origin TEXT,travel_date DATE,status TEXT);
    INSERT INTO trips VALUES (1,1,1,'Origin','2026-01-01','departed'),(2,1,1,'Origin','2025-12-31','arrived'),
        (3,1,1,'Origin','2026-01-01','cancelled');
    CREATE TEMPORARY TABLE trip_passengers(trip_id INT,phone TEXT,pickup_point TEXT,boarded INT,payment_status TEXT);
    INSERT INTO trip_passengers VALUES (1,'0700000001',NULL,0,'paid'),(1,'+254700000001','Origin',0,'paid'),
        (1,'700000002','Stop',1,'pending'),(2,'0700000003',NULL,0,'paid'),(1,'0700000004',NULL,0,'failed'),
        (3,'0700000005',NULL,0,'paid'),(1,'0700000006',NULL,0,'pending')");
$preview=static fn($actor,$office,$audience='active')=>PassengerSms::preview($db,$actor,
    compact('office','audience')+['day'=>'2026-01-01','message'=>'Preview only'])['numbers'];
if ($preview(2,1)!==['254700000001'] || $preview(1,2)!==['254700000002']
    || $preview(1,0)!==['254700000001','254700000002']
    || $preview(1,0,'all')!==['254700000001','254700000002','254700000003']) {
    throw new RuntimeException('Incorrect passenger audience');
}
foreach ([[2,0],[2,2],[2,1,'all'],[3,1]] as $args) {
    try { $preview(...$args); throw new RuntimeException('Unauthorized preview'); }
    catch (DomainException $e) {}
}
echo "Passenger SMS audience and office permissions passed.\n";
