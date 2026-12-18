<?php
// Registered before the admin screens only for front desk and conductor accounts.
use App\Core\Database;
use App\Core\View;
use App\Services\UserSales;
use App\Services\StaffRecords;

$personalSales = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $db = Database::connection();
    $seller = (int) $_SESSION['admin_id'];
    $from = (string) $request->input('from', date('Y-m-d'));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from,$to] as $date) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || date('Y-m-d', strtotime($date)) !== $date || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }
    $report = UserSales::report($db, $from, $to, $seller, 0, false, true);
    if ($request->path === '/admin/reports/daily.csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="my-sales-' . $from . '-' . $to . '.csv"');
        UserSales::csv($report, $request->input('view') === 'payments');
        exit;
    }
    $stmt = $db->prepare('SELECT sale_date, status FROM frontdesk_sales_confirmations WHERE staff_id=? AND sale_date=?');
    $stmt->execute([$seller,$from]);
    $dashboard = in_array($request->path,['/admin/dashboard','/admin/conductor'],true);
    $counts = [];
    if ($dashboard) {
        $countsQuery = $db->prepare("SELECT
            (SELECT COUNT(*) FROM parcels WHERE recorded_by=? AND created_at BETWEEN ? AND ?) sent,
            (SELECT COUNT(*) FROM parcels WHERE received_by=? AND received_at BETWEEN ? AND ?) received");
        $range = [$seller,$from.' 00:00:00',$to.' 23:59:59'];
        $countsQuery->execute([...$range,...$range]);
        $counts = $countsQuery->fetch();
    }
    return View::render($dashboard ? 'frontdesk/sales' : 'frontdesk/daily-sales', [
        'counts'=>$counts,'userSales'=>$report, 'payments'=>$request->input('view') === 'payments',
        'pageTitle'=>'My sales', 'activeNav'=>'sales', 'totals'=>$report['totals'],
        'from'=>$from, 'to'=>$to, 'confirmation'=>$stmt->fetchColumn(1),
    ], 'frontdesk');
};
foreach (['/admin/conductor','/admin/dashboard','/admin/reports','/admin/reports/daily.csv'] as $path) {
    $router->get($path, $personalSales);
}

$myTickets = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $search = trim((string) $request->input('q',''));
    $page = max(1,(int) $request->input('page',1));
    $stmt = Database::connection()->prepare("SELECT p.*, t.origin,t.destination,t.travel_date,t.status
        FROM trip_passengers p JOIN trips t ON t.id=p.trip_id
        WHERE created_by=? AND channel='office' AND payment_status!='failed'
          AND CONCAT_WS(' ',p.passenger_name,p.phone,p.receipt_number,p.pnr,t.origin,t.destination) LIKE ?
        ORDER BY p.id DESC LIMIT 51 OFFSET " . (int)(($page-1)*50));
    $stmt->execute([$_SESSION['admin_id'], '%'.$search.'%']);
    return View::render('frontdesk/tickets', [
        'pageTitle'=>'My tickets','activeNav'=>'tickets','passengers'=>$stmt->fetchAll(),
        'search'=>$search,'page'=>$page,
    ], 'frontdesk');
};
$router->get('/admin/travel-list', $myTickets);
$router->get('/admin/tickets', $myTickets);

$router->get('/admin/parcels', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $page = max(1,(int) $request->input('page',1));
    $mode = (string)$request->input('mode','all');
    if (!in_array($mode,['received','sent'],true)) $mode = 'all';
    $parcels = StaffRecords::parcels(Database::connection(),(int)$_SESSION['admin_id'],$mode,$page);
    return View::render('frontdesk/parcels', ['pageTitle'=>'My parcels','activeNav'=>'parcels',
        'parcels'=>$parcels,'mode'=>$mode,'page'=>$page], 'frontdesk');
});

$myExpenses = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $db = Database::connection();
    $user = (int)$_SESSION['admin_id'];
    $office = \App\Services\ExpenseLedger::office($db,$user);
    $today = \App\Services\ExpenseLedger::today();
    $error = null;
    $saved = !empty($_SESSION['expense_saved']);
    unset($_SESSION['expense_saved']);
    if ($request->isPost()) {
        if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
            http_response_code(419);
            exit('Session expired.');
        }
        $token = (string)($request->body['entry'] ?? '');
        if (!$office || ($_SESSION['expense_forms'][$token] ?? '') !== [$user,$office['id'],$today]) {
            $error = 'This form has expired or was already used. Check today’s entries before saving again.';
        } else {
            try {
                \App\Services\ExpenseLedger::record($db,$user,$request->body);
                unset($_SESSION['expense_forms'][$token]);
                $_SESSION['expense_saved'] = true;
                header('Location: /admin/my-expenses',true,303);
                exit;
            } catch (DomainException $problem) {
                $error = $problem->getMessage();
            }
        }
    }
    $entry = bin2hex(random_bytes(16));
    $_SESSION['expense_forms'][$entry] = [$user,$office['id'] ?? null,$today];
    $_SESSION['expense_forms'] = array_slice($_SESSION['expense_forms'],-12,null,true);
    $history = $request->input('history')==='1';
    $ledger = \App\Services\ExpenseLedger::records($db,(int)($office['id'] ?? -1),$user,$history?'1000-01-01':$today,$today);
    return View::render('frontdesk/expenses',compact('history','office','ledger','today','saved','error','entry')+[
        'old'=>$request->body,'pageTitle'=>'My expenses','activeNav'=>'expenses',
    ],'frontdesk');
};
$router->get('/admin/my-expenses',$myExpenses);
$router->post('/admin/my-expenses',$myExpenses);
