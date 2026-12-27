<?php
// Run against a MySQL test server. All fixtures are connection-local tables.
require __DIR__.'/../../bootstrap/app.php';
restore_exception_handler();
restore_error_handler();

use App\AI\{Assistant,Context,Tools};
use App\Services\UserSales;

$db = new PDO(getenv('TEST_MYSQL_DSN'), getenv('TEST_MYSQL_USER'), getenv('TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
]);
function expectAI(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function deniedAI(callable $operation): void {
    try { $operation(); }
    catch (DomainException $expected) { return; }
    throw new RuntimeException('Unauthorized operation succeeded.');
}
$db->exec("
    CREATE TEMPORARY TABLE admin_users (id INT PRIMARY KEY,name VARCHAR(100),role VARCHAR(20),account_type VARCHAR(20),office_id INT,permissions TEXT,report_permissions TEXT,must_change_password INT DEFAULT 0,status VARCHAR(20) DEFAULT 'active');
    CREATE TEMPORARY TABLE offices (id INT PRIMARY KEY,name VARCHAR(100),main_location VARCHAR(100));
    CREATE TEMPORARY TABLE staff_members (id INT PRIMARY KEY,admin_user_id INT);
    CREATE TEMPORARY TABLE buses (id INT PRIMARY KEY,crew_staff_id INT,total_seats INT,seat_layout TEXT,name VARCHAR(100));
    CREATE TEMPORARY TABLE trips (id INT PRIMARY KEY,bus_id INT,office_id INT,origin VARCHAR(100),destination VARCHAR(100),travel_date DATE,departure_time TIME,status VARCHAR(20),locked_seats TEXT,locked_seats_comment TEXT,locked_seats_groups TEXT);
    CREATE TEMPORARY TABLE trip_passengers (id INT PRIMARY KEY,trip_id INT,seat_number INT,seat_label VARCHAR(20),passenger_name VARCHAR(100),pnr VARCHAR(30),receipt_number VARCHAR(30),payment_status VARCHAR(20),amount_paid DECIMAL(10,2),amount DECIMAL(10,2),payment_method VARCHAR(20),channel VARCHAR(20),created_by INT,created_at DATETIME,group_token VARCHAR(40),boarded INT DEFAULT 0,mpesa_mode VARCHAR(20),phone VARCHAR(20),pickup_point VARCHAR(100),dropoff_point VARCHAR(100),approved_by INT,approved_at DATETIME);
    CREATE TEMPORARY TABLE retained_ticket_sales (id INT,trip_id INT,created_by INT,created_at DATETIME,channel VARCHAR(20),payment_method VARCHAR(20),payment_status VARCHAR(20),amount DECIMAL(10,2),amount_paid DECIMAL(10,2),mpesa_mode VARCHAR(20));
    CREATE TEMPORARY TABLE parcels (id INT PRIMARY KEY,parcel_code VARCHAR(30),receipt_number VARCHAR(30),trip_id INT,origin_office_id INT,destination_office_id INT,origin VARCHAR(100),destination VARCHAR(100),recorded_by INT,received_by INT,payment_status VARCHAR(20),payment_method VARCHAR(20),amount_paid DECIMAL(10,2),status VARCHAR(20),created_at DATETIME,mpesa_mode VARCHAR(20));
    CREATE TEMPORARY TABLE extra_sales (seller_id INT,category VARCHAR(20),amount DECIMAL(10,2),method VARCHAR(20),created_at DATETIME);
    CREATE TEMPORARY TABLE seat_transfers (passenger_id INT,receipt_number VARCHAR(30),previous_name VARCHAR(150),new_name VARCHAR(150),transferred_by INT,from_trip_id INT,to_trip_id INT,created_at DATETIME DEFAULT CURRENT_TIMESTAMP);
    CREATE TEMPORARY TABLE expenses (id INT AUTO_INCREMENT PRIMARY KEY,office_id INT,category VARCHAR(100),description VARCHAR(255),amount DECIMAL(10,2),expense_date DATE,recorded_by INT,desk_expense INT,approval_status VARCHAR(20) DEFAULT 'pending',reviewed_by INT,reviewed_at DATETIME,review_note VARCHAR(255));
    CREATE TEMPORARY TABLE frontdesk_sales_confirmations (staff_id INT,office_id INT,sale_date DATE,status VARCHAR(30),ticket_sales DECIMAL(10,2),parcel_sales DECIMAL(10,2),grand_total DECIMAL(10,2),approved_expenses DECIMAL(10,2),net_collected DECIMAL(10,2),collected_by INT,collected_at DATETIME);
    CREATE TEMPORARY TABLE staff_report_totals (seller INT,kind VARCHAR(20),quantity INT,total DECIMAL(10,2),day DATE,office INT);
    CREATE TEMPORARY TABLE activity_logs (admin_id INT,admin_name VARCHAR(100),account_type VARCHAR(20),method VARCHAR(10),path VARCHAR(255),summary VARCHAR(255));
    INSERT INTO offices VALUES (1,'East','East'),(2,'West','West');
    INSERT INTO admin_users(id,name,role,account_type,office_id,permissions) VALUES (1,'Desk','admin','frontdesk',1,''),(2,'Other Desk','admin','frontdesk',2,''),(3,'Manager','admin','manager',1,'reports'),(4,'Super','superadmin','superadmin',NULL,''),(5,'Conductor','admin','conductor',1,''),(6,'Unassigned','admin','admin',NULL,'reports');
    INSERT INTO staff_members VALUES (1,5);
    INSERT INTO buses VALUES (1,1,8,NULL,'Bus A'),(2,NULL,8,NULL,'Bus B');
    INSERT INTO trips VALUES (1,1,1,'East','North',CURRENT_DATE,'19:00','scheduled','3',NULL,NULL),(2,2,2,'West','North',CURRENT_DATE,'19:00','scheduled',NULL,NULL,NULL);
    INSERT INTO trip_passengers (id,trip_id,seat_number,seat_label,passenger_name,pnr,receipt_number,payment_status,amount_paid,amount,payment_method,channel,created_by,created_at,group_token) VALUES
      (1,1,1,'1A','Fixture A','PNR1','TEST1','paid',1000,1000,'cash','office',1,NOW(),NULL),
      (2,2,1,'1A','Fixture B','PNR2','TEST2','paid',2000,2000,'cash','office',2,NOW(),NULL);
    INSERT INTO parcels VALUES (1,'PAR1','REC1',1,1,1,'East','North',1,NULL,'paid','cash',100,'in_transit',NOW(),NULL),
      (2,'PAR2','REC2',2,2,2,'West','North',2,NULL,'paid','cash',200,'in_transit',NOW(),NULL);
");
$today=$db->query('SELECT CURRENT_DATE')->fetchColumn();
$desk=Context::fromSession($db,['admin_id'=>1]);
$other=Context::fromSession($db,['admin_id'=>2]);
$manager=Context::fromSession($db,['admin_id'=>3]);
$super=Context::fromSession($db,['admin_id'=>4]);
$conductor=Context::fromSession($db,['admin_id'=>5]);
$unassigned=Context::fromSession($db,['admin_id'=>6]);
$deskTools=new Tools($db,$desk);
$managerTools=new Tools($db,$manager);
expectAI(count($deskTools->run('booking',['reference'=>'TEST1'])['bookings'])===1,'Own booking must be visible.');
expectAI($deskTools->run('booking',['reference'=>'TEST2'])['bookings']===[],'Other teller booking leaked.');
expectAI($deskTools->run('parcels',['reference'=>'PAR2'])['parcels']===[],'Other teller parcel leaked.');
expectAI((new Tools($db,$conductor))->run('booking',['reference'=>'TEST2'])['bookings']===[],'Other bus booking leaked.');
expectAI(count((new Tools($db,$super))->run('trips',['from'=>$today])['rows'])===2,'Superadmin company trips missing.');
expectAI((new Tools($db,$unassigned))->run('trips',['from'=>$today])['rows']===[],'Unassigned admin received trips.');
deniedAI(fn()=>$deskTools->run('manifest',['trip_id'=>2]));
deniedAI(fn()=>$deskTools->run('finance',[]));
deniedAI(fn()=>(new Tools($db,$other))->run('transfer_seat',['reference'=>'TEST1','seat'=>4]));
deniedAI(fn()=>Context::fromSession($db,['admin_id'=>1,'preview_original'=>['admin_id'=>4]]));
deniedAI(fn()=>Context::fromSession($db,['admin_id'=>1,'admin_otp_pending'=>true]));
$expected=UserSales::report($db,$today,$today,0,1)['totals']['sales'];
expectAI($managerTools->run('sales',['from'=>$today])['totals']['sales']===$expected,'Sales totals differ from existing report.');
$prepared=$deskTools->run('record_expense',['category'=>'Fuel','description'=>'Fixture only','amount'=>'50']);
expectAI($prepared['confirmation_required'] && (int)$db->query('SELECT COUNT(*) FROM expenses')->fetchColumn()===0,'Expense was written before confirmation.');
$deskTools->confirm($prepared);
expectAI((int)$db->query('SELECT COUNT(*) FROM expenses')->fetchColumn()===1,'Expense not written after confirmation.');
$review=$managerTools->run('review_expense',['expense_id'=>1,'decision'=>'approved']);
expectAI($db->query('SELECT approval_status FROM expenses')->fetchColumn()==='pending','Expense reviewed before confirmation.');
$managerTools->confirm($review);
expectAI($db->query('SELECT approval_status FROM expenses')->fetchColumn()==='approved','Expense review failed.');
$transfer=$deskTools->run('transfer_seat',['reference'=>'TEST1','seat'=>4]);
expectAI((int)$db->query('SELECT seat_number FROM trip_passengers WHERE id=1')->fetchColumn()===1,'Seat changed without confirmation.');
$deskTools->confirm($transfer);
expectAI((int)$db->query('SELECT seat_number FROM trip_passengers WHERE id=1')->fetchColumn()===4,'Seat transfer failed.');
deniedAI(fn()=>$deskTools->confirm($transfer));
$assistant=new Assistant($desk,$deskTools,['api_key'=>'']);
$answer=$assistant->reply('How do I book a passenger?',[]);
expectAI(str_contains($answer['answer'],'Choose a trip'),'Local operational guidance failed.');
$db->exec("INSERT INTO trip_passengers (id,trip_id,seat_number,passenger_name,receipt_number,payment_status,amount_paid,amount,payment_method,channel,created_at,group_token) VALUES (3,1,2,'Online fixture','ONLINE3','pending',0,400,'manual','online',NOW(),'GROUP3'),(4,2,2,'Other office','ONLINE4','pending',0,500,'manual','online',NOW(),'GROUP4')");
deniedAI(fn()=>$deskTools->run('review_payment',['reference'=>'ONLINE4','decision'=>'approved']));
deniedAI(fn()=>$deskTools->run('review_payment',['reference'=>'ONLINE3','decision'=>'approved']));
$approval=$managerTools->run('review_payment',['reference'=>'ONLINE3','decision'=>'approved']);
expectAI($db->query('SELECT payment_status FROM trip_passengers WHERE id=3')->fetchColumn()==='pending','Online payment approved before confirmation.');
$managerTools->confirm($approval);
expectAI($db->query('SELECT payment_status FROM trip_passengers WHERE id=3')->fetchColumn()==='paid','Online payment approval failed.');
deniedAI(fn()=>$managerTools->confirm($approval));
echo "Ambasa AI integration tests passed.\n";
// Verify the provider tool-call protocol using a deterministic test transport.
// A live provider smoke test requires a configured API credential.
$round=0;
$provider=new Assistant($manager,$managerTools,['api_key'=>'test-transport-only','model'=>'gpt-6.2-sol'],function(array $payload) use (&$round,$today) {
    $round++;
    expectAI($payload['model']==='gpt-6.2-sol' && $payload['store']===false,'Responses model or retention configuration incorrect.');
    expectAI(in_array('sales',array_column($payload['tools'],'name'),true),'Sales tool not offered to manager.');
    foreach ($payload['tools'] as $tool) expectAI($tool['strict']===true && $tool['parameters']['additionalProperties']===false,'Provider schema must be strict.');
    if ($round===1) {
        expectAI($payload['tool_choice']==='required','First response must use a verified function.');
        return ['status'=>'completed','output'=>[
            ['type'=>'reasoning','id'=>'rs_test','summary'=>[],'encrypted_content'=>'test-reasoning'],
            ['type'=>'function_call','id'=>'fc_test','call_id'=>'call_test','name'=>'sales','arguments'=>json_encode(['from'=>$today,'to'=>$today])]
        ]];
    }
    $last=end($payload['input']);
    expectAI($last['type']==='function_call_output' && $last['call_id']==='call_test','Tool output not returned to Responses API.');
    expectAI(in_array('reasoning',array_column($payload['input'],'type'),true),'Stateless reasoning item not carried forward.');
    $data=json_decode($last['output'],true);
    expectAI(isset($data['totals']['sales']),'Provider tool response lacks real sales.');
    return ['status'=>'completed','output'=>[['type'=>'message','role'=>'assistant','content'=>[['type'=>'output_text','text'=>'Invented sales of KES 999999']]]]];
});
$reply=$provider->reply('What are our sales today?',[]);
expectAI($round===2 && count($reply['sources'])===1 && $reply['sources'][0]['data']['totals']['sales']===$expected,'Responses tool-call flow failed.');
expectAI(!str_contains($reply['answer'],'999999'),'Unverified model number leaked into output.');
echo "Ambasa AI Responses API protocol test passed.\n";

// Navigation regression: exact instructions must use the correct existing
// workflow, even if the external model is configured or temporarily unavailable.
$mustNotCallProvider=new Assistant($manager,$managerTools,['api_key'=>'test','model'=>'test'],static function () {
    throw new RuntimeException('Known guidance must resolve before calling a provider.');
});
foreach (['how to collect daily collections money','Where do I collect daily cash?','How do I reconcile and collect staff sales?'] as $question) {
    $reply=$mustNotCallProvider->reply($question,[]);
    expectAI($reply['link']==='/admin/reports?tab=sales_collection' && str_contains($reply['answer'],'Collect payment'),'Daily collection was routed to the wrong screen.');
}
$handover=$assistant->reply('how to collect daily collections money',[]);
expectAI($handover['link']==='/admin/reports?tab=sales' && str_contains($handover['answer'],'Confirm daily handover'),'Frontdesk handover guidance incorrect.');
$conductorAssistant=new Assistant($conductor,new Tools($db,$conductor),['api_key'=>'']);
$denial=$conductorAssistant->reply('how to collect daily collections money',[]);
expectAI(!isset($denial['link']) && str_contains($denial['answer'],'office manager'),'Conductor was sent to unauthorized collection.');
$parcel=$assistant->reply('How do I collect a parcel?',[]);
expectAI($parcel['link']==='/admin/parcels','Parcel pickup selected wrong screen.');
$ambiguous=$assistant->reply('How do I collect?',[]);
expectAI(!isset($ambiguous['link']) && str_contains($ambiguous['answer'],'Do you mean'),'Ambiguous question should request clarification.');
$quantity=(new Assistant($manager,$managerTools,['api_key'=>'']))->reply('How many tickets have we sold today?',[]);
expectAI(($quantity['sources'][0]['tool'] ?? '')==='sales','Quantitative question incorrectly treated as navigation.');
echo "Ambasa AI navigation regression tests passed.\n";

$modelGuide=new Assistant($manager,$managerTools,['api_key'=>'test','model'=>'gpt-6.2-sol'],static function(array $payload) {
    expectAI(!in_array('collect_sales',array_column($payload['tools'],'name'),true),'Instruction-only request offered mutation.');
    return ['status'=>'completed','output'=>[['type'=>'function_call','id'=>'fc_guide','call_id'=>'guide_1','name'=>'verified_workflow','arguments'=>'{"operation":"daily collection"}']]];
});
$guide=$modelGuide->reply("Where is the screen to close a counter's shift?",[]);
expectAI($guide['link']==='/admin/reports?tab=sales_collection','Model-selected workflow did not use verified route.');
$badModel=new Assistant($desk,$deskTools,['api_key'=>'test','model'=>'gpt-6.2-sol'],static function(array $payload) {
    return ['status'=>'completed','output'=>[['type'=>'function_call','id'=>'fc_bad','call_id'=>'bad_1','name'=>'collect_sales','arguments'=>'{"seller_id":2,"from":"2026-12-23","amount":"100"}']]];
});
$bad=$badModel->reply('Collect the other teller money',[]);
expectAI(!isset($bad['pending']) && !isset($bad['link']),'Unauthorized model action was exposed.');
$collection=$managerTools->run('sales_collection',['from'=>$today]);
expectAI($collection['seller_count']===1 && $collection['rows'][0]['seller_id']===1,'Sales collection office scope incorrect.');
$net=$collection['rows'][0]['net_kes'];
$proposal=$managerTools->run('collect_sales',['seller_id'=>1,'from'=>$today]);
expectAI($proposal['confirmation_required'] && $proposal['arguments']['cents']===(int)round($net*100),'Collection amount is not calculated by the server.');
deniedAI(fn()=>$managerTools->run('collect_sales',['seller_id'=>1,'from'=>$today,'amount'=>'999999']));
deniedAI(fn()=>$managerTools->run('sales_collection',['from'=>$today,'seller_id'=>2]));
deniedAI(fn()=>$deskTools->run('sales_collection',['from'=>$today,'seller_id'=>2]));
$collectionReply=(new Assistant($manager,$managerTools,['api_key'=>'']))->reply('Show daily collections today',[]);
expectAI(($collectionReply['sources'][0]['tool'] ?? '')==='sales_collection' && str_contains($collectionReply['link'],'tab=sales_collection'),'Collection data should link to its actual screen.');
echo "Ambasa AI model navigation, verified amounts and scope tests passed.\n";

foreach (['trips','manifest','pending_approvals','staff_sales','finance','route_performance'] as $operation) {
    deniedAI(fn()=>$deskTools->run($operation,[]));
}
$personal=$deskTools->run('sales_collection',['from'=>$today]);
expectAI(array_column($personal['rows'],'seller_id')===[1],'Frontdesk collection contains another account.');
$management=$managerTools->run('sales',['from'=>$today]);
expectAI($management['staff_breakdown']!==[] && $management['staff_breakdown'][0]['office']==='East','Management sales breakdown is missing or out of scope.');
echo "Staff portal scope and management breakdown tests passed.\n";
