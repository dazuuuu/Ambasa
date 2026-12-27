<?php
use App\Services\TripSeats;

/**
 * Public site routes. Loaded by Application::loadRoutes() with $router
 * already in scope (see app/Core/Application.php).
 */

use App\Core\View;
use App\Services\Website;
use App\Services\RouteStops;
use App\Core\Database;
use App\Support\BusLayout;
use App\Support\SimplePdf;
use App\Services\Daraja;
use App\Services\Sms;
use App\Services\Email;

/** @var \App\Core\Router $router */

$destinations = fn () => require BASE_PATH . '/app/Data/destinations.php';

// Real scheduled segments, built from the routes admins actually configure —
// the full route (origin to final destination) plus each intermediate stop
// as its own bookable segment with its own fare, since one bus run is often
// sold as several distinct trips (e.g. Nairobi-Isiolo, Nairobi-Marsabit, and
// the full Nairobi-Moyale run all share the same physical bus).
$fetchPublicSegments = function (): array {
    $pdo = Database::connection();
    $segments = [];
    foreach (RouteStops::activeRoutes($pdo) as $route) {
        $starts = ['direct'=>$route['origin']] + array_column($route['stops'],'name','key');
        foreach ($starts as $pickup=>$from) {
            $ends = ['direct'=>$route['destination']];
            foreach ($route['stops'] as $key=>$stop) {
                if ($key === $pickup) $ends = ['direct'=>$route['destination']];
                else $ends[$key] = $stop['name'];
            }
            foreach ($ends as $drop=>$to) {
                $segment = RouteStops::segment($route,$route['stops'],$pickup,$drop);
                $segments[] = ['from'=>$from,'to'=>$to,'price'=>$segment['price'],'duration'=>'',
                    'route_id'=>$route['id'],'pickup'=>$pickup,'drop'=>$drop];
            }
        }
    }
    return $segments;
};

// An online booking reserves its seat the moment the passenger form is
// submitted, before M-Pesa confirms — if they never pay, that seat must not
// stay locked forever. Anything still "pending" 15+ minutes after it was
// created is abandoned: fail it so the seat frees up for someone else.
$expireStalePending = function (int $tripId): void {
    $pdo = Database::connection();
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :trip AND payment_status = 'pending' AND channel = 'online'
           AND payment_method != 'manual' AND created_at < NOW() - INTERVAL 15 MINUTE"
    )->execute(['trip' => $tripId]);

    // A manual-Paybill online booking waits on a human to approve it, so it
    // gets a much longer hold than the instant-M-Pesa 15 minutes — released
    // only if nobody approves or rejects it within 6 hours.
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :trip AND payment_status = 'pending' AND channel = 'online'
           AND payment_method = 'manual' AND created_at < NOW() - INTERVAL 6 HOUR"
    )->execute(['trip' => $tripId]);

    // Office-reserved seats not paid for by 3pm on travel day (buses depart
    // 7pm) are released too, so they show as free on the public site as well.
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :trip AND payment_status = 'pending' AND channel = 'office'
           AND CONCAT((SELECT travel_date FROM trips WHERE id = :trip), ' 15:00:00') <= NOW()"
    )->execute(['trip' => $tripId]);
};

$bookedSeats = function (int $tripId) use ($expireStalePending): array {
    $expireStalePending($tripId);

    $stmt = Database::connection()->prepare(
        'SELECT seat_number FROM trip_passengers WHERE trip_id = :trip AND payment_status = "paid"'
    );
    $stmt->execute(['trip' => $tripId]);

    return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
};

$reservedSeats = function (int $tripId): array {
    $stmt = Database::connection()->prepare(
        'SELECT seat_number FROM trip_passengers
         WHERE trip_id = :trip AND payment_status = "pending"'
    );
    $stmt->execute(['trip' => $tripId]);
    return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
};

$findTrip = function (int $id) {
    $stmt = Database::connection()->prepare(
        'SELECT trips.*, buses.name AS bus_name, buses.plate_number, buses.total_seats, buses.seat_layout
         FROM trips JOIN buses ON buses.id = trips.bus_id
         JOIN routes r ON r.id=trips.route_id AND r.is_active=1
         WHERE trips.id = :id AND trips.status="scheduled" AND trips.price>0
           AND trips.office_id=r.office_id AND trips.arrival_office_id=r.arrival_office_id'
    );
    $stmt->execute(['id' => $id]);

    return $stmt->fetch() ?: null;
};

