<?php
use App\Services\ParcelStops;
require __DIR__.'/../../app/Services/RouteStops.php';
require __DIR__.'/../../app/Services/ParcelStops.php';
$db=new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
if ($db->query('SHOW TABLES')->fetchAll()) throw new RuntimeException('Use an empty disposable database.');
$db->exec("CREATE TABLE offices (id INT,name VARCHAR(100),is_major INT);
    CREATE TEMPORARY TABLE buses (id INT);
    CREATE TEMPORARY TABLE routes (id INT,office_id INT,arrival_office_id INT,bus_id INT,origin TEXT,destination TEXT,departure_time TIME,price INT,is_active INT);
    CREATE TEMPORARY TABLE route_stops (route_id INT,office_id INT,pickup_point_id INT,price INT,pickup_price INT,stop_order INT);
    CREATE TEMPORARY TABLE pickup_points (id INT,name VARCHAR(100),town TEXT,is_active INT,route_id INT);
    CREATE TEMPORARY TABLE point_fares (pickup_point_id INT,first_office_id INT,second_office_id INT,position INT);
    INSERT INTO offices VALUES (1,'Nairobi',1),(2,'Moyale',1),(3,'Marsabit',0);
    INSERT INTO buses VALUES (1);
    INSERT INTO routes VALUES (1,1,2,1,'Nairobi','Moyale','19:00',3000,1),(2,2,1,1,'Moyale','Nairobi','19:00',3000,1);
    INSERT INTO pickup_points VALUES (1,'Isiolo','Isiolo',1,NULL),(2,'Marsabit','Marsabit',1,NULL),(3,'Hidden','',0,NULL),(4,'Local','',1,1);
    INSERT INTO route_stops VALUES (1,NULL,2,2500,NULL,1)");
$routes=ParcelStops::routes($db);
if (array_keys($routes[1]['stops'])!==['point_1','point_2','point_4'] ||
    array_keys($routes[2]['stops'])!==['point_2','point_1']) throw new RuntimeException('Incorrect point ordering or availability');
$leg=ParcelStops::segment($routes[1],'office_1','point_1');
if ($leg['end']['name']!=='Isiolo' || $leg['end']['office_id']!=2) throw new RuntimeException('Wrong collection point');
if (ParcelStops::segment($routes[1],'point_1','point_2')['end']['office_id']!=3) throw new RuntimeException('Missing branch');
foreach (['point_1','point_2','point_3','point_4'] as $end) {
    try {
        ParcelStops::segment($routes[2],'point_1',$end);
        throw new RuntimeException('Invalid parcel segment accepted');
    } catch (DomainException $expected) {}
}
echo "Parcel stops passed.\n";
