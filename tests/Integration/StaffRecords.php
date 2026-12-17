<?php
// Standalone MySQL integration test. Each fixture table is connection-local.
use App\Services\StaffRecords;
use App\Services\PassengerProfiles;
use App\Policies\Frontdesk;
require __DIR__.'/../../app/Services/StaffRecords.php';
require __DIR__.'/../../app/Services/PassengerProfiles.php';
require __DIR__.'/../../app/Policies/Frontdesk.php';

function expectRecord(bool $ok): void {
    if (!$ok) throw new RuntimeException('Staff record assertion failed');
}
$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->exec("CREATE TEMPORARY TABLE parcels (id INT,parcel_code TEXT,receipt_number TEXT,origin TEXT,destination TEXT,
    item_name TEXT,recipient_name TEXT,amount_paid INT,status TEXT,created_at DATETIME,recorded_by INT);
    CREATE TEMPORARY TABLE trips (id INT,origin TEXT,destination TEXT,travel_date DATE,departure_time TIME,status TEXT,bus_id INT);
    CREATE TEMPORARY TABLE staff_members (id INT,admin_user_id INT);
    CREATE TEMPORARY TABLE buses (id INT,crew_staff_id INT);
    CREATE TEMPORARY TABLE trip_passengers (id INT,trip_id INT,passenger_name TEXT,phone TEXT,id_number TEXT,gender TEXT,
        pnr TEXT,receipt_number TEXT,seat_number INT,seat_label TEXT,pickup_point TEXT,dropoff_point TEXT,payment_status TEXT,group_token TEXT);
    INSERT INTO parcels VALUES (1,'PR123','R123','A','B','Item','Jane',100,'in_transit',NOW(),2);
    INSERT INTO trips VALUES (1,'A','B',CURDATE(),'12:00','scheduled',1),(2,'B','A',CURDATE(),'14:00','scheduled',2);
    INSERT INTO staff_members VALUES(1,3);
    INSERT INTO buses VALUES(1,1),(2,NULL);
    INSERT INTO trip_passengers VALUES
        (1,1,'Alex Rider','0700000001','FIRST','male','PNRTEST','AML-1',3,'3A',NULL,'Stop','paid','GROUP1'),
        (2,2,'Alex Rider','0700000002','SECOND','male','PNRFAIL','AML-2',4,NULL,NULL,NULL,'failed','GROUP2')");
$migration = file_get_contents(__DIR__.'/../../database/migrations/037_personal_parcels.sql');
$db->exec(str_replace('CREATE TABLE passenger_profiles','CREATE TEMPORARY TABLE passenger_profiles',$migration));
expectRecord(StaffRecords::parcels($db,1,'all',1)===[]);
expectRecord(StaffRecords::lookup($db,'PR12')===[]);
expectRecord(StaffRecords::lookup($db,'pr123')[0]['recipient_name']==='Jane');
expectRecord(StaffRecords::receive($db,1,1));
expectRecord(!StaffRecords::receive($db,1,3));
expectRecord(count(StaffRecords::parcels($db,1,'received',1))===1);
expectRecord(count(StaffRecords::parcels($db,2,'sent',1))===1);
expectRecord(StaffRecords::parcels($db,3,'all',1)===[]);
foreach (['AML-1','PNRTEST','BTC1','GROUP1'] as $code) {
    $ticket=StaffRecords::lookup($db,$code)[0];
    expectRecord($ticket['destination']==='Stop' && !isset($ticket['id_number']) && !isset($ticket['phone']));
}
expectRecord(StaffRecords::lookup($db,'PNRFAIL')===[]);
$choices=[];
expectRecord(count(PassengerProfiles::suggest($db,'Alex',$choices))===1);
$db->exec("UPDATE trip_passengers SET payment_status='paid' WHERE id=2");
PassengerProfiles::save($db,2);
PassengerProfiles::save($db,2);
$matches=PassengerProfiles::suggest($db,'Ale',$choices);
expectRecord(count($matches)===2 && !isset($matches[0]['id_number']));
expectRecord(PassengerProfiles::details($db,$matches[0]['token'],$choices)['id_number']==='SECOND');
expectRecord(PassengerProfiles::details($db,$matches[0]['token'],[])===null);
expectRecord(!PassengerProfiles::suggest($db,'%%%',$choices));
$_SESSION['admin_account_type']='conductor';
expectRecord(Frontdesk::active());
expectRecord(Frontdesk::allows($db,'/admin/conductor/trip/1',3,1));
expectRecord(!Frontdesk::allows($db,'/admin/conductor/trip/2',3,1));
expectRecord(!Frontdesk::allows($db,'/admin/conductor/passenger/2/boarded',3,1));
expectRecord(!Frontdesk::allows($db,'/admin/passenger-suggestions',3,1));
expectRecord(!Frontdesk::allows($db,'/admin/reports/finance.xlsx',3,1));
echo "Personal parcels, lookup, profiles and conductor restrictions passed.\n";