// A single combined "Booking information" page — travel date, pickup, drop
// off and a schedule table (bus type / schedule / available seats) — the
// same shape staff see on their own New Booking screen, instead of a
// separate search step and a photo-card results step.
$bookingSchedule = function ($request) {
    $pdo = Database::connection();
    $date = trim((string) $request->input('date', date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) {
        $date = date('Y-m-d');
    }
    $query = [
        'pickup' => (string) $request->input('pickup', $request->input('from', '')),
        'dropoff' => (string) $request->input('dropoff', $request->input('to', '')),
    ];
    return [$date, \App\Services\FrontdeskBooking::schedule($pdo, $date, 0, $query, null, 'online')];
};

$router->get('/book', function ($request) use ($bookingSchedule) {
    [$date, $schedule] = $bookingSchedule($request);

    return View::render('public/booking/search', [
        'pageTitle' => 'Book a Seat — Ambasa Liner',
        'activePage' => 'book',
        'bookingEnabled' => online_booking_enabled(),
        'date' => $date,
        'schedule' => $schedule,
    ]);
});

$router->get('/book/results', function ($request) use ($bookingSchedule) {
    if (!online_booking_enabled()) {
        header('Location: /book');
        exit;
    }

    [$date, $schedule] = $bookingSchedule($request);

    return View::render('public/booking/search', [
        'pageTitle' => 'Book a Seat — Ambasa Liner',
        'activePage' => 'book',
        'bookingEnabled' => true,
        'date' => $date,
        'schedule' => $schedule,
    ]);
});

$router->get('/book/{trip}/seats', function ($request, $params) use ($findTrip, $bookedSeats, $reservedSeats) {
    if (!online_booking_enabled()) {
        header('Location: /book');
        exit;
    }

    $trip = $findTrip((int) $params['trip']);

    if (!$trip) {
        http_response_code(404);
        return View::render('errors/404', ['pageTitle' => 'Trip not found', 'activePage' => 'book']);
    }

    $layout = BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']);
    $fareDestinations = RouteStops::list(Database::connection(),(int)$trip['route_id']);
    $pickup = (string)$request->input('pickup_key','direct');
    $drop = (string)$request->input('fare_destination','direct');
    foreach ($fareDestinations as $key=>$item) {
        if ($request->input('stop_office') === $item['name']) $drop = $key;
    }
    try {
        $segment = RouteStops::segment($trip,$fareDestinations,$pickup,$drop);
    } catch (DomainException $error) {
        http_response_code(422);
        exit(e($error->getMessage()));
    }
    return View::render('public/booking/seats', [
        'pageTitle' => 'Select your seat — Ambasa Liner',
        'activePage' => 'book',
        'trip' => $trip,
        'layout' => $layout,
        'booked' => $bookedSeats((int) $trip['id']),
        'reserved' => $reservedSeats((int) $trip['id']),
        'locked' => array_values(array_filter(array_map('intval', explode(',', (string) $trip['locked_seats'])))),
        'error' => ($request->input('error') === 'seat_changed') ? 'Seat availability changed. Please choose your seats again.' : null,
        'pickup'=>$pickup, 'drop'=>$drop, 'segment'=>$segment,
        'fareDestinations' => $fareDestinations,
    ]);
});

$router->post('/book/{trip}/seats', function ($request, $params) use ($findTrip, $bookedSeats, $reservedSeats) {
    if (!online_booking_enabled()) {
        header('Location: /book');
        exit;
    }

    $trip = $findTrip((int) $params['trip']);
    if (!$trip) { http_response_code(404); exit('Trip not found.'); }
    $layout = $trip ? BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']) : ['rows' => 0, 'cols' => 0, 'seats' => []];
    $validSeatNumbers = array_keys(BusLayout::labels($layout));
    $seats = array_values(array_unique(array_map('intval', (array) $request->input('seats', []))));
    $booked = $bookedSeats((int) $trip['id']);
    $reserved = $reservedSeats((int) $trip['id']);
    $locked = $trip ? array_values(array_filter(array_map('intval', explode(',', (string) $trip['locked_seats'])))) : [];

    $fareDestinations = RouteStops::list(Database::connection(),(int)$trip['route_id']);
    $pickup = (string)$request->input('pickup_key','direct');
    $drop = (string)$request->input('fare_destination','direct');
    try {
        $segment = RouteStops::segment($trip,$fareDestinations,$pickup,$drop);
    } catch (DomainException $error) {
        http_response_code(422);
        exit(e($error->getMessage()));
    }

    $invalid = array_intersect($seats, array_merge($booked, $reserved, $locked));
    $unknown = array_diff($seats, $validSeatNumbers);

    if (!$trip || empty($seats) || !empty($invalid) || !empty($unknown)) {
        return View::render('public/booking/seats', [
            'pageTitle' => 'Select your seat — Ambasa Liner',
            'activePage' => 'book',
            'trip' => $trip,
            'layout' => $layout,
            'booked' => $booked,
            'reserved' => $reserved,
            'locked' => $locked,
            'error' => 'Please choose at least one available seat.',
            'pickup'=>$pickup, 'drop'=>$drop, 'segment'=>$segment, 'fareDestinations'=>$fareDestinations,
        ]);
    }

    $_SESSION['booking_selection'] = [
        'trip_id' => (int) $trip['id'],
        'seats' => $seats,
        'dropoff_office_id' => $drop === 'direct' ? null : $segment['end']['office_id'],
        'pickup' => $segment['start']['name'], 'dropoff' => $segment['end']['name'],
        'fare' => $segment['price'],
    ];

    header('Location: /book/' . $trip['id'] . '/passengers');
    exit;
});

$router->get('/book/{trip}/passengers', function ($request, $params) use ($findTrip) {
    $trip = $findTrip((int) $params['trip']);
    $selection = $_SESSION['booking_selection'] ?? null;
    $seatLabels = $trip ? BusLayout::labels(BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats'])) : [];

    if (!$trip || !$selection || $selection['trip_id'] !== (int) $trip['id']) {
        header('Location: /book/' . $params['trip'] . '/seats');
        exit;
    }

    return View::render('public/booking/passengers', [
        'pageTitle' => 'Passenger details — Ambasa Liner',
        'activePage' => 'book',
        'trip' => $trip,
        'seats' => $selection['seats'],
        'seatLabels' => $seatLabels,
        'selection' => $selection,
        'errors' => [],
        'old' => [],
    ]);
});

$router->post('/book/{trip}/passengers', function ($request, $params) use ($findTrip) {
    $trip = $findTrip((int) $params['trip']);
    $selection = $_SESSION['booking_selection'] ?? null;

    if (!$trip || !$selection || $selection['trip_id'] !== (int) $trip['id']) {
        header('Location: /book/' . $params['trip'] . '/seats');
        exit;
    }

    $seats = $selection['seats'];
    $seatLabels = BusLayout::labels(BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']));
    $firstNames = (array) $request->input('first_name', []);
    $middleNames = (array) $request->input('middle_name', []);
    $lastNames = (array) $request->input('last_name', []);
    $idNumbers = (array) $request->input('id_number', []);
    $genders = (array) $request->input('gender', []);
    $phones = (array) $request->input('phone', []);
    $pickupPoint = $selection['pickup'] ?? $trip['origin'];
    $dropoffPoint = $selection['dropoff'] ?? $trip['destination'];
    $hasParcel = (bool) $request->input('has_parcel');
    $parcelItems = (array) $request->input('parcel_item', []);
    $parcelQtys = (array) $request->input('parcel_qty', []);

    $fullNames = [];
    foreach ($seats as $i => $seat) {
        $fullNames[$i] = trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([
            trim((string) ($firstNames[$i] ?? '')),
            trim((string) ($middleNames[$i] ?? '')),
            trim((string) ($lastNames[$i] ?? '')),
        ]))));
    }

    $errors = [];
    $contactPhone = trim((string) ($phones[0] ?? ''));

    if ($pickupPoint === '') {
        $errors[] = 'Choose the pickup point.';
    }

    foreach ($seats as $i => $seat) {
        if (trim((string) ($firstNames[$i] ?? '')) === '') {
            $errors[] = 'Every passenger needs at least a first name.';
            break;
        }
    }
    if (!preg_match('/^0[17]\d{8}$/', $contactPhone)) {
        $errors[] = 'Enter a valid phone number for the first passenger (e.g. 07XXXXXXXX), used for payment.';
    }

    if ($errors) {
        return View::render('public/booking/passengers', [
            'pageTitle' => 'Passenger details — Ambasa Liner',
            'activePage' => 'book',
            'trip' => $trip,
            'seats' => $seats,
            'seatLabels' => $seatLabels,
            'errors' => $errors,
            'old' => [
                'first_name' => $firstNames, 'middle_name' => $middleNames, 'last_name' => $lastNames,
                'id_number' => $idNumbers, 'gender' => $genders, 'phone' => $phones, 'pickup_point' => $pickupPoint,
                'dropoff_point' => $dropoffPoint,
            ],
            'selection' => $selection,
        ]);
    }

    $groupToken = generate_group_token();
    $pdo = Database::connection();

    $pdo->beginTransaction();
    if (!TripSeats::available($pdo, (int)$trip['id'], $seats)) {
        $pdo->rollBack();
        unset($_SESSION['booking_selection']);
        header('Location: /book/' . (int)$trip['id'] . '/seats?error=seat_changed');
        exit;
    }
    // The parcel section is captured once for the whole group (not per
    // passenger); it's recorded on the first passenger row for the existing
    // admin travel-list display, and as line items for the office to price.
    $parcelNames = [];
    $parcelWeightTotal = 0.0;
    foreach ($parcelItems as $i => $itemName) {
        $itemName = trim((string) $itemName);
        if ($itemName === '') {
            continue;
        }
        $qty = isset($parcelQtys[$i]) && $parcelQtys[$i] !== '' ? (float) $parcelQtys[$i] : null;
        $parcelNames[] = $itemName;
        $parcelWeightTotal += $qty ?? 0;

        $pdo->prepare(
            'INSERT INTO booking_parcels (group_token, item_name, quantity_kg) VALUES (:token, :item, :qty)'
        )->execute(['token' => $groupToken, 'item' => $itemName, 'qty' => $qty]);
    }

    foreach ($seats as $i => $seat) {
        $stmt = $pdo->prepare(
            'INSERT INTO trip_passengers
                (trip_id, seat_number, seat_label, passenger_name, id_number, gender, phone,
                 has_parcel, parcel_description, parcel_weight_kg, parcel_count,
                 channel, payment_method, payment_status, amount, receipt_number, pnr, pickup_point, dropoff_point, group_token, drop_off_office_id)
             VALUES
                (:trip_id, :seat, :seat_label, :name, :id_number, :gender, :phone,
                 :has_parcel, :parcel_desc, :parcel_weight, :parcel_count,
                 "online", "pending", "pending", :amount, :receipt, :pnr, :pickup_point, :dropoff_point, :group_token, :dropoff_office_id)'
        );
        $stmt->execute([
            'dropoff_point' => $dropoffPoint,
            'trip_id' => $trip['id'],
            'seat' => $seat,
            'seat_label' => $seatLabels[$seat] ?? (string) $seat,
            'name' => $fullNames[$i],
            'id_number' => trim((string) ($idNumbers[$i] ?? '')) ?: null,
            'gender' => trim((string) ($genders[$i] ?? '')) ?: null,
            'phone' => trim((string) ($phones[$i] ?? $contactPhone)) ?: $contactPhone,
            'has_parcel' => ($i === 0 && $hasParcel && $parcelNames) ? 1 : 0,
            'parcel_desc' => ($i === 0 && $parcelNames) ? implode(', ', $parcelNames) : null,
            'parcel_weight' => ($i === 0 && $parcelNames && $parcelWeightTotal > 0) ? $parcelWeightTotal : null,
            'parcel_count' => ($i === 0 && $parcelNames) ? count($parcelNames) : null,
            'amount' => $selection['fare'] ?? $trip['price'],
            'receipt' => generate_receipt_number(),
            // PNR is a parcel tracking reference, not a ticket code — only a
            // passenger actually carrying a parcel with their seat gets one.
            'pnr' => ($i === 0 && $hasParcel && $parcelNames) ? generate_parcel_code((int) $trip['office_id']) : null,
            'pickup_point' => $pickupPoint,
            'group_token' => $groupToken,
            'dropoff_office_id' => $selection['dropoff_office_id'] ?? null,
        ]);
        \App\Services\PassengerProfiles::save($pdo,(int)$pdo->lastInsertId());
    }
    $pdo->commit();

    unset($_SESSION['booking_selection']);
    $_SESSION['booking_contact_phone'] = $contactPhone;

    header('Location: /book/pay/' . $groupToken);
    exit;
});

