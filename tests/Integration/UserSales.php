<?php
require_once __DIR__.'/../../app/Services/RecordCleanup.php';
// Run with TEST_MYSQL_DSN and TEST_MYSQL_USER set. All fixtures are connection-local.
use App\Services\SeatTransfer;
use App\Services\UserSales;
use App\Services\ExtraSale;
use App\Policies\Frontdesk;
require __DIR__.'/../../app/Policies/Frontdesk.php';
require __DIR__.'/../../app/Support/BusLayout.php';
require __DIR__.'/../../app/Services/ExtraSale.php';

require __DIR__.'/../../app/Services/SeatTransfer.php';
require __DIR__.'/../../app/Services/UserSales.php';

function checkSales(bool $ok): void
{
    if (!$ok) throw new RuntimeException('Unexpected sales or transfer result');
}

$db = new PDO(getenv('TEST_MYSQL_DSN'), getenv('TEST_MYSQL_USER'), getenv('TEST_MYSQL_PASSWORD'));
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE',
    file_get_contents(__DIR__.'/../../database/migrations/033_seat_transfers.sql')));
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE',
    file_get_contents(__DIR__.'/../../database/migrations/035_extra_sales.sql')));
$db->exec("CREATE TEMPORARY TABLE offices (id INT, name TEXT, is_major INT, main_location TEXT);
    CREATE TEMPORARY TABLE admin_users (id INT, name TEXT, office_id INT, account_type TEXT);
    CREATE TEMPORARY TABLE trips (id INT, office_id INT, status TEXT);
    CREATE TEMPORARY TABLE trip_passengers (id INT, trip_id INT, created_by INT, passenger_name TEXT,
        phone TEXT, channel TEXT, amount_paid DECIMAL(10,2), payment_method TEXT, payment_status TEXT,
        receipt_number TEXT, boarded INT DEFAULT 0, id_number TEXT, gender TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
    CREATE TEMPORARY TABLE parcels (recorded_by INT, amount_paid INT, payment_method TEXT,
        payment_status TEXT, status TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP);
    INSERT INTO offices VALUES (1,'Biashara Street',1,'Moyale'),(2,'Stop',0,'moyale'),(3,'Eastleigh',1,'Nairobi');
    INSERT INTO admin_users VALUES (1,'Ana',1,'frontdesk'),(2,'Ben',2,'frontdesk'),(3,'Joe',1,'admin');
    INSERT INTO trips VALUES (1,1,'scheduled');
    INSERT INTO trip_passengers (id,trip_id,created_by,passenger_name,phone,channel,amount_paid,payment_method,payment_status,receipt_number)
        VALUES (1,1,1,'Old','0700111222','office',500,'mpesa','paid','ABC'),
               (2,1,1,'Other','0700111223','office',100,'cash','paid','DEF'),
               (3,1,NULL,'Web','0700111224','online',600,'mpesa','paid','XYZ'),
               (4,1,1,'Failed','0700111225','office',600,'mpesa','failed','FFF');
    INSERT INTO parcels (recorded_by,amount_paid,payment_method,payment_status,status)
        VALUES (1,120,'mpesa','paid','in_transit'), (1,80,'cash','paid','arrived'), (2,25,'cash','paid','arrived')");
$today = $db->query('SELECT CURRENT_DATE')->fetchColumn();
$actor = ['admin_id'=>3,'admin_account_type'=>'admin'];
foreach ([
    ['admin_id'=>2,'admin_account_type'=>'frontdesk','admin_office_id'=>2],
    ['admin_id'=>2,'admin_account_type'=>'frontdesk','admin_office_id'=>1],
    ['admin_id'=>3,'admin_account_type'=>'conductor'],
] as $denied) {
    try {
        SeatTransfer::transfer($db, $denied, 1, 'Old', 'New', '0700111226');
        throw new RuntimeException('Unauthorized transfer');
    } catch (DomainException $expected) {}
}
SeatTransfer::transfer($db, $actor, 1, 'Old', 'New', '0700111226');
checkSales((bool) $db->query("SELECT 1 FROM trip_passengers WHERE id=1 AND passenger_name='New'
    AND receipt_number='ABC' AND amount_paid=500 AND created_by=1")->fetchColumn());
$db->exec("ALTER TABLE trip_passengers ADD amount INT; CREATE TEMPORARY TABLE retained_ticket_sales LIKE trip_passengers");
$report = UserSales::report($db, $today, $today, 0, 0);
checkSales(array_keys($report['groups']) === [1,2,3,'Online']);
checkSales($report['totals']['banking'] == 1425 && $report['totals']['transfers'] == 1);
checkSales($report['groups'][1][1]['transfers'] == 1);
$filtered = UserSales::report($db, $today, $today, 1, 1)['totals'];
checkSales($filtered['cash'] == 180 && $filtered['ticket_mpesa'] == 500 && $filtered['parcel_mpesa'] == 120
    && $filtered['banking'] == 800 && !$filtered['transfers']);
checkSales(UserSales::report($db, $today, $today, 0, 2)['totals']['banking'] == 25);
ob_start();
UserSales::csv($report);
$csv = ob_get_clean();
checkSales(str_contains($csv, 'Biashara Street') && !str_contains($csv, ',Office,'));
checkSales(str_contains($csv, 'Totals,1200,0,225,0,0,1,0,0,1425,1425'));
checkSales($report['subtotals'][1]['sales'] == 800);
checkSales(UserSales::report($db, $today, $today, 0, 1)['totals']['sales'] == 800);
checkSales(UserSales::report($db, $today, $today, 0, 1, true)['totals']['sales'] == 600);
checkSales(UserSales::report($db, $today, $today, 0, 2, true)['totals']['sales'] == 0);
ob_start();
UserSales::csv($report, true);
checkSales(str_contains(ob_get_clean(), 'Totals,1100,120,0,205,1425'));
echo "User sales tests passed.\n";
require __DIR__.'/../../app/Core/helpers.php';
$tab = 'daily';
$canSeeRevenue = true;
$canViewOfficeReports = false;
$staffReport = [];
$officeList = [['id'=>1,'name'=>'Biashara Street']];
$payments = $onlineOnly = false;
$reportOfficeId = $reportStaffId = 0;
$userSales = $report;
$fromDate = $toDate = $today;
ob_start();
require __DIR__.'/../../app/Views/pages/admin/reports.php';
$html = ob_get_clean();
checkSales(str_contains($html, '>Biashara Street</h4>') && str_contains($html, '>Online</h3>')
    && !str_contains($html, '<th>Office</th>') && str_contains($html, '>1,425</td>'));
checkSales(substr_count($html, 'Sub-Totals') === 4 && substr_count($html, '<thead>') === 4);
checkSales(str_contains($html, 'Voucher Tickets</th>') && str_contains($html, 'Expected Banking</th>'));
$payments = true;
ob_start();
require __DIR__.'/../../app/Views/pages/admin/reports.php';
$html = ob_get_clean();
checkSales(str_contains($html, 'Ticket M-Pesa</th>') && str_contains($html, 'Cash Received</th>'));
checkSales(substr_count($html, '>Moyale</h3>') === 1 && str_contains($html,'>Stop</h4>'));
checkSales(strpos($html,'>Stop</h4>') < strpos($html,'>Nairobi</h3>'));
checkSales(substr_count($csv, 'User,') === 4 && substr_count($csv,'Moyale,') === 1);
checkSales(!str_contains($html, 'Other offices') && !str_contains($html, '<th>Route</th>'));
checkSales(UserSales::report($db,$today,$today,1,2)['locations'] === []);
checkSales(array_keys(UserSales::report($db,$today,$today,0,0,true)['locations']) === ['web']);
checkSales(substr_count($html,'<table ') === 4 && substr_count($html,'>Grand Total</th>') === 1);
checkSales(strpos($html,'<h3>Moyale</h3>') < strpos($html,'<h4>Biashara Street</h4>'));
checkSales(strpos($html,'<h4>Biashara Street</h4>') < strpos($html,'<thead>'));
checkSales(strpos($html,'</table>') < strpos($html,'<h4>Stop</h4>'));
echo "Report rendering passed.\n";

$db->exec("CREATE TEMPORARY TABLE buses (id INT,total_seats INT,seat_layout TEXT);
    INSERT INTO buses VALUES(1,30,NULL);
    ALTER TABLE trips ADD bus_id INT DEFAULT 1, ADD locked_seats TEXT;
    ALTER TABLE trip_passengers ADD seat_number INT, ADD seat_label TEXT, ADD has_luggage INT, ADD luggage_description TEXT;
    UPDATE trip_passengers SET seat_number=id;
    UPDATE admin_users SET office_id=1 WHERE id=2");
$desk = ['admin_id'=>1, 'admin_account_type'=>'frontdesk','admin_office_id'=>1];
foreach (['/admin/luggage','/admin/receipt/ticket/1','/admin/bookings/passenger/1/transfer','/admin/bookings/passenger/1/collect-payment'] as $path) {
    checkSales(Frontdesk::allows($db,$path,1,1));
    if ($path !== '/admin/luggage') checkSales(!Frontdesk::allows($db,$path,2,1));
}
foreach (['/admin/extra-sales','/admin/bookings/trip/1/manifest.xlsx','/admin/reports/finance.xlsx','/admin/customers','/admin/website','/admin/bookings/passenger/1/delete'] as $path) {
    checkSales(!Frontdesk::allows($db,$path,1,1));
}
function recordTestSale($db,$seller,$type,$overrides=[]) {
    ExtraSale::record($db,$seller,$overrides+['category'=>$type,'amount'=>'20.50','method'=>'cash',
        'description'=>'Example', 'receipt'=>bin2hex(random_bytes(12)), 'ticket'=>'ABC','seat'=>'3A']);
}
foreach ([['ticket'=>'XYZ'],['seat'=>'1B']] as $invalid) {
    try {
        if (isset($invalid['ticket'])) recordTestSale($db,$desk,'luggage',$invalid);
        else recordTestSale($db,$actor,'upgrades',$invalid);
        throw new RuntimeException('Invalid ticket or upgrade accepted');
    } catch (DomainException $expected) {}
}
foreach (array_keys(ExtraSale::TYPES) as $type) {
    if ($type !== 'luggage') {
        try {
            recordTestSale($db,$desk,$type);
            throw new RuntimeException('Frontdesk recorded a general sale.');
        } catch (DomainException $expected) {}
    }
    recordTestSale($db,$type === 'luggage' ? $desk : $actor,$type);
}
recordTestSale($db,$actor,'cargo',['method'=>'mpesa','reference'=>'TEST654321']);
try {
    recordTestSale($db,$desk,'luggage',['method'=>'mpesa','reference'=>'TEST654321']);
    throw new RuntimeException('Duplicate payment accepted');
} catch (DomainException $expected) {}
checkSales((bool)$db->query("SELECT 1 FROM trip_passengers WHERE id=1 AND seat_label='3A' AND has_luggage=1 AND luggage_description='Example'")->fetchColumn());
$mine = UserSales::report($db,$today,$today,1,0);
checkSales($mine['totals']['sales']==820.50 && $mine['totals']['cash']==200.50);
checkSales(count($mine['groups'][1])===1 && !isset($mine['groups']['Online']));
checkSales(UserSales::report($db,$today,$today,3,0)['totals']['extra_mpesa']==20.50);
checkSales(UserSales::report($db,$today,$today,0,0)['totals']['sales']==1548);
echo "Extra sales and ownership checks passed.\n";

// Personal reports retain the sales template without exposing other sellers or branches.
$from = $to = $today;
$userSales = $mine;
$totals = $mine['totals'];
$payments = false;
$confirmation = false;
$_SESSION['admin_name'] = 'Ana';
ob_start();
require __DIR__.'/../../app/Views/pages/frontdesk/daily-sales.php';
$personal = ob_get_clean();
preg_match_all('/<th scope="col">([^<]+)<\/th>/', $personal, $headers);
checkSales($headers[1] === ['User', ...array_values(UserSales::SALES)]);
checkSales(substr_count($personal, '<thead>') === 1 && str_contains($personal,'>Moyale</h3>') && str_contains($personal,'>Biashara Street</h4>') && str_contains($personal,'>Ana</th>'));
checkSales(!str_contains($personal,'>Ben<') && !str_contains($personal,'>Joe<') && !str_contains($personal,'>Online<'));
checkSales(str_contains($personal,'>820.50</td>') && str_contains($personal,'>Sub-Totals</th>'));
echo "Personal report template passed.\n";
