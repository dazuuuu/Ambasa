<?php
// Registered before the admin screens only for front desk and conductor accounts.
use App\Core\Database;
use App\Core\View;
use App\Services\UserSales;
use App\Services\FrontdeskReport;
use App\Services\StaffRecords;
use App\Support\SimpleXlsx;

$personalSales = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $desk = ($_SESSION['admin_account_type'] ?? '') === 'frontdesk';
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
    if ($desk && $request->path === '/admin/dashboard') {
        $totals = UserSales::report($db, $from, $to, $seller, 0, false, true)['totals'];
        $dates = [$from.' 00:00:00', $to.' 23:59:59'];

        $bookings = $db->prepare("SELECT COUNT(DISTINCT COALESCE(tp.group_token, tp.id)) FROM trip_passengers tp
            WHERE tp.created_by = ? AND tp.channel = 'office' AND tp.payment_status != 'failed'
              AND tp.created_at BETWEEN ? AND ?");
        $bookings->execute([$seller, ...$dates]);
        $totalBookings = (int) $bookings->fetchColumn();

        $routes = $db->prepare("SELECT CONCAT(t.origin,'-',t.destination) route, COUNT(*) bookings
            FROM trip_passengers tp JOIN trips t ON t.id = tp.trip_id
            WHERE tp.created_by = ? AND tp.channel = 'office' AND tp.payment_status != 'failed'
              AND tp.created_at BETWEEN ? AND ?
            GROUP BY route ORDER BY bookings DESC LIMIT 5");
        $routes->execute([$seller, ...$dates]);
        $topRoutes = $routes->fetchAll();
        $routeTotal = array_sum(array_column($topRoutes, 'bookings')) ?: 1;
        foreach ($topRoutes as &$row) {
            $row['pct'] = round($row['bookings'] * 100 / $routeTotal, 1);
        }
        unset($row);

        $officeName = $db->prepare('SELECT name FROM offices WHERE id = ?');
        $officeName->execute([(int) ($_SESSION['admin_office_id'] ?? 0)]);
        $branchName = $officeName->fetchColumn() ?: 'My branch';

        $todayExpenses = $db->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE recorded_by = ? AND expense_date = ?');
        $todayExpenses->execute([$seller, date('Y-m-d')]);
        $totalExpensesToday = (float) $todayExpenses->fetchColumn();

        return View::render('frontdesk/dashboard', compact('from','to','totals','totalBookings','topRoutes','branchName','totalExpensesToday') + [
            'activeNav'=>'dashboard', 'pageTitle'=>'Dashboard', 'adminName'=>$_SESSION['admin_name'],
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/manifest-trips') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'passenger_manifest')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $date = (string) $request->input('date', '');
        $trips = $date && $officeId ? FrontdeskReport::manifestTrips($db, $officeId, $date) : [];
        $officeNameStmt = $db->prepare('SELECT name FROM offices WHERE id = ?');
        $officeNameStmt->execute([$officeId]);
        $officeName = $officeNameStmt->fetchColumn() ?: 'Your office';
        return View::render('frontdesk/manifest-trips', compact('date', 'trips', 'officeName') + [
            'pageTitle' => 'Manifest Trips', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/ticket-teller') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'ticket_teller_sales_report')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $staffId = (int) $request->input('staff_id', 0);
        $methods = array_values(array_intersect((array) $request->input('method', ['cash','mpesa','manual']), ['cash','mpesa','manual']));
        $staffList = $db->prepare('SELECT id, name FROM admin_users WHERE office_id = ? ORDER BY name');
        $staffList->execute([$officeId]);
        $rows = FrontdeskReport::ticketTellerSales($db, $officeId, $from, $to, $staffId, $methods);
        return View::render('frontdesk/ticket-teller', compact('rows', 'from', 'to', 'staffId', 'methods') + [
            'staffList' => $staffList->fetchAll(), 'pageTitle' => 'Ticket Teller Sales', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/parcel-items') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'parcel_items_summary')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $officeId = (int) $request->input('office_id', 0);
        $status = (string) $request->input('status', '');
        $offices = $db->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();
        $rows = FrontdeskReport::parcelItems($db, $seller, $officeId, $from, $to, $status);
        return View::render('frontdesk/parcel-items', compact('rows', 'from', 'to', 'officeId', 'status', 'offices') + [
            'pageTitle' => 'Parcel Items Summary', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && in_array($request->path, ['/admin/reports/parcel-dispatched', '/admin/reports/parcel-received', '/admin/reports/parcel-collection'], true)) {
        $slugs = [
            '/admin/reports/parcel-dispatched' => 'parcels_dispatched_report',
            '/admin/reports/parcel-received' => 'parcels_received_report',
            '/admin/reports/parcel-collection' => 'parcels_collection_report',
        ];
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), $slugs[$request->path])) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $sendingOffice = (int) $request->input('sending_office', 0) ?: null;
        $receivingOffice = (int) $request->input('receiving_office', 0) ?: null;
        $date = (string) $request->input('date', date('Y-m-d'));
        $offices = $db->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();
        $rows = match ($request->path) {
            '/admin/reports/parcel-dispatched' => FrontdeskReport::parcelDispatched($db, $seller, $sendingOffice, $receivingOffice, $date),
            '/admin/reports/parcel-received' => FrontdeskReport::parcelReceived($db, $seller, $sendingOffice, $receivingOffice, $date),
            default => FrontdeskReport::parcelCollection($db, $seller, $sendingOffice, $receivingOffice, $date),
        };
        $view = match ($request->path) {
            '/admin/reports/parcel-dispatched' => 'frontdesk/parcel-dispatched',
            '/admin/reports/parcel-received' => 'frontdesk/parcel-received',
            default => 'frontdesk/parcel-collection',
        };
        return View::render($view, compact('rows', 'date', 'sendingOffice', 'receivingOffice', 'offices') + [
            'pageTitle' => 'Parcel report', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/parcel-counter-wise') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'parcel_counter_wise')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $rows = FrontdeskReport::parcelCounterWise($db, $officeId, $from, $to);
        return View::render('frontdesk/parcel-counter-wise', compact('rows', 'from', 'to') + [
            'pageTitle' => 'Parcel Counter Wise', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/my-sales') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'my_sales')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $day = (string) $request->input('date', date('Y-m-d'));
        if ($request->isPost()) {
            if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
                http_response_code(419);
                exit('Session expired, please try again.');
            }
            try {
                FrontdeskReport::recordCashForward($db, $seller, (int) $request->body['to_user'],
                    $day, (string) $request->body['amount'], (string) ($request->body['comment'] ?? ''));
            } catch (\DomainException $e) {
                http_response_code(422);
                exit($e->getMessage());
            }
            header('Location: /admin/reports/my-sales?date=' . urlencode($day));
            exit;
        }
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $summary = FrontdeskReport::mySalesSummary($db, $seller, $day);
        $recipients = FrontdeskReport::cashForwardRecipients($db, $officeId);
        return View::render('frontdesk/my-sales', compact('summary', 'recipients', 'day') + [
            'pageTitle' => 'My Sales', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/menu') {
        $reportPermissions = (string) ($_SESSION['admin_report_permissions'] ?? '');
        $tiles = [];
        foreach (FrontdeskReport::TILES as $slug => [$label, $url]) {
            if (!FrontdeskReport::allowed($reportPermissions, $slug)) continue;
            $tiles[] = ['slug' => $slug, 'label' => $label, 'url' => $url];
        }
        return View::render('frontdesk/reports-menu', compact('tiles') + [
            'pageTitle' => 'Reports', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    $tab = $request->input('tab','sales');
    if ($desk && is_string($tab) && isset(FrontdeskReport::TAB_SLUGS[$tab])
        && !FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), FrontdeskReport::TAB_SLUGS[$tab])) {
        http_response_code(403);
        exit('You do not have access to this report.');
    }
    if ($desk && is_string($tab) && isset(FrontdeskReport::DETAILS[$tab]) && $request->path === '/admin/reports') {
        $tripId = $tab === 'passengers' ? max(0,(int)$request->input('trip_id',0)) : 0;
        $rows = FrontdeskReport::details($db, $seller, $from, $to, $tab, $tripId);
        if ($request->input('export') === 'xlsx' && $rows) {
            $bytes = SimpleXlsx::build(FrontdeskReport::DETAILS[$tab], $_SESSION['admin_name']." · $from to $to",
                array_keys($rows[0]), array_map('array_values',$rows));
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header("Content-Disposition: attachment; filename=$tab-$from-$to.xlsx");
            echo $bytes;
            exit;
        }
        return View::render('frontdesk/report-detail', compact('tab','rows','from','to','tripId') + [
            'pageTitle'=>FrontdeskReport::DETAILS[$tab], 'activeNav'=>'reports',
        ], 'frontdesk');
    }
    if (!$desk || !is_string($tab) || !isset(FrontdeskReport::TABS[$tab])) $tab = 'sales';
    if ($tab !== 'sales') {
        $rows = FrontdeskReport::daily($db, $seller, $from, $to, $tab);
        if ($request->path === '/admin/reports/daily.csv') {
            header('Content-Type: text/csv');
            header("Content-Disposition: attachment; filename=my-$tab-$from-$to.csv");
            FrontdeskReport::csv($tab, $rows);
            exit;
        }
        return View::render('frontdesk/reports', compact('tab','rows','from','to') + [
            'pageTitle'=>'Reports', 'activeNav'=>'reports',
        ], 'frontdesk');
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
    if ($desk) {
        return View::render('frontdesk/reports', compact('tab','from','to') + [
            'pageTitle'=>'Reports', 'activeNav'=>'reports', 'totals'=>$report['totals'],
            'confirmation'=>$stmt->fetchColumn(1),
        ], 'frontdesk');
    }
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
foreach (['/admin/dashboard','/admin/reports','/admin/reports/daily.csv',
    '/admin/reports/menu','/admin/reports/manifest-trips','/admin/reports/ticket-teller',
    '/admin/reports/parcel-items','/admin/reports/parcel-dispatched','/admin/reports/parcel-received',
    '/admin/reports/parcel-collection','/admin/reports/parcel-counter-wise','/admin/reports/my-sales'] as $path) {
    $router->get($path, $personalSales);
}
$router->post('/admin/reports/my-sales', $personalSales);

$myTickets = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $search = trim((string) $request->input('q',''));
    $page = max(1,min(1000000,(int)$request->input('page',1)));
    $db = Database::connection();
    $travel = $request->path === '/admin/travel-list';
    $date = (string)$request->input('date',date('Y-m-d'));
    $tripId = $travel ? max(0,(int)$request->input('trip_id',0)) : 0;
    $trips = [];
    $where = "p.created_by=? AND p.channel='office' AND p.payment_status!='failed'";
    $params = [$_SESSION['admin_id']];
    if ($travel) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date) || date('Y-m-d',strtotime($date)) !== $date) {
            http_response_code(422);
            exit('Choose a valid travel date.');
        }
        $departures = $db->prepare('SELECT t.id,t.origin,t.destination,t.departure_time,b.name bus_name
            FROM trips t JOIN buses b ON b.id=t.bus_id WHERE t.travel_date=? ORDER BY t.departure_time,t.id');
        $departures->execute([$date]);
        $trips = $departures->fetchAll();
        $where .= ' AND t.travel_date=?';
        $params[] = $date;
        if ($tripId) {
            $where .= ' AND t.id=?';
            $params[] = $tripId;
        }
    }
    if ($search !== '') {
        $where .= " AND CONCAT_WS(' ',p.passenger_name,p.phone,p.receipt_number,p.pnr,t.origin,t.destination) LIKE ?";
        $params[] = '%'.$search.'%';
    }
    $order = $travel ? 't.departure_time,t.id,p.seat_number,p.id' : 'p.id DESC';
    $stmt = $db->prepare("SELECT p.*, t.origin,t.destination,t.travel_date,t.departure_time,t.status
        FROM trip_passengers p JOIN trips t ON t.id=p.trip_id
        WHERE $where ORDER BY $order LIMIT 51 OFFSET " . (($page-1)*50));
    $stmt->execute($params);
    return View::render('frontdesk/tickets', [
        'pageTitle'=>$travel ? 'Travel List' : 'Booking List','activeNav'=>'tickets','passengers'=>$stmt->fetchAll(),
        'travel'=>$travel,'date'=>$date,'trips'=>$trips,'tripId'=>$tripId,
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
    if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk'
        && !FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'submit_agent_expenses')) {
        http_response_code(403);
        exit('You do not have access to this report.');
    }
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
            $category = trim((string) ($request->body['expense_type'] ?? 'Other')) ?: 'Other';
            $items = array_values(array_filter((array) ($request->body['items'] ?? []),
                fn($row) => is_array($row) && trim((string)($row['description'] ?? '')) !== ''));
            if (!$items) {
                $error = 'Add at least one expense item.';
            } else {
                try {
                    foreach ($items as $row) {
                        \App\Services\ExpenseLedger::record($db, $user, [
                            'category' => $category, 'description' => $row['description'] ?? '', 'amount' => $row['amount'] ?? '',
                        ]);
                    }
                    unset($_SESSION['expense_forms'][$token]);
                    $_SESSION['expense_saved'] = true;
                    header('Location: /admin/my-expenses',true,303);
                    exit;
                } catch (DomainException $problem) {
                    $error = $problem->getMessage();
                }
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