$router->get('/book/pay/{token}', function ($request, $params) {
    \App\Policies\Frontdesk::checkPublicTicket($params['token'], true);
    $pdo = Database::connection();
    \App\Services\OnlineApprovalReminder::sweep($pdo);
    $stmt = $pdo->prepare(
        'SELECT trip_passengers.*, COALESCE(trip_passengers.pickup_point,trips.origin) AS origin,
                COALESCE(trip_passengers.dropoff_point,trips.destination) AS destination, trips.travel_date, trips.departure_time,
                trips.route_id
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE group_token = :token'
    );
    $stmt->execute(['token' => $params['token']]);
    $passengers = $stmt->fetchAll();

    if (!$passengers) {
        http_response_code(404);
        return View::render('errors/404', ['pageTitle' => 'Booking not found', 'activePage' => 'book']);
    }

    if ($passengers[0]['payment_status'] === 'paid') {
        header('Location: /book/receipts/' . $params['token']);
        exit;
    }

    // The office's phone number(s) for this trip's route, so a customer who's
    // paid can call ahead and confirm instead of only waiting on approval.
    $routePhones = [];
    if ($passengers[0]['route_id']) {
        $phoneStmt = $pdo->prepare('SELECT phone, label FROM route_phones WHERE route_id = :id ORDER BY id ASC');
        $phoneStmt->execute(['id' => $passengers[0]['route_id']]);
        $routePhones = $phoneStmt->fetchAll();
    }

    return View::render('public/booking/pay', [
        'pageTitle' => 'Payment — Ambasa Liner',
        'activePage' => 'book',
        'passengers' => $passengers,
        'total' => array_sum(array_column($passengers, 'amount')),
        'token' => $params['token'],
        'phone' => $_SESSION['booking_contact_phone'] ?? '',
        'routePhones' => $routePhones,
        'paybill' => setting('online_paybill', ''),
        'awaitingApproval' => $passengers[0]['payment_method'] === 'manual',
        'error' => null,
    ]);
});

