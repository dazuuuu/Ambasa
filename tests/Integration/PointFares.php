<?php
use App\Services\PointFares;
use App\Services\RouteStops;

require __DIR__.'/../../app/Services/PointFares.php';
require __DIR__.'/../../app/Services/RouteStops.php';

// Run in an empty disposable database so RouteStops can join offices twice.
$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
if ($db->query('SHOW TABLES')->fetchAll()) throw new RuntimeException('Use an empty test database.');
$db->exec("CREATE TABLE offices (id INT PRIMARY KEY,name VARCHAR(100),main_location VARCHAR(100),is_major INT);
    CREATE TABLE pickup_points (id INT UNSIGNED PRIMARY KEY,name VARCHAR(100),route_id INT,is_active INT,price INT);
    CREATE TABLE routes (id INT PRIMARY KEY,office_id INT,arrival_office_id INT,origin TEXT,destination TEXT,price INT,is_active INT,bus_id INT,departure_time TIME);
    CREATE TABLE buses (id INT PRIMARY KEY);
    CREATE TABLE route_stops (id INT AUTO_INCREMENT PRIMARY KEY,route_id INT,office_id INT,pickup_point_id INT UNSIGNED,stop_name TEXT,stop_order INT,price DECIMAL(8,2), UNIQUE(route_id,stop_order));
    INSERT INTO offices VALUES (3,'Eastleigh','Nairobi',1),(4,'Biashara','Moyale',1),(5,'Isiolo','Isiolo',0);
    INSERT INTO pickup_points VALUES (21,'Isiolo',NULL,1,0),(26,'Marsabit',NULL,1,0);
    INSERT INTO buses VALUES(1)");
$db->exec(file_get_contents(__DIR__.'/../../database/migrations/041_point_fares.sql'));
$db->exec(file_get_contents(__DIR__.'/../../database/migrations/044_onward_fares.sql'));
function checkFare(bool $ok): void {
    if (!$ok) throw new RuntimeException('Stop fare check failed');
}
$db->beginTransaction();
$rows = [21=>['first'=>'1200','second'=>'900','position'=>'2'],26=>['first'=>'1800','second'=>'500','position'=>'3']];
PointFares::save($db,3,4,$rows);
checkFare(RouteStops::endpoints($db,3,4)===['Nairobi','Moyale']);
$db->exec("INSERT INTO routes VALUES(1,3,4,'Nairobi','Moyale',2500,1,1,'17:00'),(2,4,3,'Moyale','Nairobi',2600,1,1,'18:00'),(3,3,4,'Nairobi','Moyale',2800,1,1,'19:00')");
foreach ([[1,3,4],[2,4,3],[3,3,4]] as [$id,$from,$to]) {
    RouteStops::replace($db,$id,[],[]);
    PointFares::sync($db,$id,$from,$to);
}
$routes=RouteStops::activeRoutes($db);
checkFare(array_keys($routes[1]['stops'])===['point_21','point_26']);
checkFare(array_keys($routes[2]['stops'])===['point_26','point_21']);
foreach ([1=>[1200,900],2=>[900,1200]] as $id=>[$out,$in]) {
    $route=$routes[$id];
    checkFare(RouteStops::segment($route,$route['stops'],'direct','point_21')['price']==$out);
    checkFare(RouteStops::segment($route,$route['stops'],'point_21','direct')['price']==$in);
    checkFare(RouteStops::segment($route,$route['stops'],'direct','direct')['price']==$route['price']);
}
$rows[21]['first']='1500';
$rows[21]['to_second']='1150';
$rows[21]['to_first']='850';
PointFares::save($db,3,4,$rows);
$updated=RouteStops::activeRoutes($db);
foreach ([1=>[1500,1150],2=>[900,850],3=>[1500,1150]] as $id=>[$out,$in]) {
    $route=$updated[$id];
    checkFare(RouteStops::segment($route,$route['stops'],'direct','point_21')['price']==$out);
    checkFare(RouteStops::segment($route,$route['stops'],'point_21','direct')['price']==$in);
    checkFare(RouteStops::segment($route,$route['stops'],'direct','direct')['price']==$route['price']);
}
unset($rows[21]['to_first'],$rows[21]['to_second']);
$rows[21]['first']='1350';
PointFares::save($db,3,4,$rows);
foreach ([1,3] as $id) {
    $stops=RouteStops::list($db,$id);
    checkFare(count($stops)===2 && $stops['point_21']['price']===1350.0 && $stops['point_21']['office_id']===5);
}
checkFare(RouteStops::list($db,2)['point_21']['pickup_price']===1350.0);
$db->exec('UPDATE pickup_points SET is_active=0 WHERE id=26');
$rows[21]['first']='';
PointFares::save($db,3,4,$rows);
checkFare(!RouteStops::list($db,1) && count(RouteStops::list($db,2))===1);
$db->rollBack();
echo "Directional fares, booking segments, multiple departures, clearing and hiding passed.\n";
