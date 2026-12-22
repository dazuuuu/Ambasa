<?php
use App\Core\View;
use App\Services\FrontdeskBooking;
use App\Support\BusLayout;

require __DIR__.'/../../bootstrap/app.php';
$_SESSION = ['admin_account_type'=>'frontdesk','admin_role'=>'admin','_csrf'=>'fixture'];
$trip = [
    'id'=>4, 'origin'=>'Nairobi', 'destination'=>'Moyale', 'status'=>'scheduled',
    'bus_id'=>1, 'bus_name'=>'Express', 'price'=>2000, 'office_name'=>'Central',
    'travel_date'=>date('Y-m-d'), 'departure_time'=>'18:00:00', 'total_seats'=>40,
    'seats_taken'=>3, 'locked_seats'=>'', 'locked_seats_comment'=>null,
];
function checkBookingPage(string $html, array $required, array $excluded): void
{
    foreach ($required as $part) {
        if (!str_contains($html,$part)) throw new RuntimeException("Missing $part");
    }
    foreach ($excluded as $part) {
        if (str_contains($html,$part)) throw new RuntimeException("Unexpected $part");
    }
}
$trip += ['office_id'=>1,'arrival_office_id'=>2,'route_id'=>1,'plate_number'=>'TEST 1','seat_layout'=>null,'occupied'=>'1,2,3'];
$returnTrip = ['id'=>5,'route_id'=>2,'office_id'=>2,'arrival_office_id'=>1,'origin'=>'Moyale','destination'=>'Nairobi'] + $trip;
$second = ['id'=>6,'bus_name'=>'Extra Coach','departure_time'=>'19:30:00','locked_seats'=>'4,5'] + $trip;
$departures = [$trip,$returnTrip,$second];
$points = [1=>['office_3'=>['name'=>'Isiolo','office_id'=>3,'key'=>'office_3','price'=>800,'pickup_price'=>1200]],2=>[]];
$schedule = FrontdeskBooking::choices($departures,$points,1,[],null);
$list = View::render('frontdesk/routes', [
    'schedule'=>$schedule, 'browseDate'=>date('Y-m-d'),
], null);
checkBookingPage($list, ['Ticket information', 'Pickup point','Drop off point','NAIROBI','MOYALE','ISIOLO','No schedules available'],
    ['id="seatMap"', 'Schedule Trip', 'Assign Bus', 'Delete']);
$onward = FrontdeskBooking::choices($departures,$points,3,['dropoff'=>'Moyale'],null);
if ($onward['runs'][4]['fare'] != 1200 || isset($onward['destinations']['nairobi'])) throw new RuntimeException('Wrong onward fare or direction');
$schedule = FrontdeskBooking::choices($departures,$points,1,[],$trip);
$shared = ['id="seatMap"', 'id="walkinForm"', '37 open'];
$data = [
    'trip'=>$trip, 'layout'=>BusLayout::decode(null,40), 'passengers'=>[],
    'booked'=>[1,2], 'reserved'=>[3], 'locked'=>[], 'routeStops'=>[], 'mpesaEnabled'=>false,
];
$desk = View::render('frontdesk/trip', ['schedule'=>$schedule,'routeStops'=>$points[1]]+$data, null);
checkBookingPage($desk, [...$shared, 'Extra Coach','07:30 PM','37 seats available','35 seats available','View Manifest','trip_id=4','trip_id=6',
    'Bus layout','Booking details','Payment details','deskReservation','Issue ticket & print'],
    ['trip_id=5','Travel Manifest', 'Check Out (Departed)', '/manifest.xlsx', 'My tickets on this trip']);
$_SESSION['admin_account_type'] = $_SESSION['admin_role'] = 'superadmin';
$admin = View::render('admin/bookings/travel-list', $data, null);
checkBookingPage($admin, [...$shared,'Travel Manifest','Check Out (Departed)'], ['Change trip']);
$home = App\Services\DashboardPreview::render('frontdesk');
checkBookingPage($home, ['/admin/bookings','/admin/parcels','/admin/my-expenses','/admin/reports','Make a booking','Passenger Manifest','Travel List','/admin/travel-list',
    'Parcel C.note Control','Loading Sheet','Dashboard','Ticketing','Settings','Parcel Collection Report'],
    ['admin-sidebar','adminSidebar','/admin/extra-sales','My sales','Record an extra sale']);
$luggage = View::render('admin/extra-sales', [
    'desk'=>true, 'error'=>null, 'old'=>[], 'records'=>[],
], null);
checkBookingPage($luggage, ['action="/admin/luggage"', 'name="category" value="luggage"'],
    ['Record an extra sale', 'New seat label', 'Sale type', '/admin/extra-sales']);
echo "Booking pages passed.\n";