// Customer has paid the Paybill/account shown on the payment page and taps
// "I've paid" — the booking isn't confirmed yet, it just moves from the
// instant-M-Pesa track onto the office's approval queue (a human checks the
// Paybill actually received the money, then approves it).
$router->post('/book/pay/{token}/manual', function ($request, $params) {
    \App\Policies\Frontdesk::checkPublicTicket($params['token'], true);
    Database::connection()->prepare(
        "UPDATE trip_passengers SET payment_method = 'manual' WHERE group_token = :token AND payment_status = 'pending'"
    )->execute(['token' => $params['token']]);

    header('Location: /book/pay/' . $params['token']);
    exit;
});

$router->post('/book/pay/{token}/mpesa', function ($request, $params) {
    \App\Policies\Frontdesk::checkPublicTicket($params['token'], true);
    $phone = trim((string) $request->input('phone'));
    $pdo = Database::connection();

    $stmt = $pdo->prepare('SELECT * FROM trip_passengers WHERE group_token = :token');
    $stmt->execute(['token' => $params['token']]);
    $passengers = $stmt->fetchAll();

    $total = (int) round(array_sum(array_column($passengers, 'amount')));
    $msisdn = preg_replace('/^0/', '254', $phone);

    if (Daraja::isConfigured()) {
        $result = Daraja::stkPush($msisdn, $total, $params['token'], 'Ambasa Liner ticket');

        if ($result['ok']) {
            $pdo->prepare('UPDATE trip_passengers SET mpesa_checkout_id = :checkout WHERE group_token = :token')
                ->execute(['checkout' => $result['checkout_request_id'], 'token' => $params['token']]);
        }

        header('Content-Type: application/json');
        echo json_encode($result);
        exit;
    }

    // Daraja not configured yet — simulate the STK push so the flow can be demoed end-to-end.
    $checkoutId = 'SIM-' . $params['token'];
    $pdo->prepare('UPDATE trip_passengers SET mpesa_checkout_id = :checkout WHERE group_token = :token')
        ->execute(['checkout' => $checkoutId, 'token' => $params['token']]);
    $_SESSION['sim_mpesa'][$params['token']] = time();

    header('Content-Type: application/json');
    echo json_encode(['ok' => true, 'checkout_request_id' => $checkoutId, 'error' => null, 'simulated' => true]);
    exit;
});

$router->get('/book/pay/{token}/status', function ($request, $params) {
    \App\Policies\Frontdesk::checkPublicTicket($params['token'], true);
    $pdo = Database::connection();
    $token = $params['token'];
    $stmt = $pdo->prepare('SELECT payment_status FROM trip_passengers WHERE group_token = :token LIMIT 1');
    $stmt->execute(['token' => $token]);
    $status = $stmt->fetchColumn();

    // Simulated M-Pesa: auto-complete ~4 seconds after the prompt was "sent".
    if ($status === 'pending' && isset($_SESSION['sim_mpesa'][$token]) && (time() - $_SESSION['sim_mpesa'][$token]) >= 4) {
        $simReceipt = 'SIM' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $pdo->prepare(
            'UPDATE trip_passengers SET payment_status = "paid", payment_method = "mpesa", mpesa_receipt = :receipt, amount_paid = amount
             WHERE group_token = :token'
        )->execute(['receipt' => $simReceipt, 'token' => $token]);
        unset($_SESSION['sim_mpesa'][$token]);

        $stmt = $pdo->prepare(
            'SELECT trip_passengers.*, COALESCE(trip_passengers.pickup_point,trips.origin) AS origin,
                COALESCE(trip_passengers.dropoff_point,trips.destination) AS destination, trips.travel_date, trips.departure_time, buses.name AS bus_name
             FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
             JOIN buses ON buses.id = trips.bus_id
             WHERE group_token = :token'
        );
        $stmt->execute(['token' => $token]);
        $groupPassengers = $stmt->fetchAll();
        $contactPhone = $groupPassengers[0]['phone'] ?? null;
        if ($contactPhone) {
            foreach ($groupPassengers as $p) {
                Sms::sendTemplate('ticket_booked', $contactPhone, [
                    'name' => $p['passenger_name'],
                    'seat' => $p['seat_label'],
                    'origin' => $p['origin'],
                    'destination' => $p['destination'],
                    'pickup' => $p['pickup_point'] ?: $p['origin'],
                    'travel_date' => date('d M Y', strtotime($p['travel_date'])),
                    'departure_time' => date('H:i', strtotime($p['departure_time'])),
                    'pnr' => $p['pnr'],
                    'booking_id' => $p['id'],
                    'cost' => money($p['amount']),
                    'receipt' => $p['receipt_number'],
                    'bus' => $p['bus_name'],
                ]);
            }
        }

        $status = 'paid';
    }

    header('Content-Type: application/json');
    echo json_encode(['status' => $status ?: 'unknown']);
    exit;
});

