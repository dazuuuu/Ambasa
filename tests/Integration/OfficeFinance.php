<?php
require_once __DIR__.'/../../app/Services/RecordCleanup.php';
use App\Services\OfficeFinance;
require __DIR__.'/../../app/Services/ExpenseLedger.php';
require __DIR__.'/../../app/Services/OfficeFinance.php';

$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->exec("CREATE TEMPORARY TABLE offices (id INT,name TEXT,main_location TEXT);
    CREATE TEMPORARY TABLE admin_users (id INT,office_id INT,role TEXT,account_type TEXT,status TEXT);
    CREATE TEMPORARY TABLE trips (id INT,office_id INT);
    CREATE TEMPORARY TABLE trip_passengers (trip_id INT,created_by INT,channel TEXT,created_at DATETIME,payment_status TEXT,amount_paid DECIMAL(10,2));
    CREATE TEMPORARY TABLE parcels (recorded_by INT,origin_office_id INT,created_at DATETIME,payment_status TEXT,amount_paid DECIMAL(10,2));
    CREATE TEMPORARY TABLE extra_sales (seller_id INT,created_at DATETIME,amount DECIMAL(10,2));
    CREATE TEMPORARY TABLE expenses (office_id INT,expense_date DATE,approval_status TEXT,amount DECIMAL(10,2));
    CREATE TEMPORARY TABLE frontdesk_sales_confirmations (office_id INT,sale_date DATE,status TEXT,net_collected DECIMAL(10,2),grand_total DECIMAL(10,2));
    INSERT INTO offices VALUES (1,'Central','Nairobi'),(2,'Central','Moyale');
    INSERT INTO admin_users VALUES (1,1,'admin','manager','active'),(2,2,'admin','admin','active'),
        (3,NULL,'superadmin','superadmin','active'),(4,1,'admin','frontdesk','active');
    INSERT INTO trips VALUES (1,2);
    INSERT INTO trip_passengers VALUES (1,4,'office','2025-01-01','pending',125.55),
        (1,4,'online','2025-01-01','paid',80),(1,4,'office','2025-01-01','failed',50),
        (1,4,'online','2025-01-02','paid',100);
    INSERT INTO parcels VALUES (4,2,'2025-01-01 23:59:59','paid',40);
    INSERT INTO extra_sales VALUES (4,'2025-01-01',10);
    INSERT INTO expenses VALUES (1,'2025-01-01','approved',40),(1,'2025-01-01','pending',50),
        (2,'2025-01-01','rejected',80),(NULL,'2025-01-01','approved',5);
    INSERT INTO frontdesk_sales_confirmations VALUES (1,'2025-01-01','collected',135.55,175.55)");
function verifyOfficeFinance(bool $ok): void {
    if (!$ok) throw new RuntimeException('Office finance assertion failed');
}
$day='2025-01-01';
$db->exec("ALTER TABLE trip_passengers ADD id INT, ADD payment_method TEXT");
$db->exec("ALTER TABLE trip_passengers ADD amount INT; CREATE TEMPORARY TABLE retained_ticket_sales LIKE trip_passengers");
$report=OfficeFinance::report($db,3,$day,$day,0);
verifyOfficeFinance($report['totals']['net']===21055 && $report['totals']['gross']===25555);
verifyOfficeFinance($report['branches'][0]['totals']['approved']===500);
verifyOfficeFinance(array_key_last($report['branches'])==='online');
verifyOfficeFinance($report['branches']['online']['days'][$day]['online']===8000);
verifyOfficeFinance($report['branches'][2]['totals']['online']===0);
$manager=OfficeFinance::report($db,1,$day,$day,2);
verifyOfficeFinance(array_keys($manager['branches'])===[1] && $manager['totals']['net']===13555);
verifyOfficeFinance($manager['totals']['pending']===5000 && $manager['totals']['handover']===13555);
verifyOfficeFinance(OfficeFinance::report($db,2,$day,'2025-01-02',0)['totals']['net']===18000);
foreach ([[4,$day],[3,'2025-02-31']] as [$actor,$end]) {
    try {
        OfficeFinance::report($db,$actor,$day,$end,0);
        throw new RuntimeException('Invalid request accepted');
    } catch (DomainException $expected) {}
}
echo "Office finance totals, scope and dates passed.\n";
