<?php
use App\Services\MainLocations;
require __DIR__.'/../../bootstrap/app.php';
$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
if ($db->query('SHOW TABLES')->fetchAll()) throw new RuntimeException('Use an empty disposable test database.');
function verifyLocation(bool $valid): void {
    if (!$valid) throw new RuntimeException('Location check failed');
}
$db->exec("CREATE TABLE offices (id INT PRIMARY KEY, name VARCHAR(100),main_location VARCHAR(100));
    INSERT INTO offices VALUES (1,'Central','Nairobi'),(2,'Central','Moyale'),(3,'East','Nairobi');
    CREATE TABLE expenses (office_id INT,approval_status TEXT,amount INT);
    CREATE TABLE trips (id INT,office_id INT);
    CREATE TABLE trip_passengers (id INT,trip_id INT,payment_status TEXT,channel TEXT,amount_paid INT);
    INSERT INTO trips VALUES (1,1),(2,2);
    INSERT INTO trip_passengers VALUES (1,1,'paid','office',100),(2,1,'paid','online',150),(3,2,'paid','online',200),(4,2,'failed','online',300)");
$db->exec(file_get_contents(__DIR__.'/../../database/migrations/042_main_locations.sql'));
verifyLocation(MainLocations::names($db)===['Moyale','Nairobi']);
MainLocations::create($db,'  New   Town ');
verifyLocation(MainLocations::selected($db,'New Town')==='New Town');
verifyLocation(MainLocations::selected($db,'Generic')==='');
foreach (['online','   ','NAIROBI',str_repeat('x',101)] as $invalid) {
    try {
        MainLocations::create($db,$invalid);
        throw new RuntimeException('Invalid location accepted');
    } catch (DomainException $expected) {}
}
try {
    $db->exec("INSERT INTO offices VALUES (4,'Bad','Unknown')");
    throw new RuntimeException('Foreign key missing');
} catch (PDOException $expected) { verifyLocation($expected->getCode()==='23000'); }
$db->exec("ALTER TABLE trip_passengers ADD created_by INT, ADD created_at DATETIME, ADD payment_method TEXT, ADD amount INT;
    CREATE TABLE retained_ticket_sales LIKE trip_passengers");
$report=MainLocations::officeReport($db,0);
verifyLocation(array_column($report,'main_location')===['Moyale','Nairobi','Nairobi','Online']);
verifyLocation(array_sum(array_column($report,'collected'))===450 && (int)$report[3]['collected']===350);
verifyLocation((int)MainLocations::officeReport($db,1)[1]['collected']===150);
$options=office_options($db->query('SELECT * FROM offices')->fetchAll(),1);
verifyLocation(substr_count($options,'<optgroup')===2 && str_contains($options,'value="1" selected'));
echo "Location migration, dropdown, office scope and channel totals passed.\n";
