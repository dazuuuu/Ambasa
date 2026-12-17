<?php
use App\Services\ExpenseLedger;
require __DIR__.'/../../app/Services/ExpenseLedger.php';

function verifyExpense(bool $ok): void
{
    if (!$ok) throw new RuntimeException('Expense assertion failed');
}
$db = new PDO(getenv('TEST_MYSQL_DSN'),getenv('TEST_MYSQL_USER'),getenv('TEST_MYSQL_PASSWORD'));
$db->exec("CREATE TEMPORARY TABLE offices (id INT,name TEXT,main_location TEXT);
    CREATE TEMPORARY TABLE admin_users (id INT,office_id INT,name TEXT,status TEXT,account_type TEXT);
    CREATE TEMPORARY TABLE frontdesk_sales_confirmations (staff_id INT,sale_date DATE,status TEXT);
    CREATE TEMPORARY TABLE expenses (id INT AUTO_INCREMENT PRIMARY KEY,category TEXT,description TEXT,
        approval_status VARCHAR(12) DEFAULT 'pending',reviewed_by INT,reviewed_at DATETIME,review_note TEXT,desk_expense INT,
        amount DECIMAL(10,2),expense_date DATE,recorded_by INT,office_id INT);
    INSERT INTO offices VALUES (1,'Eastleigh','Nairobi'),(2,'Centre','Moyale');
    INSERT INTO admin_users VALUES (1,1,'A','active','frontdesk'),(2,2,'B','active','frontdesk'),
        (3,NULL,'C','active','frontdesk'),(4,1,'D','active','manager'),(5,1,'E','active','frontdesk');
    ALTER TABLE admin_users ADD role VARCHAR(20) DEFAULT 'admin'");
$data = ['category'=>'Stationery','description'=>'Printer rolls','amount'=>'120.25',
    'office_id'=>12,'recorded_by'=>9,'expense_date'=>'2001-12-20'];
foreach ([1,2,5] as $id) ExpenseLedger::record($db,$id,$data);
foreach ([[3,'1'],[4,'2'],[1,'0'],[1,'-1'],[1,'0.005'],[1,'2e3']] as [$user,$amount]) {
    try {
        ExpenseLedger::record($db,$user,['amount'=>$amount]+$data);
        throw new RuntimeException('Invalid expense saved');
    } catch (DomainException $expected) {}
}
$day = ExpenseLedger::today();
verifyExpense(ExpenseLedger::records($db,1,1,$day,$day)['total']==120.25);
verifyExpense(ExpenseLedger::records($db,1,0,$day,$day)['total']==240.50);
verifyExpense(ExpenseLedger::records($db,2,1,$day,$day)['total']==0);
verifyExpense(ExpenseLedger::records($db,0,0,$day,$day)['total']==360.75);
verifyExpense(ExpenseLedger::office($db,3)===null);
verifyExpense(ExpenseLedger::records($db,1,1,$day,$day)['desk'][1][1]['pending']===12025);
foreach ([[1,1,'approved'],[4,2,'approved'],[4,1,'rejected']] as [$actor,$id,$state]) {
    try {
        ExpenseLedger::review($db,$actor,$id,$day,$state,'');
        throw new RuntimeException('Invalid expense review succeeded');
    } catch (DomainException $expected) {}
}
ExpenseLedger::review($db,4,1,$day,'approved','');
ExpenseLedger::review($db,4,3,$day,'rejected','Duplicate');
try {
    ExpenseLedger::review($db,4,3,$day,'approved','');
    throw new RuntimeException('Decision overwritten');
} catch (DomainException $expected) {}
$ledger = ExpenseLedger::records($db,1,0,$day,$day);
verifyExpense($ledger['status']===['approved'=>12025,'pending'=>0,'rejected'=>12025]);
verifyExpense($ledger['reviewers'][4]==='D');
verifyExpense($ledger['desk'][1][5]['approved']===0);
echo "Expense validation, office scope, decisions and history passed.\n";
