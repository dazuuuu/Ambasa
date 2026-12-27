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
        // Only list offices that actually have trips recorded against them —
        // the full offices catalog includes entries nobody has ever scheduled
        // a bus from, which would just be dead options in this dropdown.
        $offices = $db->query(
            'SELECT DISTINCT o.id, o.name FROM trips t JOIN offices o ON o.id = t.office_id ORDER BY o.name'
        )->fetchAll();
        $officeId = (int) $request->input('office_id', (string) ($_SESSION['admin_office_id'] ?? 0));
        $date = (string) $request->input('date', '');
        $trips = $date && $officeId ? FrontdeskReport::manifestTrips($db, $officeId, $date) : [];
        $buses = $db->query('SELECT id, name, plate_number FROM buses ORDER BY name')->fetchAll();
        $driverStaff = $db->query("SELECT id, first_name, last_name FROM staff_members WHERE profession = 'driver' AND status = 'active' ORDER BY first_name")->fetchAll();
        $crewStaff = $db->query("SELECT id, first_name, last_name FROM staff_members WHERE status = 'active' ORDER BY first_name")->fetchAll();
        return View::render('frontdesk/manifest-trips', compact('date', 'trips', 'offices', 'officeId', 'buses', 'driverStaff', 'crewStaff') + [
            'pageTitle' => 'Daily Schedule', 'activeNav' => 'reports',
            'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Daily Schedule', 'url' => null]],
        ], 'admin');
    }
    // The filter bar's "Trip" dropdown submits here to resolve whichever
    // trip matches the chosen route+date, then redirects to its manifest —
    // the dropdown itself only ever lists routes, never trip ids directly.
    if ($desk && $request->path === '/admin/reports/manifest/find') {
        $routeId = (int) $request->input('route_id', 0);
        $date = (string) $request->input('date', date('Y-m-d'));
        $amt = $request->input('amt', '1') === '1' ? '1' : '0';
        $trip = $db->prepare('SELECT id FROM trips WHERE route_id = :route AND travel_date = :date LIMIT 1');
        $trip->execute(['route' => $routeId, 'date' => $date]);
        $tripId = $trip->fetchColumn();
        if (!$tripId) {
            $_SESSION['flash_error'] = 'No trip found for that route and date.';
            header('Location: /admin/reports/manifest-trips?date=' . urlencode($date));
            exit;
        }
        header('Location: /admin/reports/manifest/' . (int) $tripId . '?amt=' . $amt);
        exit;
    }
    if ($desk && preg_match('#^/admin/reports/manifest/(\d+)$#', $request->path, $m)) {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'passenger_manifest')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $tripId = (int) $m[1];
        $showAmt = $request->input('amt', '1') === '1';
        $merge = $request->input('merge', '0') === '1';
        $tripStmt = $db->prepare(
            "SELECT trips.*, offices.name AS office_name FROM trips LEFT JOIN offices ON offices.id = trips.office_id WHERE trips.id = :id"
        );
        $tripStmt->execute(['id' => $tripId]);
        $trip = $tripStmt->fetch() ?: null;
        if (!$trip) {
            http_response_code(404);
            exit('Trip not found.');
        }
        // Merge Manifest combines every trip sharing this one's route and
        // travel date into a single passenger list — normally there's only
        // one bus per route per day, but when a second bus is added for
        // extra capacity, this is how both show up as one manifest.
        if ($merge && $trip['route_id']) {
            $tripIds = $db->prepare('SELECT id FROM trips WHERE route_id = :route AND travel_date = :date');
            $tripIds->execute(['route' => $trip['route_id'], 'date' => $trip['travel_date']]);
            $tripIdList = $tripIds->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $tripIdList = [$tripId];
        }
        $placeholders = implode(',', array_fill(0, count($tripIdList), '?'));
        $stmt = $db->prepare(
            "SELECT trip_passengers.*, offices.name AS office_name, booked.name AS booked_by_name, bookedOffice.name AS booked_by_office_name
             FROM trip_passengers
             LEFT JOIN trips ON trips.id = trip_passengers.trip_id
             LEFT JOIN offices ON offices.id = trips.office_id
             LEFT JOIN admin_users booked ON booked.id = trip_passengers.created_by
             LEFT JOIN offices bookedOffice ON bookedOffice.id = booked.office_id
             WHERE trip_passengers.trip_id IN ($placeholders)
               AND (trip_passengers.payment_status != 'failed' OR trip_passengers.reset_backup IS NOT NULL)
             ORDER BY trip_passengers.seat_number ASC"
        );
        $stmt->execute($tripIdList);
        $rows = $stmt->fetchAll();
        $tripSummary = \App\Services\TripSummary::build($trip, $rows);
        $routes = $db->query("SELECT id, origin, destination FROM routes WHERE is_active = 1 ORDER BY origin, destination")->fetchAll();
        $buses = $db->query('SELECT id, name, plate_number FROM buses ORDER BY name')->fetchAll();
        $driverStaff = $db->query("SELECT id, first_name, last_name FROM staff_members WHERE profession = 'driver' AND status = 'active' ORDER BY first_name")->fetchAll();
        $crewStaff = $db->query("SELECT id, first_name, last_name FROM staff_members WHERE status = 'active' ORDER BY first_name")->fetchAll();
        // Reuses the same Travel List view admin already sees for a single
        // trip's manifest (same columns, same Print action) instead of a
        // separate frontdesk-only page — just pointed back at Daily Schedule
        // and with CSV/Reset/Undo-Reset left out (admin-only elsewhere).
        return View::render('admin/bookings/travel-list-search', [
            'q' => '', 'rows' => $rows, 'trip' => $trip, 'mode' => 'trip', 'from' => $trip['travel_date'], 'to' => $trip['travel_date'],
            'tripSummary' => $tripSummary, 'destinationBreakdown' => [],
            'backUrl' => '/admin/reports/manifest-trips?date=' . urlencode($trip['travel_date']) . '&office_id=' . (int) $trip['office_id'],
            'backLabel' => 'Back to Daily Schedule', 'showCsv' => false, 'readOnlyActions' => true, 'showAmt' => $showAmt,
            'isPassengerManifest' => true, 'routes' => $routes, 'merged' => $merge,
            'buses' => $buses, 'driverStaff' => $driverStaff, 'crewStaff' => $crewStaff,
            'pageTitle' => 'Passenger manifest', 'activeNav' => 'reports',
            'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Daily Schedule', 'url' => '/admin/reports/manifest-trips'], ['label' => 'Passenger manifest', 'url' => null]],
        ], 'admin');
    }
    if ($desk && $request->path === '/admin/reports/ticket-teller') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'ticket_teller_sales_report')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        // A frontdesk agent may only see their own sales here, never another
        // teller's — the staff picker and "All tellers" option are for
        // admin/manager accounts, not exposed on this frontdesk-only route.
        $staffId = $seller;
        $methods = array_values(array_intersect((array) $request->input('method', ['cash','mpesa','manual']), ['cash','mpesa','manual']));
        $staffList = $db->prepare('SELECT id, name FROM admin_users WHERE id = ?');
        $staffList->execute([$seller]);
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
        // Same report, same layout as the admin/superadmin side, but scoped
        // to just this agent's own parcels (sent or received) — not every
        // parcel the whole office handled, which mixed in every other
        // frontdesk account's work the moment two agents shared an office.
        $status = trim((string) $request->input('status', ''));
        $receivingOfficeId = (int) $request->input('receiving_office_id', 0) ?: null;
        $isBranch = $request->input('is_branch') === '1';
        $isHeadoffice = $request->input('is_headoffice') === '1';

        $where = ['DATE(parcels.created_at) BETWEEN :from AND :to', '(parcels.recorded_by = :agent_id OR parcels.received_by = :agent_id2)'];
        $params = ['from' => $from, 'to' => $to, 'agent_id' => $seller, 'agent_id2' => $seller];
        if ($status !== '') { $where[] = 'parcels.status = :status'; $params['status'] = $status; }
        if ($receivingOfficeId) { $where[] = 'parcels.destination_office_id = :receiving_office_id'; $params['receiving_office_id'] = $receivingOfficeId; }
        if ($isHeadoffice) { $where[] = 'do.is_major = 1'; }
        elseif ($isBranch) { $where[] = 'do.is_major = 0'; }

        $stmt = $db->prepare(
            "SELECT parcels.*, oo.name AS origin_office_name, do.name AS destination_office_name, recorder.name AS recorded_by_name
             FROM parcels
             LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
             LEFT JOIN offices do ON do.id = parcels.destination_office_id
             LEFT JOIN admin_users recorder ON recorder.id = parcels.recorded_by
             WHERE " . implode(' AND ', $where) . "
             ORDER BY parcels.created_at DESC"
        );
        $stmt->execute($params);
        $parcels = $stmt->fetchAll();

        return View::render('admin/reports-parcel-items', [
            'pageTitle' => 'Parcel Items Report', 'activeNav' => 'reports-parcel-items',
            'from' => $from, 'to' => $to,
            'status' => $status, 'receivingOfficeId' => $receivingOfficeId,
            'isProjects' => $request->input('is_projects') === '1',
            'isBranch' => $isBranch, 'isHeadoffice' => $isHeadoffice,
            'offices' => $db->query('SELECT id,name FROM offices ORDER BY name')->fetchAll(),
            'statuses' => $db->query('SELECT DISTINCT status FROM parcels WHERE status IS NOT NULL AND status <> \'\' ORDER BY status')->fetchAll(PDO::FETCH_COLUMN),
            'parcels' => $parcels,
            'totalAmount' => array_sum(array_column($parcels, 'amount_paid')),
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/parcels/dispatch' && $request->method === 'GET') {
        $pdo = $db;
        $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();
        // Default to this desk's own office — a frontdesk agent can only
        // physically load parcels onto a bus at the office they're standing
        // in, so showing every other office's pending parcels by default
        // was pure noise (and a mixing risk). The filter below still lets
        // them explicitly pick a different office if truly needed.
        $sendingOffice = (int) $request->input('sending_office', (string) ($_SESSION['admin_office_id'] ?? 0)) ?: null;
        $receivingOffice = (int) $request->input('receiving_office', 0) ?: null;
        $from = (string) $request->input('from', date('Y-m-d'));
        $to = (string) $request->input('to', date('Y-m-d'));
        $parcels = \App\Services\ParcelDispatch::pending($pdo, $sendingOffice, $receivingOffice, $from, $to);
        $trips = $pdo->query(
            "SELECT t.id, t.origin, t.destination, t.travel_date, b.name bus_name FROM trips t
             LEFT JOIN buses b ON b.id = t.bus_id
             WHERE t.travel_date >= CURDATE() AND t.status != 'cancelled'
             ORDER BY t.travel_date, t.departure_time"
        )->fetchAll();
        $buses = $pdo->query('SELECT id, name, plate_number FROM buses ORDER BY name')->fetchAll();
        return View::render('admin/parcels/dispatch', [
            'pageTitle' => 'Dispatch', 'activeNav' => 'parcels-dispatch',
            'parcels' => $parcels, 'from' => $from, 'to' => $to,
            'sendingOffice' => $sendingOffice, 'receivingOffice' => $receivingOffice,
            'offices' => $offices, 'trips' => $trips, 'buses' => $buses,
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
        // Default to this desk's own office — "Dispatched" by the office that
        // sent it, "Received"/"Collection" by the office that took it in —
        // rather than every office's activity mixed together. Still
        // explicitly overridable via the filters below.
        $ownOffice = (int) ($_SESSION['admin_office_id'] ?? 0);
        $sendingDefault = $request->path === '/admin/reports/parcel-dispatched' ? $ownOffice : 0;
        $receivingDefault = $request->path !== '/admin/reports/parcel-dispatched' ? $ownOffice : 0;
        $sendingOffice = (int) $request->input('sending_office', (string) $sendingDefault) ?: null;
        $receivingOffice = (int) $request->input('receiving_office', (string) $receivingDefault) ?: null;
        $parcelFrom = (string) $request->input('from', $request->input('date', date('Y-m-d')));
        $parcelTo = (string) $request->input('to', $request->input('date', date('Y-m-d')));
        foreach ([$parcelFrom, $parcelTo] as $parcelDate) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $parcelDate) || date('Y-m-d', strtotime($parcelDate)) !== $parcelDate) {
                http_response_code(422);
                exit('Choose a valid date range.');
            }
        }
        if ($parcelFrom > $parcelTo) { [$parcelFrom, $parcelTo] = [$parcelTo, $parcelFrom]; }
        $offices = $db->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();
        $rows = match ($request->path) {
            '/admin/reports/parcel-dispatched' => FrontdeskReport::parcelDispatched($db, $seller, $sendingOffice, $receivingOffice, $parcelFrom, $parcelTo),
            '/admin/reports/parcel-received' => FrontdeskReport::parcelReceived($db, $seller, $sendingOffice, $receivingOffice, $parcelFrom, $parcelTo),
            default => FrontdeskReport::parcelCollection($db, $seller, $sendingOffice, $receivingOffice, $parcelFrom, $parcelTo),
        };
        $view = match ($request->path) {
            '/admin/reports/parcel-dispatched' => 'frontdesk/parcel-dispatched',
            '/admin/reports/parcel-received' => 'frontdesk/parcel-received',
            default => 'frontdesk/parcel-collection',
        };
        return View::render($view, compact('rows', 'sendingOffice', 'receivingOffice', 'offices') + [
            'pageTitle' => 'Parcel report', 'activeNav' => 'reports',
            'from' => $parcelFrom, 'to' => $parcelTo,
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/parcel-counter-wise') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'parcel_counter_wise')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        // Default to this desk's own office counter, not every office's
        // mixed together — still explicitly switchable below.
        $officeId = (int) $request->input('office_id', (string) ($_SESSION['admin_office_id'] ?? 0));
        $method = (string) $request->input('method', '');
        $rows = FrontdeskReport::parcelCounterWise($db, $officeId, $from, $to, $method);
        $officeName = 'All offices';
        if ($officeId) {
            $officeNameStmt = $db->prepare('SELECT name FROM offices WHERE id = ?');
            $officeNameStmt->execute([$officeId]);
            $officeName = $officeNameStmt->fetchColumn() ?: 'All offices';
        }
        return View::render('frontdesk/parcel-counter-wise', compact('rows', 'from', 'to', 'method', 'officeId') + [
            'pageTitle' => 'Parcel Counter Wise', 'activeNav' => 'reports',
            'officeName' => $officeName,
            'offices' => $db->query('SELECT id, name FROM offices ORDER BY name')->fetchAll(),
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/parcel-agent-sales') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'parcel_agent_sales')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $deskOfficeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $agents = FrontdeskReport::frontdeskAgents($db, $deskOfficeId);
        $agentId = (int) $request->input('agent_id', $seller);
        // Never let a switched-to agent_id escape this desk's own office —
        // parcel sales must stay separated per office, never mixed.
        if (!in_array($agentId, array_column($agents, 'id'), true)) $agentId = $seller;
        $rows = FrontdeskReport::parcelAgentSales($db, $from, $to, $deskOfficeId, $agentId);
        return View::render('frontdesk/parcel-agent-sales', compact('rows', 'from', 'to', 'agents', 'agentId') + [
            'pageTitle' => 'Parcel Agent Sales', 'activeNav' => 'reports',
        ], 'frontdesk');
    }
    if ($desk && $request->path === '/admin/reports/my-sales') {
        if (!FrontdeskReport::allowed((string) ($_SESSION['admin_report_permissions'] ?? ''), 'my_sales')) {
            http_response_code(403);
            exit('You do not have access to this report.');
        }
        $rangeFrom = (string) $request->input('from', $request->input('date', date('Y-m-d')));
        $rangeTo = (string) $request->input('to', $request->input('date', date('Y-m-d')));
        foreach ([$rangeFrom, $rangeTo] as $rangeDate) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $rangeDate) || date('Y-m-d', strtotime($rangeDate)) !== $rangeDate) {
                http_response_code(422);
                exit('Choose a valid date range.');
            }
        }
        if ($rangeFrom > $rangeTo) { [$rangeFrom, $rangeTo] = [$rangeTo, $rangeFrom]; }
        $day = $rangeTo;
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
            header('Location: /admin/reports/my-sales?from=' . urlencode($rangeFrom) . '&to=' . urlencode($rangeTo));
            exit;
        }
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $summary = FrontdeskReport::mySalesSummaryRange($db, $seller, $rangeFrom, $rangeTo);
        $recipients = FrontdeskReport::cashForwardRecipients($db, $officeId);
        $myDayBookings = $db->prepare(
            "SELECT trip_passengers.id, trip_passengers.passenger_name, trip_passengers.seat_label,
                    trip_passengers.seat_number, trip_passengers.amount_paid, trip_passengers.payment_status,
                    COALESCE(NULLIF(trip_passengers.pickup_point,''),trips.origin) AS pickup_point,
                    COALESCE(NULLIF(trip_passengers.dropoff_point,''),trips.destination) AS dropoff_point,
                    trips.origin, trips.destination, trips.travel_date, buses.name AS bus_name
             FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id JOIN buses ON buses.id = trips.bus_id
             WHERE trip_passengers.created_by = :seller AND trip_passengers.channel = 'office'
               AND trip_passengers.payment_status != 'failed'
               AND DATE(trip_passengers.created_at) BETWEEN :from_date AND :to_date
             ORDER BY trips.travel_date DESC, trips.departure_time DESC"
        );
        $myDayBookings->execute(['seller' => $seller, 'from_date' => $rangeFrom, 'to_date' => $rangeTo]);
        return View::render('frontdesk/my-sales', compact('summary', 'recipients', 'day') + [
            'pageTitle' => 'My Sales', 'activeNav' => 'reports', 'myDayBookings' => $myDayBookings->fetchAll(),
            'from' => $rangeFrom, 'to' => $rangeTo,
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
    $breakdownStmt = $db->prepare(
        "SELECT trip_passengers.pickup_point, trip_passengers.dropoff_point, trip_passengers.amount_paid,
                trips.origin, trips.destination
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.created_by = :seller AND trip_passengers.payment_status != 'failed'
           AND trips.travel_date BETWEEN :from_date AND :to_date"
    );
    $breakdownStmt->execute(['seller' => $seller, 'from_date' => $from, 'to_date' => $to]);
    $destinationBreakdown = \App\Services\TripSummary::destinationBreakdown($breakdownStmt->fetchAll());
    if ($request->path === '/admin/reports/daily.csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="my-sales-' . $from . '-' . $to . '.csv"');
        UserSales::csv($report, $request->input('view') === 'payments');
        exit;
    }
    $stmt = $db->prepare('SELECT sale_date, status FROM frontdesk_sales_confirmations WHERE staff_id=? AND sale_date=?');
    $stmt->execute([$seller,$from]);
    if ($desk) {
        // The totals above answer "how much" — this is "which tickets": every
        // booking this agent made in range, so they can see and pull the
        // receipt for any one of them without leaving the page.
        $bookingStmt = $db->prepare(
            "SELECT trip_passengers.id, trip_passengers.passenger_name, trip_passengers.seat_label,
                    trip_passengers.seat_number, trip_passengers.amount_paid, trip_passengers.payment_status,
                    COALESCE(NULLIF(trip_passengers.pickup_point,''),trips.origin) AS pickup_point,
                    COALESCE(NULLIF(trip_passengers.dropoff_point,''),trips.destination) AS dropoff_point,
                    trips.origin, trips.destination, trips.travel_date, buses.name AS bus_name
             FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id JOIN buses ON buses.id = trips.bus_id
             WHERE trip_passengers.created_by = :seller AND trip_passengers.payment_status != 'failed'
               AND trips.travel_date BETWEEN :from_date AND :to_date
             ORDER BY trips.travel_date DESC, trips.departure_time DESC"
        );
        $bookingStmt->execute(['seller' => $seller, 'from_date' => $from, 'to_date' => $to]);
        return View::render('frontdesk/reports', compact('tab','from','to') + [
            'pageTitle'=>'Reports', 'activeNav'=>'reports', 'totals'=>$report['totals'],
            'confirmation'=>$stmt->fetchColumn(1), 'myBookings'=>$bookingStmt->fetchAll(),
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
        'destinationBreakdown'=>$destinationBreakdown,
        'from'=>$from, 'to'=>$to, 'confirmation'=>$stmt->fetchColumn(1),
    ], 'frontdesk');
};
foreach (['/admin/dashboard','/admin/reports','/admin/reports/daily.csv',
    '/admin/reports/menu','/admin/reports/manifest-trips','/admin/reports/ticket-teller',
    '/admin/reports/parcel-items','/admin/reports/parcel-dispatched','/admin/reports/parcel-received',
    '/admin/reports/parcel-collection','/admin/reports/parcel-counter-wise','/admin/reports/parcel-agent-sales',
    '/admin/reports/my-sales'] as $path) {
    $router->get($path, $personalSales);
}
$router->post('/admin/reports/my-sales', $personalSales);
$router->get('/admin/reports/manifest/{id}', $personalSales);

$myTickets = function ($request) use ($requireAdmin) {
    $requireAdmin();
    $search = trim((string) $request->input('q',''));
    $page = max(1,min(1000000,(int)$request->input('page',1)));
    $db = Database::connection();
    $travel = $request->path === '/admin/travel-list';
    $from = (string)$request->input('from',$request->input('date',date('Y-m-d')));
    $to = (string)$request->input('to',$request->input('date',date('Y-m-d')));
    $tripId = $travel ? max(0,(int)$request->input('trip_id',0)) : 0;
    $trips = [];
    $where = "p.created_by=? AND p.channel='office' AND p.payment_status!='failed'";
    $params = [$_SESSION['admin_id']];
    if ($travel) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$from) || date('Y-m-d',strtotime($from)) !== $from) {
            $from = date('Y-m-d');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$to) || date('Y-m-d',strtotime($to)) !== $to) {
            $to = date('Y-m-d');
        }
        if ($from > $to) { [$from,$to] = [$to,$from]; }
        $departures = $db->prepare('SELECT t.id,t.origin,t.destination,t.departure_time,b.name bus_name,t.travel_date
            FROM trips t JOIN buses b ON b.id=t.bus_id WHERE t.travel_date BETWEEN ? AND ? ORDER BY t.travel_date,t.departure_time,t.id');
        $departures->execute([$from,$to]);
        $trips = $departures->fetchAll();
        $where .= ' AND t.travel_date BETWEEN ? AND ?';
        $params[] = $from;
        $params[] = $to;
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
        'travel'=>$travel,'from'=>$from,'to'=>$to,'trips'=>$trips,'tripId'=>$tripId,
        'search'=>$search,'page'=>$page,
    ], 'frontdesk');
};
$router->get('/admin/travel-list', $myTickets);
$router->get('/admin/tickets', $myTickets);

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