$router->post('/book/mpesa/callback', function ($request) {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    $stkCallback = $data['Body']['stkCallback'] ?? null;

    if (!$stkCallback) {
        http_response_code(400);
        exit;
    }

    $checkoutId = $stkCallback['CheckoutRequestID'] ?? null;
    $resultCode = $stkCallback['ResultCode'] ?? 1;

    if ($checkoutId && $resultCode === 0) {
        $receiptNo = null;
        $paid = null;
        foreach (($stkCallback['CallbackMetadata']['Item'] ?? []) as $item) {
            if (($item['Name'] ?? '') === 'Amount') $paid = $item['Value'] ?? null;
            if (($item['Name'] ?? '') === 'MpesaReceiptNumber') {
                $receiptNo = $item['Value'];
            }
        }

        $pdo = Database::connection();
        if (is_string($checkoutId) && is_string($receiptNo) && $receiptNo!=='' && is_numeric($paid)) {
            // A single prompt covers all the parcel receipts in this booking.
            $charge = $pdo->prepare("SELECT SUM(cost) FROM parcels WHERE mpesa_checkout_id=? AND payment_method='mpesa'");
            $charge->execute([$checkoutId]);
            $expected = $charge->fetchColumn();
            if ($expected!==null && (float)$expected===(float)$paid) {
                $pdo->prepare("UPDATE parcels SET payment_status='paid',amount_paid=cost,mpesa_receipt=?
                    WHERE mpesa_checkout_id=? AND payment_method='mpesa' AND payment_status='pending'")
                    ->execute([$receiptNo,$checkoutId]);
            }
        }
        // Lock pending tickets until paid so callback retries cannot send duplicate texts.
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            'SELECT trip_passengers.*, COALESCE(trip_passengers.pickup_point,trips.origin) AS origin,
                COALESCE(trip_passengers.dropoff_point,trips.destination) AS destination, trips.travel_date, trips.departure_time, buses.name AS bus_name
             FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
             JOIN buses ON buses.id = trips.bus_id
             WHERE mpesa_checkout_id = :checkout AND payment_status = "pending" FOR UPDATE'
        );
        $stmt->execute(['checkout' => $checkoutId]);

        $groupPassengers = $stmt->fetchAll();
        if ($groupPassengers && is_string($receiptNo) && $receiptNo !== '' && is_numeric($paid)
            && (float)$paid === round(array_sum(array_column($groupPassengers, 'amount')))) {
            $pdo->prepare("UPDATE trip_passengers SET payment_status='paid', payment_method='mpesa',
                mpesa_receipt=?, amount_paid=amount WHERE mpesa_checkout_id=? AND payment_status='pending'")
                ->execute([$receiptNo, $checkoutId]);
            $pdo->commit();
            $contactPhone = $groupPassengers[0]['phone'] ?? null;
            foreach ($groupPassengers as $p) {
                $recipient = $p['channel'] === 'office' ? ($p['phone'] ?: $contactPhone) : $contactPhone;
                if (!$recipient) continue;
                Sms::sendTemplate('ticket_booked', $recipient, [
                    'name' => $p['passenger_name'],
                    'seat' => $p['seat_label'],
                    'origin' => $p['origin'],
                    'destination' => $p['destination'],
                    'pickup' => $p['pickup_point'] ?: $p['origin'],
                    'travel_date' => date('d M Y', strtotime($p['travel_date'])),
                    'departure_time' => date('H:i', strtotime($p['departure_time'])),
                    'pnr' => $p['pnr'],
                    'booking_id' => $p['id'],
                    'cost' => money($p['amount']),
                    'receipt' => $p['receipt_number'],
                    'bus' => $p['bus_name'],
                ]);
            }
        } else {
            $pdo->rollBack();
        }
    } elseif ($checkoutId) {
        Database::connection()->prepare('UPDATE trip_passengers SET payment_status = "failed" WHERE mpesa_checkout_id = :checkout AND payment_status = "pending"')
            ->execute(['checkout' => $checkoutId]);
    }

    header('Content-Type: application/json');
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
});

$router->get('/book/receipts/{token}', function ($request, $params) {
    \App\Policies\Frontdesk::checkPublicTicket($params['token'], true);
    $stmt = Database::connection()->prepare(
        "SELECT trip_passengers.*, COALESCE(trip_passengers.pickup_point,trips.origin) AS origin,
                COALESCE(trip_passengers.dropoff_point,trips.destination) AS destination, trips.travel_date, trips.departure_time,
                buses.name AS bus_name, buses.plate_number,
                TRIM(CONCAT(driver.first_name, ' ', COALESCE(driver.last_name, ''))) AS driver_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         JOIN buses ON buses.id = trips.bus_id
         LEFT JOIN staff_members driver ON driver.id = buses.driver_staff_id
         WHERE group_token = :token"
    );
    $stmt->execute(['token' => $params['token']]);
    $passengers = $stmt->fetchAll();

    if (!$passengers) {
        http_response_code(404);
        return View::render('errors/404', ['pageTitle' => 'Not found', 'activePage' => 'book']);
    }

    return View::render('public/booking/receipts-group', [
        'pageTitle' => 'Your tickets — Ambasa Liner',
        'activePage' => 'book',
        'passengers' => $passengers,
    ]);
});

$buildReceiptPdf = function (array $p): string {
    $pdf = new SimplePdf(320, 520);
    $paid = $p['payment_status'] === 'paid';
    $y = 480;

    $pdf->text(110, $y, 'AMBASA LINER', 14, true, [0.12, 0.44, 0.88]);
    $y -= 26;
    $pdf->text(30, $y, $p['passenger_name'], 13, true);
    $y -= 16;
    $pdf->text(30, $y, 'Receipt No. ' . $p['receipt_number'], 9, false, [0.33, 0.41, 0.49]);
    $y -= 14;
    $pdf->line(30, $y, 290, $y);
    $y -= 20;

    $rows = [
        ['Route', $p['origin'] . ' > ' . $p['destination']],
        ['Bus', $p['bus_name'] . (!empty($p['plate_number']) ? ' (' . $p['plate_number'] . ')' : '')],
        ['Driver', $p['driver_name'] ?: '-'],
        ['Travel date', date('d M Y', strtotime($p['travel_date']))],
        ['Departure', date('H:i', strtotime($p['departure_time']))],
        ['Seat', (string) ($p['seat_label'] ?? $p['seat_number'])],
        ['Fare', 'KES ' . number_format((float) $p['amount'], 0)],
    ];
    if (!empty($p['mpesa_receipt'])) {
        $rows[] = ['M-Pesa Ref', $p['mpesa_receipt']];
    }

    foreach ($rows as [$label, $value]) {
        $pdf->text(30, $y, $label, 9.5, false, [0.33, 0.41, 0.49]);
        $pdf->text(170, $y, $value, 9.5, true);
        $y -= 10;
        $pdf->line(30, $y, 290, $y, 0.4, [0.92, 0.93, 0.95]);
        $y -= 14;
    }

    $y -= 6;
    if ($paid) {
        $pdf->rect(115, $y - 6, 90, 20, [0.91, 0.97, 0.94]);
        $pdf->text(130, $y, 'PAID', 10, true, [0.08, 0.48, 0.33]);
    } else {
        $pdf->rect(100, $y - 6, 120, 20, [0.99, 0.95, 0.88]);
        $pdf->text(108, $y, 'PAY AT OFFICE', 10, true, [0.69, 0.42, 0.09]);
    }

    $y -= 36;
    $pdf->text(55, $y, 'Thank you for travelling with Ambasa Liner. Safe journey!', 8.5, false, [0.33, 0.41, 0.49]);

    return $pdf->output();
};

$router->get('/book/receipt/{receipt}', function ($request, $params) use ($buildReceiptPdf) {
    \App\Policies\Frontdesk::checkPublicTicket($params['receipt'], false);
    $stmt = Database::connection()->prepare(
        "SELECT trip_passengers.*, COALESCE(trip_passengers.pickup_point,trips.origin) AS origin,
                COALESCE(trip_passengers.dropoff_point,trips.destination) AS destination, trips.travel_date, trips.departure_time,
                buses.name AS bus_name, buses.plate_number,
                TRIM(CONCAT(driver.first_name, ' ', COALESCE(driver.last_name, ''))) AS driver_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         JOIN buses ON buses.id = trips.bus_id
         LEFT JOIN staff_members driver ON driver.id = buses.driver_staff_id
         WHERE receipt_number = :receipt"
    );
    $stmt->execute(['receipt' => $params['receipt']]);
    $passenger = $stmt->fetch();

    if (!$passenger) {
        http_response_code(404);
        exit('Receipt not found.');
    }

    if ($request->input('download') === 'pdf') {
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="receipt-' . $passenger['receipt_number'] . '.pdf"');
        echo $buildReceiptPdf($passenger);
        exit;
    }

    echo View::render('public/booking/receipt', ['p' => $passenger], null);
    exit;
});

$router->get('/', function () use ($destinations,$fetchPublicSegments) {
    $all = $destinations();

    return View::render('public/home', [
        'pageTitle' => 'Ambasa Liner — Passenger Transport',
        'activePage' => 'home',
        'hero' => Website::find('home', 1),
        'segments' => $fetchPublicSegments(),
        'services' => Website::entries('services', true, 3),
        'blog' => Website::entries('blog', true, 3),
        'metaDescription' => 'Ambasa Liner — daily long-distance bus travel between Nairobi, Isiolo, Marsabit and Moyale. Compare routes, pick a seat and book online in minutes.',
        'popularDestinations' => array_slice($all, 0, 3),
    ]);
});

$router->get('/destinations', function ($request) use ($bookingSchedule) {
    if (!online_booking_enabled()) {
        return View::render('public/booking/search', [
            'pageTitle' => 'Destinations — Ambasa Liner',
            'activePage' => 'destinations',
            'bookingEnabled' => false,
            'date' => date('Y-m-d'),
            'schedule' => ['pickups' => [], 'pickup' => '', 'destinations' => [], 'dropoff' => '', 'runs' => []],
        ]);
    }

    [$date, $schedule] = $bookingSchedule($request);

    return View::render('public/booking/search', [
        'pageTitle' => 'Destinations — Ambasa Liner',
        'activePage' => 'destinations',
        'metaDescription' => 'See every route and stop Ambasa Liner serves — Nairobi, Isiolo, Marsabit, Moyale and every stage between — with fares for each.',
        'bookingEnabled' => true,
        'date' => $date,
        'schedule' => $schedule,
    ]);
});

$router->get('/destinations/{slug}', function ($request, $params) use ($destinations) {
    $match = null;

    foreach ($destinations() as $item) {
        if ($item['slug'] === $params['slug']) {
            $match = $item;
            break;
        }
    }

    if ($match === null) {
        http_response_code(404);

        return View::render('errors/404', [
            'pageTitle' => 'Route not found — Ambasa Liner',
            'activePage' => 'destinations',
        ]);
    }

    return View::render('public/destinations/show', [
        'pageTitle' => $match['from'] . ' to ' . $match['to'] . ' — Ambasa Liner',
        'activePage' => 'destinations',
        'metaDescription' => 'Book a seat from ' . $match['from'] . ' to ' . $match['to'] . ' with Ambasa Liner — daily departures, fares and schedule.',
        'destination' => $match,
    ]);
});

$router->get('/pricing', function () use ($fetchPublicSegments) {
    return View::render('public/pricing', [
        'pageTitle' => 'Pricing — Ambasa Liner',
        'activePage' => 'pricing',
        'metaDescription' => 'Ambasa Liner fares for every route and stop — Nairobi, Isiolo, Marsabit, Moyale and the stages between.',
        'destinations' => $fetchPublicSegments(),
    ]);
});

$router->get('/about', function () {
    return View::render('public/about', [
        'pageTitle' => 'About — Ambasa Liner',
        'activePage' => 'about',
        'metaDescription' => 'About Ambasa Liner — a Kenyan long-distance coach operator serving the Nairobi–Isiolo–Marsabit–Moyale corridor.',
    ]);
});

$router->get('/contact', function () {
    return View::render('public/contact', [
        'pageTitle' => 'Contact — Ambasa Liner',
        'activePage' => 'contact',
        'status' => null,
        'old' => [],
    ]);
});

$router->post('/contact', function ($request) {
    $values = [
        'name' => trim((string) $request->input('name')),
        'phone' => trim((string) $request->input('phone')),
        'subject' => trim((string) $request->input('subject')),
        'message' => trim((string) $request->input('message')),
    ];

    $isValid = $values['name'] !== ''
        && $values['message'] !== ''
        && preg_match('/^0[17]\d{8}$/', $values['phone']);

    if ($isValid) {
        $notifyPhone = setting('contact_notify_phone', '');
        if ($notifyPhone !== '') {
            $subjectLine = $values['subject'] !== '' ? $values['subject'] : 'No subject';
            Sms::send($notifyPhone, "Ambasa Liner — new website message from {$values['name']} ({$values['phone']}). Subject: {$subjectLine}. Message: {$values['message']}");
        }

        Sms::send($values['phone'], "Ambasa Liner: Thanks {$values['name']}, your message has been received. We'll contact you shortly.");
    }

    return View::render('public/contact', [
        'pageTitle' => 'Contact — Ambasa Liner',
        'activePage' => 'contact',
        'status' => $isValid ? 'success' : 'error',
        'old' => $values,
    ]);
});

// --- Public Parcels: Send a Parcel (pre-request), Receive a Parcel (track by
// code), Launch a Complaint. Both the complaint and the send-request go to
// the same office inbox — the superadmin plus that office's own Manager and
// full-Admin accounts. Frontdesk accounts and drivers never receive these:
// drivers aren't office-linked at all, and Frontdesk doesn't need to be. ---

$notifyOfficeInbox = function (?int $officeId, string $subject, string $body): void {
    $pdo = Database::connection();
    $conditions = ["role = 'superadmin'"];
    $params = [];

    if ($officeId) {
        $conditions[] = "(role = 'admin' AND office_id = :office_id AND FIND_IN_SET('customers', permissions))";
        $params['office_id'] = $officeId;
    }

    $stmt = $pdo->prepare('SELECT email FROM admin_users WHERE status = "active" AND (' . implode(' OR ', $conditions) . ')');
    $stmt->execute($params);

    foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $email) {
        Email::send($email, $subject, $body);
    }
};

