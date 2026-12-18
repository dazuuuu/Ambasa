<?php
use App\Core\View;
use App\Policies\Frontdesk;
use App\Services\TripSeats;
use App\Support\BusLayout;

require __DIR__.'/../../bootstrap/app.php';

function checkSeats(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

$db = new PDO(getenv('TEST_MYSQL_DSN'), getenv('TEST_MYSQL_USER'), getenv('TEST_MYSQL_PASSWORD'));
$db->exec("CREATE TEMPORARY TABLE buses (id INT PRIMARY KEY, total_seats INT, seat_layout TEXT);
    CREATE TEMPORARY TABLE trips (id INT PRIMARY KEY, bus_id INT, status TEXT, locked_seats TEXT, locked_seats_comment TEXT);
    CREATE TEMPORARY TABLE trip_passengers (trip_id INT, seat_number INT, payment_status TEXT);
    INSERT INTO buses VALUES (1,5,NULL);
    INSERT INTO trips VALUES (7,1,'scheduled','3',NULL),(8,1,'scheduled',NULL,NULL);
    INSERT INTO trip_passengers VALUES (7,1,'paid'),(7,2,'pending'),(7,4,'failed')");
$trip = $db->query('SELECT * FROM trips WHERE id=7')->fetch(PDO::FETCH_ASSOC) + [
    'origin'=>'Nairobi', 'destination'=>'Moyale', 'price'=>2500, 'travel_date'=>'2030-05-21',
    'departure_time'=>'19:00', 'bus_name'=>'Test coach', 'total_seats'=>5
];
$layout = BusLayout::decode(null,5);
$data = compact('trip','layout') + [
    'booked'=>[1], 'reserved'=>[2], 'locked'=>[3], 'lockedComment'=>null, 'passengers'=>[],
    'routeStops'=>[], 'mpesaEnabled'=>true, 'segment'=>['price'=>2500], 'error'=>null
];
$path = '/admin/bookings/trip/7/lock-seats';
foreach (['frontdesk','admin','manager','superadmin','public'] as $role) {
    $_SESSION['admin_account_type'] = $role;
    $page = match ($role) {
        'frontdesk'=>'frontdesk/trip', 'public'=>'public/booking/seats', default=>'admin/bookings/travel-list'
    };
    $html = View::render($page,$data,null);
    checkSeats((bool)preg_match('/<button[^>]*seatbus-staff[^>]*disabled[^>]*>/', $html), "$role staff seat disabled");
    checkSeats(substr_count($html,'class="seatbus"') === 1, "$role needs one seat map");
    checkSeats(str_contains($html,$path) === ($role !== 'public'), "$role lock controls");
    foreach (['booked','reserved','locked','open'] as $state) {
        checkSeats(str_contains($html,'seatbus-seat seatbus-'.$state), "$role missing $state");
    }
    if ($role === 'frontdesk') checkSeats(Frontdesk::allows($db,$path,1,1),'Front desk lock access');
}
$_SESSION['admin_account_type']='conductor';
checkSeats(!TripSeats::canLock() && !Frontdesk::allows($db,$path,1,1),'Conductor cannot lock');
$db->beginTransaction();
$version = TripSeats::version($trip);
foreach ([[0],[1],[2],[6],[4,4]] as $invalid) {
    checkSeats(!TripSeats::available($db,7,$invalid,$version),'Invalid lock');
}
checkSeats(TripSeats::available($db,7,[3,4],$version),'Add lock');
checkSeats(TripSeats::available($db,7,[],$version),'Unlock all');
checkSeats(!TripSeats::available($db,7,[3]) && TripSeats::available($db,8,[3]),'Locks belong to one departure');
checkSeats(TripSeats::available($db,7,[4,5]),'Open seats');
$db->exec("UPDATE trips SET locked_seats='3,4' WHERE id=7");
checkSeats(!TripSeats::available($db,7,[4]),'Stale booking');
checkSeats(!TripSeats::available($db,7,[],$version),'Stale lock edit');
$custom = json_encode(['seats'=>[['label'=>' STF ','vip'=>true],['label'=>'1A','col'=>1],['label'=>'stf','col'=>2]]]);
$db->prepare('UPDATE buses SET seat_layout=? WHERE id=1')->execute([$custom]);
$layout = BusLayout::decode($custom,3);
checkSeats(BusLayout::labels($layout)===[2=>'1A'],'Exclude custom staff from upgrades without renumbering');
checkSeats(!TripSeats::available($db,8,[1]) && !TripSeats::available($db,8,[2,3]),'Reject custom staff bookings');
checkSeats(TripSeats::available($db,8,[2]),'Passenger seat stays available');
$html=View::render('public/booking/seats',['layout'=>$layout]+$data,null);
checkSeats(substr_count($html,'title="Staff only"')===2 && !str_contains($html,'data-seat="1"'),'Custom staff disabled');
$db->rollBack();
echo "Trip seat tests passed.\n";
