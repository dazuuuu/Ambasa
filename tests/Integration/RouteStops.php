<?php
use App\Services\RouteStops;

require __DIR__.'/../../app/Services/RouteStops.php';

$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->exec("CREATE TEMPORARY TABLE offices (id INT, name VARCHAR(100), is_major INT);
    CREATE TEMPORARY TABLE pickup_points (id INT, name VARCHAR(100), price INT, route_id INT, is_active INT);
    CREATE TEMPORARY TABLE route_stops (route_id INT,office_id INT,pickup_point_id INT,stop_name VARCHAR(100),stop_order INT,price INT,pickup_price DECIMAL(8,2));
    INSERT INTO offices VALUES (1,'Biashara',1),(2,'Nairobi',1),(3,'Isiolo',0),(4,'Chaka',0);
    INSERT INTO pickup_points VALUES (5,'Isiolo',0,NULL,1),(6,'Outbound only',200,1,1)");

function verifySegment(bool $valid): void
{
    if (!$valid) throw new RuntimeException('Route or fare mismatch');
}
function expectInvalid(callable $fn): void
{
    try {
        $fn();
    } catch (DomainException $error) {
        return;
    }
    throw new RuntimeException('Accepted an invalid route or stop');
}

verifySegment(RouteStops::endpoints($db,2,1) === ['Nairobi','Biashara']);
expectInvalid(fn()=>RouteStops::endpoints($db,1,1));
expectInvalid(fn()=>RouteStops::endpoints($db,1,3));
expectInvalid(fn()=>RouteStops::replace($db,2,['point:6'],[100]));
expectInvalid(fn()=>RouteStops::replace($db,2,['office:1'],[100]));
expectInvalid(fn()=>RouteStops::replace($db,2,['point:5'],[0]));
expectInvalid(fn()=>RouteStops::replace($db,2,['office:3','point:5'],[200,300]));
RouteStops::replace($db,1,['point:5','office:4'],[300,400],[750,'']);
verifySegment($db->query('SELECT pickup_price FROM route_stops WHERE route_id=1 AND stop_order=1')->fetchColumn()==750);
RouteStops::replace($db,2,['office:4','point:5'],[150,250]);
// MySQL temporary tables cannot be opened twice in the same query.
// Read the ordered stop records directly to exercise both directions.
$rows = $db->query('SELECT route_id,stop_name,price FROM route_stops ORDER BY route_id,stop_order')->fetchAll(PDO::FETCH_NUM);
verifySegment(array_column($rows,1) === ['Isiolo','Chaka','Chaka','Isiolo']);
verifySegment(array_map('intval',array_column($rows,2)) === [300,400,150,250]);
$route = ['office_id'=>2,'arrival_office_id'=>1,'origin'=>'Nairobi','destination'=>'Biashara','price'=>500];
$stops = ['office_4'=>['name'=>'Chaka','office_id'=>4,'price'=>150],
    'point_5'=>['name'=>'Isiolo','office_id'=>3,'price'=>250]];
verifySegment(RouteStops::segment($route,$stops,'direct','direct')['price'] === 500.0);
verifySegment(RouteStops::segment($route,$stops,'office_4','direct')['price'] === 150);
verifySegment(RouteStops::segment($route,$stops,'office_4','point_5')['price'] === 250);
expectInvalid(fn()=>RouteStops::segment($route,$stops,'point_5','office_4'));
expectInvalid(fn()=>RouteStops::segment($route,$stops,'point_5','point_5'));
expectInvalid(fn()=>RouteStops::segment($route,$stops,'direct','office_999'));
echo "Route and stop fare checks passed.\n";