$router->get('/parcels', function () {
    return View::render('public/parcels/index', [
        'pageTitle' => 'Parcels — Ambasa Liner',
        'activePage' => 'parcels',
    ]);
});

$router->get('/parcels/send', function () {
    $offices = Database::connection()->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll();

    return View::render('public/parcels/send', [
        'pageTitle' => 'Send a Parcel — Ambasa Liner',
        'activePage' => 'parcels',
        'offices' => $offices,
        'errors' => [],
        'old' => [],
        'sent' => false,
    ]);
});

$router->post('/parcels/send', function ($request) use ($notifyOfficeInbox) {
    $pdo = Database::connection();
    $officeId = (int) $request->input('office_id', 0) ?: null;
    $values = [
        'name' => trim((string) $request->input('name')),
        'phone' => trim((string) $request->input('phone')),
        'recipient_name' => trim((string) $request->input('recipient_name')),
        'recipient_phone' => trim((string) $request->input('recipient_phone')),
        'item' => trim((string) $request->input('item')),
        'destination' => trim((string) $request->input('destination')),
        'preferred_date' => trim((string) $request->input('preferred_date')),
    ];

    $errors = [];
    if ($values['name'] === '' || !preg_match('/^0[17]\d{8}$/', $values['phone'])) {
        $errors[] = 'Your name and a valid phone number (07XXXXXXXX) are required.';
    }
    if ($values['recipient_name'] === '' || $values['recipient_phone'] === '') {
        $errors[] = "The recipient's name and phone are required.";
    }
    if ($values['item'] === '' || $values['destination'] === '') {
        $errors[] = 'Describe the parcel and choose where it is going.';
    }
    if (!$officeId) {
        $errors[] = 'Choose the office you will drop the parcel off at.';
    }

    if ($errors) {
        $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll();

        return View::render('public/parcels/send', [
            'pageTitle' => 'Send a Parcel — Ambasa Liner',
            'activePage' => 'parcels',
            'offices' => $offices,
            'errors' => $errors,
            'old' => $values,
            'sent' => false,
        ]);
    }

    $message = "From: {$values['name']} ({$values['phone']})\n"
        . "To: {$values['recipient_name']} ({$values['recipient_phone']})\n"
        . "Item: {$values['item']}\n"
        . "Destination: {$values['destination']}\n"
        . 'Preferred drop-off date: ' . ($values['preferred_date'] ?: 'Not specified');

    $pdo->prepare(
        'INSERT INTO complaints (kind, office_id, customer_name, customer_phone, subject, message)
         VALUES ("send_request", :office_id, :name, :phone, "New parcel send request", :message)'
    )->execute([
        'office_id' => $officeId, 'name' => $values['name'], 'phone' => $values['phone'], 'message' => $message,
    ]);

    $notifyOfficeInbox($officeId, 'New parcel send request', $message);

    return View::render('public/parcels/send', [
        'pageTitle' => 'Send a Parcel — Ambasa Liner',
        'activePage' => 'parcels',
        'offices' => $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll(),
        'errors' => [],
        'old' => [],
        'sent' => true,
    ]);
});

$router->get('/parcels/track', function () {
    return View::render('public/parcels/track', [
        'pageTitle' => 'Receive a Parcel — Ambasa Liner',
        'activePage' => 'parcels',
        'parcel' => null,
        'searched' => false,
    ]);
});

$router->post('/parcels/track', function ($request) {
    $code = trim((string) $request->input('parcel_code'));
    $phone = trim((string) $request->input('phone'));

    $stmt = Database::connection()->prepare(
        'SELECT * FROM parcels WHERE parcel_code = :code AND (recipient_phone = :phone OR sender_phone = :phone)'
    );
    $stmt->execute(['code' => $code, 'phone' => $phone]);

    return View::render('public/parcels/track', [
        'pageTitle' => 'Receive a Parcel — Ambasa Liner',
        'activePage' => 'parcels',
        'parcel' => $stmt->fetch() ?: null,
        'searched' => true,
        'phone' => $phone,
    ]);
});

// Lets the recipient (or sender, if they're the one picking it up) confirm
// receipt themselves once the parcel has arrived — the phone number match is
// the same check used to look it up in the first place, so no office visit
// is required just to confirm. Only works from 'arrived', never skips a step.
$router->post('/parcels/track/confirm', function ($request) {
    $code = trim((string) $request->input('parcel_code'));
    $phone = trim((string) $request->input('phone'));

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT * FROM parcels WHERE parcel_code = :code AND (recipient_phone = :phone OR sender_phone = :phone) AND status = 'arrived'"
    );
    $stmt->execute(['code' => $code, 'phone' => $phone]);
    $parcel = $stmt->fetch();

    if ($parcel) {
        $pdo->prepare("UPDATE parcels SET status = 'picked_up', picked_up_at = NOW() WHERE id = :id")
            ->execute(['id' => $parcel['id']]);

        Sms::sendTemplate('parcel_picked_up_recipient', $parcel['recipient_phone'], [
            'code' => $parcel['parcel_code'], 'item' => $parcel['item_name'],
        ]);
        Sms::sendTemplate('parcel_picked_up_sender', $parcel['sender_phone'], [
            'code' => $parcel['parcel_code'], 'item' => $parcel['item_name'],
        ]);
    }

    $stmt2 = $pdo->prepare('SELECT * FROM parcels WHERE parcel_code = :code AND (recipient_phone = :phone OR sender_phone = :phone)');
    $stmt2->execute(['code' => $code, 'phone' => $phone]);

    return View::render('public/parcels/track', [
        'pageTitle' => 'Receive a Parcel — Ambasa Liner',
        'activePage' => 'parcels',
        'parcel' => $stmt2->fetch() ?: null,
        'searched' => true,
        'phone' => $phone,
    ]);
});

$router->get('/parcels/complaint', function ($request) {
    $offices = Database::connection()->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll();

    // Pre-filled when linked from the parcel tracker's "Report an Issue" button.
    $old = array_filter([
        'parcel_code' => trim((string) $request->input('parcel_code', '')),
        'office_id' => (int) $request->input('office_id', 0) ?: '',
        'subject' => trim((string) $request->input('subject', '')),
    ]);

    return View::render('public/parcels/complaint', [
        'pageTitle' => 'Launch a Complaint — Ambasa Liner',
        'activePage' => 'parcels',
        'offices' => $offices,
        'errors' => [],
        'old' => $old,
        'sent' => false,
    ]);
});

$router->post('/parcels/complaint', function ($request) use ($notifyOfficeInbox) {
    $pdo = Database::connection();
    $officeId = (int) $request->input('office_id', 0) ?: null;
    $values = [
        'name' => trim((string) $request->input('name')),
        'phone' => trim((string) $request->input('phone')),
        'parcel_code' => trim((string) $request->input('parcel_code')),
        'subject' => trim((string) $request->input('subject')),
        'message' => trim((string) $request->input('message')),
    ];

    $errors = [];
    if ($values['name'] === '' || $values['phone'] === '') {
        $errors[] = 'Your name and phone number are required.';
    }
    if ($values['subject'] === '' || $values['message'] === '') {
        $errors[] = 'Please enter a subject and describe the issue.';
    }

    if ($errors) {
        $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll();

        return View::render('public/parcels/complaint', [
            'pageTitle' => 'Launch a Complaint — Ambasa Liner',
            'activePage' => 'parcels',
            'offices' => $offices,
            'errors' => $errors,
            'old' => $values,
            'sent' => false,
        ]);
    }

    $pdo->prepare(
        'INSERT INTO complaints (kind, office_id, parcel_code, customer_name, customer_phone, subject, message)
         VALUES ("complaint", :office_id, :parcel_code, :name, :phone, :subject, :message)'
    )->execute([
        'office_id' => $officeId, 'parcel_code' => $values['parcel_code'] ?: null,
        'name' => $values['name'], 'phone' => $values['phone'],
        'subject' => $values['subject'], 'message' => $values['message'],
    ]);

    $notifyOfficeInbox($officeId, 'New complaint: ' . $values['subject'], "From: {$values['name']} ({$values['phone']})\n\n{$values['message']}");

    return View::render('public/parcels/complaint', [
        'pageTitle' => 'Launch a Complaint — Ambasa Liner',
        'activePage' => 'parcels',
        'offices' => $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll(),
        'errors' => [],
        'old' => [],
        'sent' => true,
    ]);
});

// --- SEO: robots.txt (plain allow-all, points search engines at the
// sitemap) and sitemap.xml (every real public page, generated from the
// same route list a visitor would click through). ---------------------------

$router->get('/robots.txt', function () {
    header('Content-Type: text/plain');
    echo "User-agent: *\n";
    echo "Allow: /\n";
    echo "Disallow: /admin\n";
    echo "Disallow: /staff\n";
    echo "Sitemap: https://ambasaliners.com/sitemap.xml\n";
    exit;
});

$router->get('/sitemap.xml', function () use ($destinations) {
    $pages = ['/', '/destinations', '/pricing', '/about', '/contact', '/services', '/blog'];
    foreach (Website::entries('blog') as $article) {
        $pages[] = '/blog/' . $article['id'];
    }
    if (online_booking_enabled()) {
        $pages[] = '/book';
    }
    foreach ($destinations() as $item) {
        $pages[] = '/destinations/' . $item['slug'];
    }

    header('Content-Type: application/xml');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($pages as $path) {
        $loc = 'https://ambasaliners.com' . ($path === '/' ? '/' : rtrim($path, '/'));
        echo '  <url><loc>' . htmlspecialchars($loc, ENT_XML1) . '</loc></url>' . "\n";
    }
    echo '</urlset>';
    exit;
});
