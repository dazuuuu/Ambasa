<?php

use App\Core\Database;
use App\Core\View;
use App\Support\BusLayout;
use App\Support\SimpleXlsx;
use App\Services\Daraja;
use App\Services\Sms;
use App\Services\Email;

/** @var \App\Core\Router $router */

// 'routes' and 'fleet' aren't here — those admin pages are locked to
// superadmin only at the route level, so a checkbox for them would be
// decorative. 'bookings' and 'parcels' aren't here either — every logged-in
// admin already has those (the baseline "office desk" rights).
$allPermissions = ['dashboard', 'analytics', 'reports', 'customers'];

$requireAdmin = function (): bool {
    if (empty($_SESSION['admin_id'])) {
        header('Location: /admin');
        exit;
    }

    if (!empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin/verify-otp');
        exit;
    }

    if (!empty($_SESSION['admin_must_change_password'])) {
        header('Location: ' . (!empty($_SESSION['admin_is_frontdesk']) ? '/staff/set-pin' : '/admin/set-password'));
        exit;
    }

    return true;
};

// Generates and texts a 6-digit one-time code, used after a temporary
// PIN/password is accepted and before a new one can be set — so a leaked
// temporary credential alone can never fully take over an account.
$sendAdminOtp = function (PDO $pdo, array $admin): void {
    $otp = (string) random_int(100000, 999999);
    $pdo->prepare('UPDATE admin_users SET otp_hash = :hash, otp_expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = :id')
        ->execute(['hash' => password_hash($otp, PASSWORD_BCRYPT), 'id' => $admin['id']]);

    if (!empty($admin['phone'])) {
        Sms::send($admin['phone'], "Ambasa Liner verification code: {$otp}. It expires in 10 minutes. Do not share it with anyone.");
    }
};

// Texts every Frontdesk + Manager (and full Admin) account at a given
// office — used to alert an office's desk and its manager about something
// that just happened there (a parcel inbound, a bus departed/arrived).
// Superadmin is never paged by this; it's an office-local notice.
$notifyOfficeStaffSms = function (?int $officeId, string $message): void {
    if (!$officeId) {
        return;
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT phone FROM admin_users
         WHERE status = 'active' AND office_id = :office_id AND phone IS NOT NULL AND phone != ''"
    );
    $stmt->execute(['office_id' => $officeId]);

    foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $phone) {
        Sms::send($phone, $message);
    }
};

// Nav links hide pages an admin can't use, but that's cosmetic only — every
// route below that handles sensitive data (reports, customer records) must
// check the permission itself, or a non-superadmin could just type the URL.
$requirePermission = function (string $key) use ($requireAdmin): bool {
    $requireAdmin();

    $role = $_SESSION['admin_role'] ?? null;
    $permissions = $_SESSION['admin_permissions'] ?? [];

    if ($role === 'superadmin' || in_array($key, $permissions, true)) {
        return true;
    }

    http_response_code(403);
    echo View::render('errors/403', [
        'pageTitle' => 'Forbidden — Ambasa Liner Admin',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
    ], 'admin');
    exit;
};

$requireSuperadmin = function () use ($requireAdmin): bool {
    $requireAdmin();

    if (($_SESSION['admin_role'] ?? null) !== 'superadmin') {
        http_response_code(403);
        echo View::render('errors/403', [
            'pageTitle' => 'Forbidden — Ambasa Liner Admin',
            'activeNav' => '',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        ], 'admin');
        exit;
    }

    return true;
};

// Admin and Superadmin only — not Manager, Frontdesk or Conductor — for
// starting/ending a trip (check-out/check-in).
$requireAdminTier = function () use ($requireAdmin): bool {
    $requireAdmin();

    $type = $_SESSION['admin_account_type'] ?? null;
    if (in_array($type, ['admin', 'superadmin'], true)) {
        return true;
    }

    http_response_code(403);
    echo View::render('errors/403', [
        'pageTitle' => 'Forbidden — Ambasa Liner Admin',
        'activeNav' => '',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
    ], 'admin');
    exit;
};

// Manager, Admin and Superadmin — not Frontdesk or Conductor — for assigning
// which bus actually runs a trip today, overriding the automatic rotation.
$requireManagerTier = function () use ($requireAdmin): bool {
    $requireAdmin();

    $type = $_SESSION['admin_account_type'] ?? null;
    if (in_array($type, ['manager', 'admin', 'superadmin'], true)) {
        return true;
    }

    http_response_code(403);
    echo View::render('errors/403', [
        'pageTitle' => 'Forbidden — Ambasa Liner Admin',
        'activeNav' => '',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
    ], 'admin');
    exit;
};

$attemptLogin = function ($request, string $mode) use ($sendAdminOtp) {
    $action = $mode === 'superadmin' ? '/admin/superadmin' : '/admin';
    $title = $mode === 'superadmin' ? 'Superadmin Login — Ambasa Liner' : 'Admin Login — Ambasa Liner';

    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/login', [
            'pageTitle' => $title,
            'mode' => $mode,
            'error' => 'Your session expired, please try again.',
        ], 'admin-auth');
    }

    $email = trim((string) $request->input('email'));
    $password = (string) $request->input('password');

    $stmt = Database::connection()->prepare('SELECT * FROM admin_users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($password, $admin['password_hash'])) {
        return View::render('admin/login', [
            'pageTitle' => $title,
            'mode' => $mode,
            'error' => 'Those credentials are incorrect.',
        ], 'admin-auth');
    }

    if (($admin['status'] ?? 'active') === 'suspended') {
        return View::render('admin/login', [
            'pageTitle' => $title,
            'mode' => $mode,
            'error' => 'This account has been suspended. Contact a superadmin.',
        ], 'admin-auth');
    }

    $isSuperAccount = $admin['role'] === 'superadmin';

    if ($mode === 'superadmin' && !$isSuperAccount) {
        return View::render('admin/login', [
            'pageTitle' => $title,
            'mode' => $mode,
            'error' => 'This account is not a superadmin account.',
        ], 'admin-auth');
    }

    if ($mode === 'staff' && $isSuperAccount) {
        return View::render('admin/login', [
            'pageTitle' => $title,
            'mode' => $mode,
            'error' => 'Superadmin accounts must sign in at /admin/superadmin.',
        ], 'admin-auth');
    }

    session_regenerate_id(true);
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_name'] = $admin['name'];
    $_SESSION['admin_role'] = $admin['role'];
    $_SESSION['admin_office_id'] = $admin['office_id'] ?? null;
    $_SESSION['admin_permissions'] = $isSuperAccount
        ? ['dashboard', 'routes', 'bookings', 'fleet', 'analytics', 'reports', 'users']
        : array_filter(explode(',', (string) $admin['permissions']));

    $_SESSION['admin_must_change_password'] = !empty($admin['must_change_password']);
    $_SESSION['admin_is_frontdesk'] = false;
    $_SESSION['admin_account_type'] = $admin['account_type'] ?? ($isSuperAccount ? 'superadmin' : 'admin');

    if ($_SESSION['admin_must_change_password']) {
        $_SESSION['admin_otp_pending'] = true;
        $sendAdminOtp(Database::connection(), $admin);
        header('Location: /admin/verify-otp');
        exit;
    }

    header('Location: /admin/dashboard');
    exit;
};

$router->get('/admin', function () {
    if (!empty($_SESSION['admin_id'])) {
        header('Location: /admin/dashboard');
        exit;
    }

    return View::render('admin/login', [
        'pageTitle' => 'Admin Login — Ambasa Liner',
        'mode' => 'staff',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/admin', function ($request) use ($attemptLogin) {
    return $attemptLogin($request, 'staff');
});

$router->get('/admin/superadmin', function () {
    if (!empty($_SESSION['admin_id'])) {
        header('Location: /admin/dashboard');
        exit;
    }

    return View::render('admin/login', [
        'pageTitle' => 'Superadmin Login — Ambasa Liner',
        'mode' => 'superadmin',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/admin/superadmin', function ($request) use ($attemptLogin) {
    return $attemptLogin($request, 'superadmin');
});

$router->get('/staff/login', function () {
    if (!empty($_SESSION['admin_id'])) {
        header('Location: /admin/dashboard');
        exit;
    }

    return View::render('admin/staff-login', [
        'pageTitle' => 'Frontdesk Sign In — Ambasa Liner',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/staff/login', function ($request) use ($sendAdminOtp) {
    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/staff-login', [
            'pageTitle' => 'Frontdesk Sign In — Ambasa Liner',
            'error' => 'Your session expired, please try again.',
        ], 'admin-auth');
    }

    $pin = (string) $request->input('pin');

    $fail = function (string $message) {
        return View::render('admin/staff-login', [
            'pageTitle' => 'Frontdesk Sign In — Ambasa Liner',
            'error' => $message,
        ], 'admin-auth');
    };

    // PIN-only sign-in: no phone to type, so the PIN is matched against every
    // active Frontdesk account rather than looked up by a key field.
    $candidates = Database::connection()->query(
        "SELECT * FROM admin_users WHERE role = 'admin' AND pin_hash IS NOT NULL"
    )->fetchAll();

    $admin = null;
    foreach ($candidates as $candidate) {
        if (password_verify($pin, $candidate['pin_hash'])) {
            $admin = $candidate;
            break;
        }
    }

    if (!$admin) {
        return $fail('That PIN is incorrect.');
    }

    if (($admin['status'] ?? 'active') === 'suspended') {
        return $fail('This account has been suspended. Contact a superadmin.');
    }

    session_regenerate_id(true);
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_name'] = $admin['name'];
    $_SESSION['admin_role'] = $admin['role'];
    $_SESSION['admin_office_id'] = $admin['office_id'] ?? null;
    $_SESSION['admin_permissions'] = array_filter(explode(',', (string) $admin['permissions']));
    $_SESSION['admin_must_change_password'] = !empty($admin['must_change_password']);
    $_SESSION['admin_is_frontdesk'] = true;
    $_SESSION['admin_account_type'] = $admin['account_type'] ?? 'frontdesk';

    if ($_SESSION['admin_must_change_password']) {
        $_SESSION['admin_otp_pending'] = true;
        $sendAdminOtp(Database::connection(), $admin);
        header('Location: /admin/verify-otp');
        exit;
    }

    header('Location: ' . ($_SESSION['admin_account_type'] === 'conductor' ? '/admin/conductor' : '/admin/dashboard'));
    exit;
});

$router->get('/admin/verify-otp', function () {
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    return View::render('admin/verify-otp', [
        'pageTitle' => 'Verify Code — Ambasa Liner Admin',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/admin/verify-otp', function ($request) {
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/verify-otp', ['pageTitle' => 'Verify Code — Ambasa Liner Admin', 'error' => 'Your session expired, please try again.'], 'admin-auth');
    }

    $code = (string) $request->input('otp');

    $pdo = Database::connection();
    // The expiry check runs in SQL (comparing against MySQL's own NOW())
    // rather than PHP's strtotime/time() — the app runs in Africa/Nairobi
    // while the DB stores UTC, and comparing across that mismatch in PHP
    // made a valid, unexpired code look expired.
    $stmt = $pdo->prepare('SELECT otp_hash FROM admin_users WHERE id = :id AND otp_hash IS NOT NULL AND otp_expires_at >= NOW()');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $row = $stmt->fetch();

    $valid = $row && password_verify($code, $row['otp_hash']);

    if (!$valid) {
        return View::render('admin/verify-otp', ['pageTitle' => 'Verify Code — Ambasa Liner Admin', 'error' => 'That code is incorrect or has expired.'], 'admin-auth');
    }

    $pdo->prepare('UPDATE admin_users SET otp_hash = NULL, otp_expires_at = NULL WHERE id = :id')
        ->execute(['id' => $_SESSION['admin_id']]);

    $_SESSION['admin_otp_pending'] = false;

    header('Location: ' . (!empty($_SESSION['admin_is_frontdesk']) ? '/staff/set-pin' : '/admin/set-password'));
    exit;
});

$router->post('/admin/verify-otp/resend', function ($request) use ($sendAdminOtp) {
    if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $admin = $stmt->fetch();

    if ($admin) {
        $sendAdminOtp($pdo, $admin);
    }

    return View::render('admin/verify-otp', ['pageTitle' => 'Verify Code — Ambasa Liner Admin', 'error' => 'A new code has been sent.'], 'admin-auth');
});

$router->get('/staff/set-pin', function () {
    if (empty($_SESSION['admin_id']) || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => null], 'admin-auth');
});

$router->post('/staff/set-pin', function ($request) {
    if (empty($_SESSION['admin_id']) || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => 'Your session expired, please try again.'], 'admin-auth');
    }

    $pin = (string) $request->input('pin');
    $confirm = (string) $request->input('pin_confirmation');

    if (!preg_match('/^\d{6}$/', $pin)) {
        return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => 'Your PIN must be exactly 6 digits.'], 'admin-auth');
    }
    if ($pin !== $confirm) {
        return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => 'PINs do not match.'], 'admin-auth');
    }

    Database::connection()->prepare('UPDATE admin_users SET pin_hash = :hash, must_change_password = 0 WHERE id = :id')
        ->execute(['hash' => password_hash($pin, PASSWORD_BCRYPT), 'id' => $_SESSION['admin_id']]);

    $_SESSION['admin_must_change_password'] = false;

    header('Location: /admin/dashboard');
    exit;
});

$router->get('/admin/set-password', function () {
    if (empty($_SESSION['admin_id']) || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    return View::render('admin/set-password', [
        'pageTitle' => 'Set Your Password — Ambasa Liner Admin',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/admin/set-password', function ($request) {
    if (empty($_SESSION['admin_id']) || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/set-password', ['pageTitle' => 'Set Your Password — Ambasa Liner Admin', 'error' => 'Your session expired, please try again.'], 'admin-auth');
    }

    $password = (string) $request->input('password');
    $confirm = (string) $request->input('password_confirmation');

    if (strlen($password) < 8) {
        return View::render('admin/set-password', ['pageTitle' => 'Set Your Password — Ambasa Liner Admin', 'error' => 'Password must be at least 8 characters.'], 'admin-auth');
    }
    if ($password !== $confirm) {
        return View::render('admin/set-password', ['pageTitle' => 'Set Your Password — Ambasa Liner Admin', 'error' => 'Passwords do not match.'], 'admin-auth');
    }

    Database::connection()->prepare('UPDATE admin_users SET password_hash = :hash, must_change_password = 0 WHERE id = :id')
        ->execute(['hash' => password_hash($password, PASSWORD_BCRYPT), 'id' => $_SESSION['admin_id']]);

    $_SESSION['admin_must_change_password'] = false;

    header('Location: /admin/dashboard');
    exit;
});

$router->post('/admin/logout', function () {
    $wasSuper = ($_SESSION['admin_role'] ?? null) === 'superadmin';
    $wasFrontdesk = false;
    if (!$wasSuper && !empty($_SESSION['admin_id'])) {
        $stmt = Database::connection()->prepare('SELECT pin_hash FROM admin_users WHERE id = :id');
        $stmt->execute(['id' => $_SESSION['admin_id']]);
        $wasFrontdesk = !empty($stmt->fetchColumn());
    }
    $_SESSION = [];
    session_destroy();
    header('Location: ' . ($wasSuper ? '/admin/superadmin' : ($wasFrontdesk ? '/staff/login' : '/admin')));
    exit;
});

// Conductor portal: today's trip(s) on the bus(es) they're crewing, with the
// passenger manifest — nothing else, since a conductor only needs this.
$router->get('/admin/conductor', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT id FROM staff_members WHERE admin_user_id = :id');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $staffId = $stmt->fetchColumn();

    $trips = [];
    if ($staffId) {
        $stmt = $pdo->prepare(
            "SELECT trips.*, buses.name AS bus_name, buses.plate_number,
                    (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS passenger_count
             FROM trips JOIN buses ON buses.id = trips.bus_id
             WHERE buses.crew_staff_id = :staff_id AND trips.travel_date = CURDATE()
             ORDER BY trips.departure_time ASC"
        );
        $stmt->execute(['staff_id' => $staffId]);
        $trips = $stmt->fetchAll();
    }

    return View::render('admin/conductor-dashboard', [
        'pageTitle' => 'Conductor — Ambasa Liner',
        'activeNav' => 'conductor',
        'adminName' => $_SESSION['admin_name'] ?? 'Conductor',
        'trips' => $trips,
        'linked' => (bool) $staffId,
    ], 'admin');
});

$router->get('/admin/conductor/trip/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.trip_id = :id AND trip_passengers.payment_status != 'failed'
         ORDER BY trip_passengers.seat_number ASC"
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $passengers = $stmt->fetchAll();

    $parcelStmt = $pdo->prepare(
        "SELECT parcels.* FROM parcels WHERE parcels.trip_id = :id ORDER BY parcels.id ASC"
    );
    $parcelStmt->execute(['id' => (int) $params['id']]);
    $parcels = $parcelStmt->fetchAll();

    return View::render('admin/conductor-manifest', [
        'pageTitle' => 'Manifest — Ambasa Liner',
        'activeNav' => 'conductor',
        'adminName' => $_SESSION['admin_name'] ?? 'Conductor',
        'tripId' => (int) $params['id'],
        'passengers' => $passengers,
        'parcels' => $parcels,
    ], 'admin');
});

$router->post('/admin/conductor/passenger/{id}/boarded', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $pdo->prepare('UPDATE trip_passengers SET boarded = :b WHERE id = :id')
        ->execute(['b' => $request->input('boarded') === '1' ? 1 : 0, 'id' => (int) $params['id']]);

    header('Location: /admin/conductor/trip/' . (int) $tripId);
    exit;
});

$router->get('/admin/dashboard', function () use ($requireAdmin) {
    $requireAdmin();

    // Conductors get their own portal, not the office dashboard.
    if (($_SESSION['admin_account_type'] ?? '') === 'conductor') {
        header('Location: /admin/conductor');
        exit;
    }

    $pdo = Database::connection();
    $accountType = $_SESSION['admin_account_type'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    // Admin/Superadmin see every office's activity; Frontdesk, Conductor and
    // Manager (each tied to one office) only see their own office's.
    $scoped = !in_array($accountType, ['admin', 'superadmin'], true) && $officeId;
    $officeFilter = $scoped ? 'AND trips.office_id = :office_id' : '';
    $officeParam = $scoped ? ['office_id' => $officeId] : [];

    $today = $pdo->prepare(
        "SELECT COUNT(*) c, COALESCE(SUM(trip_passengers.amount_paid),0) revenue
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trips.travel_date = CURDATE() AND trip_passengers.payment_status != 'failed' {$officeFilter}"
    );
    $today->execute($officeParam);
    $today = $today->fetch();

    $revenueByDay = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $revenueByDay[$date] = 0.0;
    }
    $stmt = $pdo->prepare(
        "SELECT trips.travel_date, SUM(trip_passengers.amount_paid) revenue
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trips.travel_date >= CURDATE() - INTERVAL 6 DAY AND trip_passengers.payment_status != 'failed' {$officeFilter}
         GROUP BY trips.travel_date"
    );
    $stmt->execute($officeParam);
    foreach ($stmt->fetchAll() as $row) {
        $revenueByDay[$row['travel_date']] = (float) $row['revenue'];
    }

    $stmt = $pdo->prepare(
        "SELECT trips.origin, trips.destination, COUNT(*) c
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status != 'failed' {$officeFilter}
         GROUP BY trips.origin, trips.destination ORDER BY c DESC LIMIT 5"
    );
    $stmt->execute($officeParam);
    $topRoutes = array_map(fn ($r) => [
        'label' => $r['origin'] . " \u{203A} " . $r['destination'],
        'count' => (int) $r['c'],
    ], $stmt->fetchAll());

    $stmt = $pdo->prepare(
        "SELECT trip_passengers.payment_method, COUNT(*) c
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status != 'failed' {$officeFilter}
         GROUP BY trip_passengers.payment_method ORDER BY c DESC"
    );
    $stmt->execute($officeParam);
    $byMethod = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT trip_passengers.payment_status status, COUNT(*) c
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status != 'failed' {$officeFilter}
         GROUP BY trip_passengers.payment_status ORDER BY c DESC"
    );
    $stmt->execute($officeParam);
    $byStatus = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT trip_passengers.passenger_name) c
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.created_at >= NOW() - INTERVAL 30 DAY AND trip_passengers.payment_status != 'failed' {$officeFilter}"
    );
    $stmt->execute($officeParam);
    $newPassengers = $stmt->fetch();

    $trend = [];
    for ($i = 13; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $trend[$date] = 0;
    }
    $stmt = $pdo->prepare(
        "SELECT trips.travel_date, COUNT(*) c
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trips.travel_date >= CURDATE() - INTERVAL 13 DAY AND trip_passengers.payment_status != 'failed' {$officeFilter}
         GROUP BY trips.travel_date"
    );
    $stmt->execute($officeParam);
    foreach ($stmt->fetchAll() as $row) {
        $trend[$row['travel_date']] = (int) $row['c'];
    }

    $totalBookings = array_sum(array_column($byStatus, 'c')) ?: 1;

    $monthStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(trip_passengers.amount_paid),0) revenue
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status != 'failed'
           AND trips.travel_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
           {$officeFilter}"
    );
    $monthStmt->execute($officeParam);
    $monthRevenue = (float) $monthStmt->fetchColumn();

    $activeTripsStmt = $pdo->prepare(
        "SELECT COUNT(*) c FROM trips
         WHERE trips.travel_date = CURDATE()
           AND trips.status IN ('scheduled', 'departed')
           " . ($scoped ? 'AND trips.office_id = :office_id' : '')
    );
    $activeTripsStmt->execute($officeParam);
    $activeTrips = (int) $activeTripsStmt->fetchColumn();

    $recentStmt = $pdo->prepare(
        "SELECT trip_passengers.passenger_name, trip_passengers.phone,
                trip_passengers.payment_status, trip_passengers.amount_paid,
                trip_passengers.created_at, trips.origin, trips.destination
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status != 'failed'
           " . ($scoped ? 'AND trips.office_id = :office_id' : '') . "
         ORDER BY trip_passengers.created_at DESC LIMIT 6"
    );
    $recentStmt->execute($officeParam);
    $recentBookings = $recentStmt->fetchAll();

    $forecastRevenue = $monthRevenue > 0
        ? $monthRevenue * 1.12
        : (float) array_sum(array_values($revenueByDay));

    // Admin/Superadmin also get a per-office breakdown, since they're meant
    // to see "all the offices" at a glance, not just one combined total.
    $byOffice = [];
    if (!$scoped) {
        $byOffice = $pdo->query(
            "SELECT offices.name AS office_name, COUNT(*) c, COALESCE(SUM(trip_passengers.amount_paid),0) revenue
             FROM trip_passengers
             JOIN trips ON trips.id = trip_passengers.trip_id
             LEFT JOIN offices ON offices.id = trips.office_id
             WHERE trip_passengers.payment_status != 'failed'
             GROUP BY offices.id ORDER BY revenue DESC"
        )->fetchAll();
    }

    return View::render('admin/dashboard', [
        'pageTitle' => 'Dashboard — Ambasa Liner Admin',
        'activeNav' => 'dashboard',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'todayCount' => (int) $today['c'],
        'todayRevenue' => (float) $today['revenue'],
        'revenueByDay' => $revenueByDay,
        'topRoutes' => $topRoutes,
        'byMethod' => $byMethod,
        'byStatus' => $byStatus,
        'totalBookings' => $totalBookings,
        'newPassengers' => (int) $newPassengers['c'],
        'trend' => $trend,
        'byOffice' => $byOffice,
        'scoped' => $scoped,
        'monthRevenue' => $monthRevenue,
        'activeTrips' => $activeTrips,
        'recentBookings' => $recentBookings,
        'forecastRevenue' => $forecastRevenue,
    ], 'admin');
});

// Tickets and Bookings used to be two separate pages pointing at the same
// trip/seat screen — confusing for office staff and superadmins alike.
// Tickets is now just an alias so old links/bookmarks still land somewhere.
$router->get('/admin/tickets', function ($request) {
    $query = $request->query ? ('?' . http_build_query($request->query)) : '';
    header('Location: /admin/bookings' . $query);
    exit;
});

// --- Parcels: send (pick a route, item, recipient, drop-off office, pay) and
// receive (notify, verify ID, release) — a two-way desk operation. ----------

$router->get('/admin/parcels', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $status = (string) $request->input('status', 'active');

    $pdo = Database::connection();
    $where = [];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = '(parcels.origin_office_id = :office_id OR parcels.destination_office_id = :office_id)';
        $params['office_id'] = $officeId;
    }

    if ($status === 'active') {
        $where[] = "parcels.status IN ('in_transit', 'arrived')";
    } elseif (in_array($status, ['picked_up', 'lost', 'refunded'], true)) {
        $where[] = 'parcels.status = :status';
        $params['status'] = $status;
    }

    $sql = "SELECT parcels.*, oo.name AS origin_office_name, do.name AS destination_office_name
            FROM parcels
            LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
            LEFT JOIN offices do ON do.id = parcels.destination_office_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY parcels.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

    return View::render('admin/parcels/index', [
        'pageTitle' => 'Parcels — Ambasa Liner Admin',
        'activeNav' => 'parcels',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'parcels' => $parcels,
        'status' => $status,
    ], 'admin');
});

// Waiting: parcels that have arrived at this office and are sitting there
// for the recipient to come collect — the same list as the old "Arrived"
// status, now with its own direct sidebar link since staff check it often.
$router->get('/admin/parcels/waiting', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;

    $pdo = Database::connection();
    $where = ["parcels.status = 'arrived'"];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = 'parcels.destination_office_id = :office_id';
        $params['office_id'] = $officeId;
    }

    $stmt = $pdo->prepare(
        "SELECT parcels.*, oo.name AS origin_office_name, do.name AS destination_office_name
         FROM parcels
         LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
         LEFT JOIN offices do ON do.id = parcels.destination_office_id
         WHERE " . implode(' AND ', $where) . ' ORDER BY parcels.created_at DESC'
    );
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

    return View::render('admin/parcels/index', [
        'pageTitle' => 'Parcels Waiting — Ambasa Liner Admin',
        'activeNav' => 'parcels-waiting',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'parcels' => $parcels,
        'status' => 'arrived',
        'pageHeading' => 'Parcels Waiting for Pickup',
    ], 'admin');
});

// Receive: parcels still in transit, destined for this office — tick one
// or more and release them all at once, texting every recipient to come
// collect theirs (used when the bus pulls in with a batch of parcels).
$router->get('/admin/parcels/receive', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;

    $pdo = Database::connection();
    $where = ["parcels.status = 'in_transit'"];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = 'parcels.destination_office_id = :office_id';
        $params['office_id'] = $officeId;
    }

    $stmt = $pdo->prepare(
        "SELECT parcels.*, oo.name AS origin_office_name, do.name AS destination_office_name
         FROM parcels
         LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
         LEFT JOIN offices do ON do.id = parcels.destination_office_id
         WHERE " . implode(' AND ', $where) . ' ORDER BY parcels.created_at DESC'
    );
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

    return View::render('admin/parcels/receive', [
        'pageTitle' => 'Receive Parcels — Ambasa Liner Admin',
        'activeNav' => 'parcels-receive',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'parcels' => $parcels,
    ], 'admin');
});

$router->post('/admin/parcels/receive', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;

    $parcelIds = array_map('intval', (array) $request->input('parcel_ids', []));
    if ($parcelIds) {
        $placeholders = implode(',', array_fill(0, count($parcelIds), '?'));
        $sql = "SELECT * FROM parcels WHERE status = 'in_transit' AND id IN ($placeholders)";
        $args = $parcelIds;
        if ($role !== 'superadmin' && $officeId) {
            $sql .= ' AND destination_office_id = ?';
            $args[] = $officeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);

        foreach ($stmt->fetchAll() as $parcel) {
            $pdo->prepare("UPDATE parcels SET status = 'arrived' WHERE id = :id")->execute(['id' => $parcel['id']]);
            Sms::sendTemplate('parcel_arrived_sender', $parcel['sender_phone'], [
                'code' => $parcel['parcel_code'],
                'item' => $parcel['item_name'],
                'destination' => $parcel['destination'],
            ]);
            Sms::sendTemplate('parcel_arrived_recipient', $parcel['recipient_phone'], [
                'item' => $parcel['item_name'],
                'destination' => $parcel['destination'],
                'code' => $parcel['parcel_code'],
                'inquiry_phone' => setting('parcel_inquiry_phone', '0721438454'),
            ]);
        }
    }

    header('Location: /admin/parcels/waiting');
    exit;
});

$router->get('/admin/parcels/send', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $routes = $pdo->query(
        "SELECT routes.*, oo.name AS office_name, ao.name AS arrival_office_name
         FROM routes JOIN offices oo ON oo.id = routes.office_id
         LEFT JOIN offices ao ON ao.id = routes.arrival_office_id
         WHERE routes.is_active = 1 ORDER BY routes.origin ASC"
    )->fetchAll();
    $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();

    return View::render('admin/parcels/send', [
        'pageTitle' => 'Send a Parcel — Ambasa Liner Admin',
        'activeNav' => 'parcels',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'routes' => $routes,
        'offices' => $offices,
        'mpesaEnabled' => Daraja::isConfigured(),
        'errors' => [],
        'old' => [],
    ], 'admin');
});

$router->post('/admin/parcels', function ($request) use ($requireAdmin, $notifyOfficeStaffSms) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();

    $originOfficeId = (int) $request->input('origin_office_id', 0) ?: null;
    $destinationOfficeId = (int) $request->input('destination_office_id', 0) ?: null;
    $origin = trim((string) $request->input('origin'));
    $destination = trim((string) $request->input('destination'));
    $routeId = (int) $request->input('route_select', 0) ?: null;
    $travelDate = (string) $request->input('travel_date', '');

    // The parcel rides a specific bus run so a bulk "bus arrived" action can
    // find it later — resolve (generating it if it doesn't exist yet) the
    // actual trip for this route on the chosen date.
    $tripId = null;
    if ($routeId && preg_match('/^\d{4}-\d{2}-\d{2}$/', $travelDate)) {
        require_once BASE_PATH . '/database/generate_trips.php';
        generate_trips_for_date($pdo, $travelDate);
        $tripStmt = $pdo->prepare('SELECT id FROM trips WHERE route_id = :route_id AND travel_date = :date LIMIT 1');
        $tripStmt->execute(['route_id' => $routeId, 'date' => $travelDate]);
        $tripId = $tripStmt->fetchColumn() ?: null;
    }

    $itemName = trim((string) $request->input('item_name'));
    $packagingType = (string) $request->input('packaging_type');
    $packagingOther = trim((string) $request->input('packaging_other'));
    if ($packagingType === 'other' && $packagingOther !== '') {
        $packagingType = $packagingOther;
    }
    $quantity = max(1, (int) $request->input('quantity', 1));
    $cost = (float) $request->input('cost');

    $senderName = trim((string) $request->input('sender_name'));
    $senderId = trim((string) $request->input('sender_id_number')) ?: null;
    $senderPhone = trim((string) $request->input('sender_phone'));

    $recipientName = trim((string) $request->input('recipient_name'));
    $recipientId = trim((string) $request->input('recipient_id_number')) ?: null;
    $recipientPhone = trim((string) $request->input('recipient_phone'));

    $paymentMethod = (string) $request->input('payment_method', 'cash');
    $amountPaid = (float) $request->input('amount_paid', 0);

    $errors = [];
    if ($origin === '' || $destination === '') $errors[] = 'Choose a route.';
    if ($itemName === '') $errors[] = 'Parcel name is required.';
    if ($cost <= 0) $errors[] = 'Enter a valid sending cost.';
    if ($senderName === '' || $senderPhone === '') $errors[] = 'Sender name and phone are required.';
    if ($recipientName === '' || $recipientPhone === '') $errors[] = 'Recipient name and phone are required.';
    if (!$destinationOfficeId) $errors[] = 'Choose the drop-off office.';

    if ($errors) {
        $routes = $pdo->query(
            "SELECT routes.*, oo.name AS office_name, ao.name AS arrival_office_name
             FROM routes JOIN offices oo ON oo.id = routes.office_id
             LEFT JOIN offices ao ON ao.id = routes.arrival_office_id
             WHERE routes.is_active = 1 ORDER BY routes.origin ASC"
        )->fetchAll();
        $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();

        return View::render('admin/parcels/send', [
            'pageTitle' => 'Send a Parcel — Ambasa Liner Admin',
            'activeNav' => 'parcels',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'routes' => $routes,
            'offices' => $offices,
            'mpesaEnabled' => Daraja::isConfigured(),
            'errors' => $errors,
            'old' => $request->body,
        ], 'admin');
    }

    $parcelCode = generate_parcel_code();
    $receipt = generate_receipt_number();
    $paymentStatus = $amountPaid >= $cost ? 'paid' : 'pending';

    $pdo->prepare(
        'INSERT INTO parcels
            (parcel_code, receipt_number, origin_office_id, destination_office_id, trip_id, origin, destination,
             item_name, packaging_type, quantity, cost, sender_name, sender_id_number, sender_phone,
             recipient_name, recipient_id_number, recipient_phone, payment_method, payment_status, amount_paid, recorded_by)
         VALUES
            (:code, :receipt, :origin_office_id, :destination_office_id, :trip_id, :origin, :destination,
             :item_name, :packaging_type, :quantity, :cost, :sender_name, :sender_id, :sender_phone,
             :recipient_name, :recipient_id, :recipient_phone, :payment_method, :payment_status, :amount_paid, :recorded_by)'
    )->execute([
        'code' => $parcelCode, 'receipt' => $receipt, 'origin_office_id' => $originOfficeId,
        'destination_office_id' => $destinationOfficeId, 'trip_id' => $tripId, 'origin' => $origin, 'destination' => $destination,
        'item_name' => $itemName, 'packaging_type' => $packagingType, 'quantity' => $quantity, 'cost' => $cost,
        'sender_name' => $senderName, 'sender_id' => $senderId, 'sender_phone' => $senderPhone,
        'recipient_name' => $recipientName, 'recipient_id' => $recipientId, 'recipient_phone' => $recipientPhone,
        'payment_method' => $paymentMethod, 'payment_status' => $paymentStatus, 'amount_paid' => $amountPaid,
        'recorded_by' => $_SESSION['admin_id'],
    ]);
    $newParcelId = (int) $pdo->lastInsertId();

    if ($paymentMethod === 'mpesa' && Daraja::isConfigured()) {
        $msisdn = preg_replace('/^0/', '254', $senderPhone);
        $result = Daraja::stkPush($msisdn, (int) round($cost), $receipt, 'Ambasa Liner parcel');
        if ($result['ok']) {
            $pdo->prepare('UPDATE parcels SET mpesa_checkout_id = :c WHERE receipt_number = :r')
                ->execute(['c' => $result['checkout_request_id'], 'r' => $receipt]);
        }
    } elseif ($paymentMethod === 'mpesa') {
        $simReceipt = 'SIM' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $pdo->prepare('UPDATE parcels SET payment_status = "paid", amount_paid = cost, mpesa_receipt = :r2 WHERE receipt_number = :r')
            ->execute(['r2' => $simReceipt, 'r' => $receipt]);
        $paymentStatus = 'paid';
    }

    $inquiryPhone = setting('parcel_inquiry_phone', '0721438454');
    Sms::sendTemplate('parcel_booked', $senderPhone, [
        'item' => $itemName,
        'origin' => $origin,
        'destination' => $destination,
        'code' => $parcelCode,
        'receipt' => $receipt,
        'inquiry_phone' => $inquiryPhone,
    ]);
    if ($recipientPhone) {
        Sms::sendTemplate('parcel_booked_recipient', $recipientPhone, [
            'code' => $parcelCode,
            'destination' => $destination,
            'inquiry_phone' => $inquiryPhone,
        ]);
    }

    $notifyOfficeStaffSms(
        $destinationOfficeId,
        "Parcel {$parcelCode} ({$itemName}) has been sent to your office from {$origin}, for {$recipientName}. Watch for it to arrive."
    );

    header('Location: /admin/parcels?receipt=' . $newParcelId);
    exit;
});

$router->post('/admin/parcels/{id}/notify', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $stmt = Database::connection()->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();

    if ($parcel) {
        Database::connection()->prepare("UPDATE parcels SET status = 'arrived' WHERE id = :id AND status = 'in_transit'")
            ->execute(['id' => $parcel['id']]);
        Sms::sendTemplate('parcel_arrived_recipient', $parcel['recipient_phone'], [
            'item' => $parcel['item_name'],
            'destination' => $parcel['destination'],
            'code' => $parcel['parcel_code'],
            'inquiry_phone' => setting('parcel_inquiry_phone', '0721438454'),
        ]);
    }

    header('Location: /admin/parcels');
    exit;
});

$router->post('/admin/parcels/{id}/pickup', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();

    if (!$parcel) {
        header('Location: /admin/parcels');
        exit;
    }

    $idNumber = trim((string) $request->input('id_number'));
    if ($parcel['recipient_id_number'] && $idNumber !== $parcel['recipient_id_number']) {
        header('Location: /admin/parcels?error=id_mismatch');
        exit;
    }

    $pdo->prepare("UPDATE parcels SET status = 'picked_up', picked_up_at = NOW() WHERE id = :id")
        ->execute(['id' => $parcel['id']]);

    Sms::sendTemplate('parcel_picked_up_recipient', $parcel['recipient_phone'], [
        'code' => $parcel['parcel_code'],
        'item' => $parcel['item_name'],
    ]);
    Sms::sendTemplate('parcel_picked_up_sender', $parcel['sender_phone'], [
        'code' => $parcel['parcel_code'],
        'item' => $parcel['item_name'],
    ]);

    header('Location: /admin/parcels');
    exit;
});

$router->post('/admin/parcels/{id}/lost', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $notes = trim((string) $request->input('investigation_notes')) ?: 'Marked lost — investigation in progress.';

    Database::connection()->prepare("UPDATE parcels SET status = 'lost', investigation_notes = :notes WHERE id = :id")
        ->execute(['notes' => $notes, 'id' => (int) $params['id']]);

    header('Location: /admin/parcels?status=lost');
    exit;
});

$router->post('/admin/parcels/{id}/refund', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();

    if ($parcel && $parcel['status'] !== 'refunded') {
        $pdo->prepare("UPDATE parcels SET status = 'refunded' WHERE id = :id")->execute(['id' => $parcel['id']]);
        $pdo->prepare(
            'INSERT INTO expenses (office_id, category, description, amount, expense_date, recorded_by)
             VALUES (:office_id, :category, :description, :amount, CURDATE(), :recorded_by)'
        )->execute([
            'office_id' => $parcel['origin_office_id'],
            'category' => 'Parcel refund',
            'description' => 'Refund for lost parcel ' . $parcel['parcel_code'] . ' (' . $parcel['item_name'] . ')',
            'amount' => $parcel['amount_paid'] > 0 ? $parcel['amount_paid'] : $parcel['cost'],
            'recorded_by' => $_SESSION['admin_id'],
        ]);
    }

    header('Location: /admin/parcels?status=refunded');
    exit;
});

$router->post('/admin/parcels/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $pdo->prepare("DELETE FROM parcels WHERE id = :id AND status IN ('picked_up', 'lost', 'refunded')")
        ->execute(['id' => (int) $params['id']]);

    header('Location: /admin/parcels');
    exit;
});

// --- Bookings & travel lists -------------------------------------------------

$router->get('/admin/bookings', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;

    // Staff can jump straight to a future date (e.g. "next Friday") even if
    // no trip rows exist for it yet — routes are recurring templates, so we
    // just generate that one date's trips on demand before listing them.
    // With no date given, this page shows only TODAY's trips — the ones
    // actually travelling today — not every upcoming trip on the books.
    $browseDate = (string) $request->input('date', '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $browseDate) && $browseDate >= date('Y-m-d')) {
        require BASE_PATH . '/database/generate_trips.php';
        generate_trips_for_date($pdo, $browseDate);
    } else {
        $browseDate = date('Y-m-d');
        require BASE_PATH . '/database/generate_trips.php';
        generate_trips_for_date($pdo, $browseDate);
    }

    // Office staff see every office's trips by default — a Nairobi desk
    // needs to sell a Moyale -> Nairobi seat (or any other route) for a
    // customer just as often as their own route's seats; that booking still
    // shows up at the other office's travel list exactly like one of their
    // own, since it's recorded against that trip either way. They can switch
    // to just their own office's trips if they want a shorter list.
    $showAll = $request->input('all') !== '0';
    $officeFilter = ($role !== 'superadmin' && $officeId && !$showAll)
        ? 'AND (trips.office_id = :office_id OR trips.office_id IS NULL)'
        : '';

    $params = ['browse_date' => $browseDate];
    if ($officeFilter) {
        $params['office_id'] = $officeId;
    }

    $stmt = $pdo->prepare(
        "SELECT trips.*, buses.name AS bus_name, offices.name AS office_name,
                (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS seats_taken
         FROM trips
         JOIN buses ON buses.id = trips.bus_id
         LEFT JOIN offices ON offices.id = trips.office_id
         JOIN routes ON routes.id = trips.route_id
         WHERE trips.travel_date = :browse_date AND trips.status IN ('scheduled', 'departed')
           AND routes.is_active = 1 AND routes.price > 0
           AND routes.origin = trips.origin AND routes.destination = trips.destination
           {$officeFilter}
         ORDER BY trips.departure_time ASC"
    );
    $stmt->execute($params);
    $trips = $stmt->fetchAll();
    $dedupedTrips = [];
    $seenRoutes = [];
    foreach ($trips as $tripRow) {
        $routeKey = $tripRow['route_id'] ? 'route:' . (int) $tripRow['route_id'] : 'trip:' . (int) $tripRow['id'];
        if (isset($seenRoutes[$routeKey])) {
            continue;
        }
        $seenRoutes[$routeKey] = true;
        $dedupedTrips[] = $tripRow;
    }
    $trips = $dedupedTrips;
    $buses = $pdo->query('SELECT * FROM buses ORDER BY name ASC')->fetchAll();

    return View::render('admin/bookings/trips', [
        'pageTitle' => 'Bookings — Ambasa Liner Admin',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'trips' => $trips,
        'buses' => $buses,
        'isSuperadmin' => $role === 'superadmin',
        'canAssignBus' => in_array($_SESSION['admin_account_type'] ?? '', ['manager', 'admin', 'superadmin'], true),
        'browseDate' => $browseDate,
        'isToday' => $browseDate === date('Y-m-d'),
        'showAll' => $showAll,
        'hasOwnOffice' => (bool) $officeId,
    ], 'admin');
});

// Standalone, spreadsheet-style lookup across every past and current
// booking — search by passenger name, phone, receipt number or PNR, one
// query box at a time. Distinct from the per-trip travel list under a
// single trip's own page.
$router->get('/admin/travel-list', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $q = trim((string) $request->input('q', ''));
    $tripId = (int) $request->input('trip_id', 0);
    $date = (string) $request->input('date', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }

    $selectCols = "trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                   offices.name AS office_name";

    $rows = [];
    $trip = null;
    $mode = 'date';

    if ($tripId) {
        $mode = 'trip';
        $tripStmt = $pdo->prepare(
            "SELECT trips.*, offices.name AS office_name FROM trips LEFT JOIN offices ON offices.id = trips.office_id WHERE trips.id = :id"
        );
        $tripStmt->execute(['id' => $tripId]);
        $trip = $tripStmt->fetch() ?: null;

        if ($trip) {
            $stmt = $pdo->prepare(
                "SELECT {$selectCols}
                 FROM trip_passengers
                 JOIN trips ON trips.id = trip_passengers.trip_id
                 LEFT JOIN offices ON offices.id = trips.office_id
                 WHERE trip_passengers.trip_id = :trip_id AND trip_passengers.payment_status != 'failed'
                 ORDER BY trip_passengers.seat_number ASC"
            );
            $stmt->execute(['trip_id' => $tripId]);
            $rows = $stmt->fetchAll();
        }
    } elseif ($q !== '') {
        $mode = 'search';
        $officeFilter = ($role !== 'superadmin' && $officeId) ? 'AND (trips.office_id = :office_id OR trips.office_id IS NULL)' : '';
        $params = [
            'q1' => '%' . $q . '%', 'q2' => '%' . $q . '%', 'q3' => '%' . $q . '%', 'q4' => '%' . $q . '%',
        ];
        if ($officeFilter) {
            $params['office_id'] = $officeId;
        }

        $stmt = $pdo->prepare(
            "SELECT {$selectCols}
             FROM trip_passengers
             JOIN trips ON trips.id = trip_passengers.trip_id
             LEFT JOIN offices ON offices.id = trips.office_id
             WHERE trip_passengers.payment_status != 'failed' {$officeFilter}
               AND (trip_passengers.passenger_name LIKE :q1 OR trip_passengers.phone LIKE :q2
                    OR trip_passengers.receipt_number LIKE :q3 OR trip_passengers.pnr LIKE :q4)
             ORDER BY trips.travel_date DESC, trips.departure_time DESC
             LIMIT 300"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } else {
        $officeFilter = ($role !== 'superadmin' && $officeId) ? 'AND (trips.office_id = :office_id OR trips.office_id IS NULL)' : '';
        $params = ['travel_date' => $date];
        if ($officeFilter) {
            $params['office_id'] = $officeId;
        }

        $stmt = $pdo->prepare(
            "SELECT {$selectCols}
             FROM trip_passengers
             JOIN trips ON trips.id = trip_passengers.trip_id
             LEFT JOIN offices ON offices.id = trips.office_id
             WHERE trip_passengers.payment_status != 'failed' AND trips.travel_date = :travel_date {$officeFilter}
             ORDER BY trips.departure_time ASC, trip_passengers.seat_number ASC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    }

    return View::render('admin/bookings/travel-list-search', [
        'pageTitle' => 'Travel List — Ambasa Liner Admin',
        'activeNav' => 'travel-list',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'q' => $q,
        'rows' => $rows,
        'trip' => $trip,
        'mode' => $mode,
        'date' => $date,
    ], 'admin');
});

// Printable thermal/A4 ticket slip, reprintable from the Travel List history.
$router->get('/admin/receipt/ticket/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                booked.name AS booked_by_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         LEFT JOIN admin_users booked ON booked.id = trip_passengers.created_by
         WHERE trip_passengers.id = :id"
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $p = $stmt->fetch();

    if (!$p) {
        http_response_code(404);
        exit('Not found');
    }

    $isReprint = $request->input('reprint') === '1';
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    $servedBy = $p['booked_by_name'] ?: 'Online booking';

    if ($isReprint) {
        $pdo->prepare(
            'UPDATE trip_passengers SET reprint_count = reprint_count + 1, last_reprinted_at = NOW(), last_reprinted_by = :admin_id WHERE id = :id'
        )->execute(['admin_id' => $adminId, 'id' => $p['id']]);
        $servedBy = $_SESSION['admin_name'] ?? $servedBy;
    }

    $paperSize = $_SESSION['admin_printer_paper_size'] ?? 'thermal80';
    $autoPrint = ($_SESSION['admin_printer_auto_print'] ?? '1') === '1';
    $verifyCode = 'T-' . $p['receipt_number'];

    return View::render('admin/receipt-slip', [
        'docType' => 'Ticket',
        'docNoLabel' => 'Ticket No.',
        'docNo' => 'BTC' . $p['id'],
        'scheduleNote' => 'Schedule ' . date('g a', strtotime($p['departure_time'])),
        'parcelNo' => null,
        'fields' => [
            ['label' => 'Passenger Name', 'value' => $p['passenger_name']],
            ['label' => 'PNR Number', 'value' => $p['pnr'] ?: '—'],
            ['label' => 'Seat No', 'value' => ($p['seat_label'] ?: $p['seat_number']) . ' Normal   Mobile: ' . ($p['phone'] ?: '—')],
            ['label' => 'ID No', 'value' => $p['id_number'] ?: '—'],
            ['label' => 'Pickup', 'value' => ($p['pickup_point'] ?: $p['origin']) . '   Dropoff: ' . $p['destination']],
        ],
        'route' => strtoupper($p['origin'] . '-' . $p['destination']),
        'metaRows' => [
            ['label' => 'Booked At', 'value' => date('M j, Y, g:i a', strtotime($p['created_at']))],
            ['label' => 'Travel Date', 'value' => date('M j, Y', strtotime($p['travel_date']))],
            ['label' => 'Departure Time', 'value' => date('g:i A', strtotime($p['departure_time']))],
            ['label' => 'Fare Paid', 'value' => ucfirst($p['payment_method']) . ' ' . money($p['amount_paid'] ?: $p['amount'])],
        ],
        'servedBy' => $servedBy,
        'servedAt' => date('n/j/Y g:i a'),
        'reprinted' => $isReprint,
        'reprintedAt' => date('n/j/Y g:i a'),
        'qrUrl' => receipt_qr_url('https://ambasaliners.com/admin/verify/' . $verifyCode . '?h=' . receipt_verify_hash($verifyCode)),
        'logoPath' => setting('receipt_logo_path', '/assets/img/logo-ambasa-liner.png'),
        'paperSize' => $paperSize,
        'autoPrint' => $autoPrint,
    ], null);
});

// Printable thermal/A4 parcel slip (send, receive or pickup), reprintable.
$router->get('/admin/receipt/parcel/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT parcels.*, served.name AS served_by_name
         FROM parcels
         LEFT JOIN admin_users served ON served.id = parcels.recorded_by
         WHERE parcels.id = :id"
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $p = $stmt->fetch();

    if (!$p) {
        http_response_code(404);
        exit('Not found');
    }

    $stage = $request->input('stage', 'send'); // send | receive | pickup
    $isReprint = $request->input('reprint') === '1';
    $adminId = (int) ($_SESSION['admin_id'] ?? 0);
    $servedBy = $p['served_by_name'] ?: 'Office';

    if ($isReprint) {
        $pdo->prepare(
            'UPDATE parcels SET reprint_count = reprint_count + 1, last_reprinted_at = NOW(), last_reprinted_by = :admin_id WHERE id = :id'
        )->execute(['admin_id' => $adminId, 'id' => $p['id']]);
        $servedBy = $_SESSION['admin_name'] ?? $servedBy;
    }

    $stageLabel = ['send' => 'Sent', 'receive' => 'Received', 'pickup' => 'Picked up'][$stage] ?? 'Sent';
    $paperSize = $_SESSION['admin_printer_paper_size'] ?? 'thermal80';
    $autoPrint = ($_SESSION['admin_printer_auto_print'] ?? '1') === '1';
    $verifyCode = 'P-' . $p['parcel_code'];

    return View::render('admin/receipt-slip', [
        'docType' => 'Parcel',
        'docNoLabel' => 'Parcel No.',
        'docNo' => $p['parcel_code'],
        'scheduleNote' => '',
        'parcelNo' => 'WAYBILL NO: ' . e($p['receipt_number']) . '<br>TOTAL ITEMS: ' . (int) $p['quantity'] . '<br>' . e($stageLabel),
        'fields' => [
            ['label' => 'From', 'value' => $p['sender_name'] . '   Phone: ' . $p['sender_phone']],
            ['label' => 'To', 'value' => $p['recipient_name'] . '   Phone: ' . $p['recipient_phone']],
            ['label' => 'Content', 'value' => $p['item_name'] . ' x' . (int) $p['quantity'] . ' (' . $p['packaging_type'] . ')'],
            ['label' => 'Payment Type', 'value' => ucfirst($p['payment_method'])],
            ['label' => 'Amount', 'value' => money($p['amount_paid'] ?: $p['cost']), 'bold' => true],
        ],
        'route' => strtoupper($p['origin'] . '-' . $p['destination']),
        'metaRows' => [
            ['label' => 'Created On', 'value' => date('M j, Y, g:i a', strtotime($p['created_at']))],
        ],
        'servedBy' => $servedBy,
        'servedAt' => date('n/j/Y g:i a'),
        'reprinted' => $isReprint,
        'reprintedAt' => date('n/j/Y g:i a'),
        'qrUrl' => receipt_qr_url('https://ambasaliners.com/admin/verify/' . $verifyCode . '?h=' . receipt_verify_hash($verifyCode)),
        'logoPath' => setting('receipt_logo_path', '/assets/img/logo-ambasa-liner.png'),
        'paperSize' => $paperSize,
        'autoPrint' => $autoPrint,
    ], null);
});

// Lets any manager/admin confirm a printed receipt (scanned via its QR code)
// really was issued by this system, instead of being forged/altered.
$router->get('/admin/verify/{code}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $code = (string) $params['code'];
    $givenHash = (string) $request->input('h', '');
    $valid = hash_equals(receipt_verify_hash($code), $givenHash);

    $pdo = Database::connection();
    $record = null;
    $kind = null;

    if (str_starts_with($code, 'T-')) {
        $kind = 'Ticket';
        $receiptNumber = substr($code, 2);
        $stmt = $pdo->prepare(
            "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date
             FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
             WHERE trip_passengers.receipt_number = :r"
        );
        $stmt->execute(['r' => $receiptNumber]);
        $record = $stmt->fetch() ?: null;
    } elseif (str_starts_with($code, 'P-')) {
        $kind = 'Parcel';
        $parcelCode = substr($code, 2);
        $stmt = $pdo->prepare('SELECT * FROM parcels WHERE parcel_code = :c');
        $stmt->execute(['c' => $parcelCode]);
        $record = $stmt->fetch() ?: null;
    }

    return View::render('admin/verify-receipt', [
        'pageTitle' => 'Verify Receipt — Ambasa Liner Admin',
        'activeNav' => 'travel-list',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'code' => $code,
        'valid' => $valid,
        'kind' => $kind,
        'record' => $record,
    ], 'admin');
});

// Per-account printer preference — open to every admin tier, since it only
// affects how that one account's browser prints, not anything site-wide.
$router->get('/admin/printer-setup', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT printer_paper_size, printer_auto_print FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $prefs = $stmt->fetch() ?: ['printer_paper_size' => 'thermal80', 'printer_auto_print' => 1];

    $isSuperadmin = ($_SESSION['admin_role'] ?? '') === 'superadmin';

    return View::render('admin/printer-setup', [
        'pageTitle' => 'Printer Setup — Ambasa Liner Admin',
        'activeNav' => 'printer-setup',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'prefs' => $prefs,
        'isSuperadmin' => $isSuperadmin,
        'receiptLogoPath' => setting('receipt_logo_path', '/assets/img/logo-ambasa-liner.png'),
        'contactLines' => setting('receipt_contact_lines', "+254721438454 - NAIROBI\n+254700898322/+254700897999- MOYALE"),
        'saved' => false,
    ], 'admin');
});

$router->post('/admin/printer-setup', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $paperSize = $request->input('printer_paper_size') === 'a4' ? 'a4' : 'thermal80';
    $autoPrint = $request->input('printer_auto_print') === '1' ? 1 : 0;

    $pdo = Database::connection();
    $pdo->prepare('UPDATE admin_users SET printer_paper_size = :p, printer_auto_print = :a WHERE id = :id')
        ->execute(['p' => $paperSize, 'a' => $autoPrint, 'id' => $_SESSION['admin_id']]);

    $_SESSION['admin_printer_paper_size'] = $paperSize;
    $_SESSION['admin_printer_auto_print'] = (string) $autoPrint;

    $isSuperadmin = ($_SESSION['admin_role'] ?? '') === 'superadmin';
    if ($isSuperadmin) {
        $logo = $request->input('receipt_logo_path');
        if ($logo !== null && trim((string) $logo) !== '') {
            set_setting('receipt_logo_path', trim((string) $logo));
        }

        $uploadedLogo = $_FILES['logo_file'] ?? null;
        if (!empty($uploadedLogo['tmp_name']) && is_uploaded_file($uploadedLogo['tmp_name'])) {
            $ext = strtolower(pathinfo($uploadedLogo['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                $destName = 'logo-' . time() . '.' . $ext;
                $destPath = BASE_PATH . '/public/assets/img/' . $destName;
                if (move_uploaded_file($uploadedLogo['tmp_name'], $destPath)) {
                    set_setting('receipt_logo_path', '/assets/img/' . $destName);
                }
            }
        }

        $contactLines = $request->input('receipt_contact_lines');
        if ($contactLines !== null) {
            set_setting('receipt_contact_lines', (string) $contactLines);
        }
    }

    header('Location: /admin/printer-setup?saved=1');
    exit;
});

// Internal messaging between admin accounts: admin/superadmin -> an office's
// staff, manager -> their own office's staff, and manager <-> manager.
$notificationAudienceSql = "(
    (an.recipient_scope = 'user' AND an.recipient_id = :me)
    OR (an.recipient_scope = 'office_staff' AND an.recipient_office_id = :my_office)
    OR (an.recipient_scope = 'managers' AND :my_role = 'manager')
) AND an.sender_id != :me2";

$router->get('/admin/notifications', function ($request) use ($requireAdmin, $notificationAudienceSql) {
    $requireAdmin();

    $pdo = Database::connection();
    $myId = (int) $_SESSION['admin_id'];
    $myOffice = $_SESSION['admin_office_id'] ?? 0;
    $myRole = $_SESSION['admin_role'] ?? 'admin';

    $stmt = $pdo->prepare(
        "SELECT an.*, sender.name AS sender_name, reads.read_at
         FROM admin_notifications an
         JOIN admin_users sender ON sender.id = an.sender_id
         LEFT JOIN admin_notification_reads reads ON reads.notification_id = an.id AND reads.admin_id = :me3
         WHERE {$notificationAudienceSql}
         ORDER BY an.created_at DESC
         LIMIT 200"
    );
    $stmt->execute(['me' => $myId, 'my_office' => $myOffice, 'my_role' => $myRole, 'me2' => $myId, 'me3' => $myId]);
    $items = $stmt->fetchAll();

    foreach ($items as $n) {
        $pdo->prepare('INSERT IGNORE INTO admin_notification_reads (notification_id, admin_id) VALUES (:n, :a)')
            ->execute(['n' => $n['id'], 'a' => $myId]);
    }

    $role = $_SESSION['admin_role'] ?? 'admin';
    $offices = ($role === 'superadmin' || $role === 'admin')
        ? $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll()
        : [];

    return View::render('admin/notifications', [
        'pageTitle' => 'Notifications — Ambasa Liner Admin',
        'activeNav' => 'notifications',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'items' => $items,
        'offices' => $offices,
        'role' => $role,
    ], 'admin');
});

$router->post('/admin/notifications/send', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $role = $_SESSION['admin_role'] ?? 'admin';
    $message = trim((string) $request->input('message'));
    $target = (string) $request->input('target'); // office_staff | managers
    $officeId = (int) $request->input('office_id', 0) ?: null;

    if ($message === '') {
        header('Location: /admin/notifications?error=empty');
        exit;
    }

    $scope = $target === 'managers' ? 'managers' : 'office_staff';
    if ($scope === 'office_staff') {
        // A manager can only message their own office's staff; admin/superadmin pick any office.
        $officeId = ($role === 'superadmin' || $role === 'admin') ? $officeId : ($_SESSION['admin_office_id'] ?? null);
        if (!$officeId) {
            header('Location: /admin/notifications?error=no_office');
            exit;
        }
    }

    $pdo->prepare(
        'INSERT INTO admin_notifications (sender_id, recipient_office_id, recipient_scope, message)
         VALUES (:sender, :office, :scope, :message)'
    )->execute([
        'sender' => $_SESSION['admin_id'],
        'office' => $scope === 'office_staff' ? $officeId : null,
        'scope' => $scope,
        'message' => $message,
    ]);

    header('Location: /admin/notifications?sent=1');
    exit;
});

// Lightweight poll the admin layout calls every few seconds so a message
// pops up live for whoever is online, without a persistent socket server.
$router->get('/admin/notifications/poll', function ($request) use ($requireAdmin, $notificationAudienceSql) {
    $requireAdmin();
    header('Content-Type: application/json');

    $pdo = Database::connection();
    $myId = (int) $_SESSION['admin_id'];
    $myOffice = $_SESSION['admin_office_id'] ?? 0;
    $myRole = $_SESSION['admin_role'] ?? 'admin';

    $stmt = $pdo->prepare(
        "SELECT an.id, an.message, an.delivered_to, sender.name AS sender_name
         FROM admin_notifications an
         JOIN admin_users sender ON sender.id = an.sender_id
         WHERE {$notificationAudienceSql}
           AND an.created_at >= (NOW() - INTERVAL 2 HOUR)
         ORDER BY an.created_at ASC"
    );
    $stmt->execute(['me' => $myId, 'my_office' => $myOffice, 'my_role' => $myRole, 'me2' => $myId]);

    $new = [];
    foreach ($stmt->fetchAll() as $n) {
        $delivered = array_filter(explode(',', (string) $n['delivered_to']));
        if (in_array((string) $myId, $delivered, true)) {
            continue;
        }

        $new[] = ['from' => $n['sender_name'], 'message' => $n['message']];
        $delivered[] = (string) $myId;
        $pdo->prepare('UPDATE admin_notifications SET delivered_to = :d WHERE id = :id')
            ->execute(['d' => implode(',', $delivered), 'id' => $n['id']]);
    }

    echo json_encode(['items' => $new]);
    exit;
});

$router->get('/admin/bookings/trips/create', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $buses = $pdo->query('SELECT * FROM buses ORDER BY name ASC')->fetchAll();
    $routes = $pdo->query(
        'SELECT routes.*, offices.name AS office_name
         FROM routes JOIN offices ON offices.id = routes.office_id
         WHERE routes.is_active = 1
         ORDER BY routes.origin ASC, routes.destination ASC'
    )->fetchAll();

    return View::render('admin/bookings/create-trip', [
        'pageTitle' => 'Schedule Trip — Ambasa Liner Admin',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'buses' => $buses,
        'routes' => $routes,
        'errors' => [],
        'old' => [],
    ], 'admin');
});

$router->post('/admin/bookings/trips', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $busId = (int) $request->input('bus_id');
    $routeId = (int) $request->input('route_id');
    $date = (string) $request->input('travel_date');
    $time = (string) $request->input('departure_time');
    $routeStmt = $pdo->prepare('SELECT * FROM routes WHERE id = :id AND is_active = 1');
    $routeStmt->execute(['id' => $routeId]);
    $route = $routeStmt->fetch();

    $errors = [];
    if (!$busId) $errors[] = 'Choose a bus.';
    if (!$route) $errors[] = 'Choose a valid scheduled route.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $errors[] = 'Choose a valid travel date.';
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) $errors[] = 'Choose a valid departure time.';

    if ($errors) {
        $buses = $pdo->query('SELECT * FROM buses ORDER BY name ASC')->fetchAll();
        $routes = $pdo->query(
            'SELECT routes.*, offices.name AS office_name
             FROM routes JOIN offices ON offices.id = routes.office_id
             WHERE routes.is_active = 1
             ORDER BY routes.origin ASC, routes.destination ASC'
        )->fetchAll();
        return View::render('admin/bookings/create-trip', [
            'pageTitle' => 'Schedule Trip — Ambasa Liner Admin',
            'activeNav' => 'bookings',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'buses' => $buses,
            'routes' => $routes,
            'errors' => $errors,
            'old' => $request->body,
        ], 'admin');
    }

    $pdo->prepare(
        'INSERT INTO trips (bus_id, office_id, arrival_office_id, route_id, origin, destination, travel_date, departure_time, price, status)
         VALUES (:bus_id, :office_id, :arrival_office_id, :route_id, :origin, :destination, :date, :time, :price, "scheduled")'
    )->execute([
        'bus_id' => $busId,
        'office_id' => $route['office_id'],
        'arrival_office_id' => $route['arrival_office_id'],
        'route_id' => $route['id'],
        'origin' => $route['origin'],
        'destination' => $route['destination'],
        'date' => $date,
        'time' => $time,
        'price' => $route['price'],
    ]);

    header('Location: /admin/bookings');
    exit;
});

// Manager/Admin/Superadmin: assign which bus actually runs this trip today,
// overriding the automatic rotation — booking continues normally either way.
$router->post('/admin/bookings/trips/{id}/assign-bus', function ($request, $params) use ($requireManagerTier) {
    $requireManagerTier();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $busId = (int) $request->input('bus_id');
    if ($busId) {
        Database::connection()->prepare('UPDATE trips SET bus_id = :bus_id WHERE id = :id')
            ->execute(['bus_id' => $busId, 'id' => (int) $params['id']]);
    }

    header('Location: /admin/bookings');
    exit;
});

$router->post('/admin/bookings/trips/{id}/edit', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $busId = (int) $request->input('bus_id');
    $origin = trim((string) $request->input('origin'));
    $destination = trim((string) $request->input('destination'));
    $date = (string) $request->input('travel_date');
    $time = (string) $request->input('departure_time');
    $price = (float) $request->input('price');

    if ($busId && $origin !== '' && $destination !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{2}:\d{2}$/', $time) && $price > 0) {
        Database::connection()->prepare(
            'UPDATE trips SET bus_id = :bus_id, origin = :origin, destination = :destination,
                travel_date = :date, departure_time = :time, price = :price WHERE id = :id'
        )->execute([
            'bus_id' => $busId, 'origin' => $origin, 'destination' => $destination,
            'date' => $date, 'time' => $time, 'price' => $price, 'id' => (int) $params['id'],
        ]);
    }

    header('Location: /admin/bookings');
    exit;
});

$router->post('/admin/bookings/trips/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $id = (int) $params['id'];
    $pdo->prepare('DELETE FROM trip_passengers WHERE trip_id = :id')->execute(['id' => $id]);
    // Parcels keep their own record even once the trip they rode on is gone —
    // only unlink them from it so the delete doesn't fail on the FK.
    $pdo->prepare('UPDATE parcels SET trip_id = NULL WHERE trip_id = :id')->execute(['id' => $id]);
    $pdo->prepare('DELETE FROM trip_stop_events WHERE trip_id = :id')->execute(['id' => $id]);
    $pdo->prepare('DELETE FROM trips WHERE id = :id')->execute(['id' => $id]);

    header('Location: /admin/bookings');
    exit;
});

$router->get('/admin/bookings/trip/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name, buses.total_seats, buses.seat_layout FROM trips JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $trip = $stmt->fetch();

    if (!$trip) {
        http_response_code(404);
        exit('Trip not found.');
    }

    // Free up seats whose online booking was never paid for (abandoned 15+ minutes ago).
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :id AND payment_status = 'pending' AND channel = 'online'
           AND created_at < NOW() - INTERVAL 15 MINUTE"
    )->execute(['id' => $trip['id']]);

    // Office-reserved seats that are still unpaid by 3pm on travel day (buses
    // depart 7pm) are released back to vacant so another customer, or staff
    // on behalf of one, can take them.
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :id AND payment_status = 'pending' AND channel = 'office'
           AND CONCAT(:travel_date, ' 15:00:00') <= NOW()"
    )->execute(['id' => $trip['id'], 'travel_date' => $trip['travel_date']]);

    $stmt = $pdo->prepare("SELECT * FROM trip_passengers WHERE trip_id = :id AND payment_status != 'failed' ORDER BY seat_number ASC");
    $stmt->execute(['id' => $trip['id']]);
    $passengers = $stmt->fetchAll();

    // Paid seats show yellow ("Booked"); seats only reserved (pending, no
    // payment collected yet) show grey — so staff can see at a glance which
    // seats are actually sold vs. just being held.
    $bookedSeats = [];
    $reservedSeats = [];
    foreach ($passengers as $p) {
        if ($p['payment_status'] === 'paid') {
            $bookedSeats[] = (int) $p['seat_number'];
        } else {
            $reservedSeats[] = (int) $p['seat_number'];
        }
    }
    $layout = BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']);
    $lockedSeats = array_values(array_filter(array_map('intval', explode(',', (string) $trip['locked_seats']))));

    $stopOfficesStmt = $pdo->prepare(
        'SELECT offices.id, offices.name, route_stops.price FROM route_stops JOIN offices ON offices.id = route_stops.office_id
         WHERE route_stops.route_id = :route_id ORDER BY route_stops.stop_order ASC'
    );
    $routeStmt = $pdo->prepare(
        'SELECT id FROM routes WHERE origin = :origin AND destination = :destination AND is_active = 1 ORDER BY id ASC LIMIT 1'
    );
    $routeStmt->execute(['origin' => $trip['origin'], 'destination' => $trip['destination']]);
    $routeId = (int) $routeStmt->fetchColumn();
    if (!$routeId) {
        $routeId = (int) ($trip['route_id'] ?: 0);
    }
    $stopOfficesStmt->execute(['route_id' => $routeId]);
    $stopOffices = $stopOfficesStmt->fetchAll();

    // Per-stop arrival/departure ticks for this specific run, plus how many
    // in-transit parcels are destined for each stop (so staff there know to
    // expect them and can bulk-mark them arrived once the bus pulls in).
    $eventsStmt = $pdo->prepare('SELECT office_id, arrived_at, departed_at FROM trip_stop_events WHERE trip_id = :id');
    $eventsStmt->execute(['id' => $trip['id']]);
    $stopEvents = [];
    foreach ($eventsStmt->fetchAll() as $ev) {
        $stopEvents[(int) $ev['office_id']] = $ev;
    }

    $stopParcelsStmt = $pdo->prepare("SELECT * FROM parcels WHERE trip_id = :id AND status = 'in_transit' AND destination_office_id = :office_id ORDER BY id ASC");
    foreach ($stopOffices as &$stop) {
        $stopParcelsStmt->execute(['id' => $trip['id'], 'office_id' => $stop['id']]);
        $stop['events'] = $stopEvents[(int) $stop['id']] ?? null;
        $stop['pendingParcels'] = $stopParcelsStmt->fetchAll();
    }
    unset($stop);

    // Frontdesk booking always starts at the currently logged-in office
    // location, including when selling a seat on a route from another office.
    // Staff can change the value in the input because it is only a default.
    $myOfficeId = $_SESSION['admin_office_id'] ?? null;
    $isOwnOfficeTrip = $myOfficeId && (int) $myOfficeId === (int) $trip['office_id'];
    $myOfficeName = null;
    $myOfficeLocation = null;
    if ($myOfficeId) {
        $officeStmt = $pdo->prepare('SELECT name, location FROM offices WHERE id = :id');
        $officeStmt->execute(['id' => $myOfficeId]);
        $myOffice = $officeStmt->fetch();
        if ($myOffice) {
            $myOfficeName = $myOffice['name'] ?: null;
            $myOfficeLocation = $myOffice['location'] ?: $myOfficeName;
        }
    }
    $pickupPoints = $pdo->query(
        'SELECT name FROM pickup_points WHERE is_active = 1 ORDER BY name ASC'
    )->fetchAll(PDO::FETCH_COLUMN);
    $dropoffPoints = $pdo->query(
        'SELECT name FROM pickup_points WHERE is_active = 1 ORDER BY name ASC'
    )->fetchAll(PDO::FETCH_COLUMN);
    // Same name, different fare depending on direction — e.g. "Laisamis" on
    // Nairobi→Biashara isn't priced the same as "Laisamis" on the reverse
    // route — so a route-linked point's fare wins over a general one here.
    $pickupPointFares = pickup_point_fares($trip['destination'], $routeId ?: null);

    return View::render('admin/bookings/travel-list', [
        'pageTitle' => 'Travel List — Ambasa Liner Admin',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'trip' => $trip,
        'passengers' => $passengers,
        'layout' => $layout,
        'seatLabels' => BusLayout::labels($layout),
        'booked' => $bookedSeats,
        'reserved' => $reservedSeats,
        'locked' => $lockedSeats,
        'lockedComment' => $trip['locked_seats_comment'],
        'mpesaEnabled' => Daraja::isConfigured(),
        'stopOffices' => $stopOffices,
        'pickupPoints' => $pickupPoints,
        'dropoffPoints' => $dropoffPoints,
        'pickupPointFares' => $pickupPointFares,
        'isOwnOfficeTrip' => $isOwnOfficeTrip,
        'myOfficeName' => $myOfficeName,
        'myOfficeLocation' => $myOfficeLocation,
    ], 'admin');
});

// Office staff block specific open seats from sale on this trip (mechanical
// fault, VIP hold, etc.) — replaces the full locked set each submit, so
// unticking a seat here unlocks it again.
$router->post('/admin/bookings/trip/{id}/lock-seats', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $tripId = (int) $params['id'];
    $seats = array_values(array_unique(array_map('intval', (array) $request->input('seat_number', []))));
    $comment = trim((string) $request->input('comment')) ?: null;

    Database::connection()->prepare('UPDATE trips SET locked_seats = :seats, locked_seats_comment = :comment WHERE id = :id')
        ->execute(['seats' => $seats ? implode(',', $seats) : null, 'comment' => $seats ? $comment : null, 'id' => $tripId]);

    header('Location: /admin/bookings/trip/' . $tripId);
    exit;
});

// Branded Excel travel manifest — who's on this bus before it departs: seat,
// name, phone, whether they're alighting at a stop along the way or riding
// to the final destination, and luggage.
$router->get('/admin/bookings/trip/{id}/manifest.xlsx', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name FROM trips JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $trip = $stmt->fetch();

    if (!$trip) {
        http_response_code(404);
        exit('Trip not found.');
    }

    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, offices.name AS dropoff_name
         FROM trip_passengers LEFT JOIN offices ON offices.id = trip_passengers.drop_off_office_id
         WHERE trip_id = :id AND payment_status != 'failed' ORDER BY seat_number ASC"
    );
    $stmt->execute(['id' => $trip['id']]);
    $passengers = $stmt->fetchAll();

    $rows = [];
    foreach ($passengers as $p) {
        $rows[] = [
            $p['seat_label'] ?: $p['seat_number'],
            $p['passenger_name'],
            '',
            $p['phone'] ?: '—',
            $p['dropoff_name'] ?: ('Direct to ' . $trip['destination']),
            $p['has_luggage'] ? ($p['luggage_description'] ?: 'Yes') : 'No',
            $p['payment_status'],
        ];
    }

    $title = 'AMBASA LINER — Travel Manifest';
    $subtitle = $trip['origin'] . ' to ' . $trip['destination'] . ' | ' . $trip['bus_name'] . ' | '
        . date('l, j F Y', strtotime($trip['travel_date'])) . ' | Departs ' . date('H:i', strtotime($trip['departure_time']));

    $bytes = SimpleXlsx::build($title, $subtitle, ['Seat', 'Passenger', 'Boarded (tick)', 'Phone', 'Drop-off', 'Luggage', 'Payment'], $rows);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="manifest-trip-' . $trip['id'] . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

// Branded Excel parcel manifest for the same bus run — item, receiver, and
// two blank tick columns the driver fills in by hand at each end.
$router->get('/admin/bookings/trip/{id}/parcel-manifest.xlsx', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name FROM trips JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $trip = $stmt->fetch();

    if (!$trip) {
        http_response_code(404);
        exit('Trip not found.');
    }

    $stmt = $pdo->prepare("SELECT * FROM parcels WHERE trip_id = :id AND status != 'refunded' ORDER BY id ASC");
    $stmt->execute(['id' => $trip['id']]);
    $parcels = $stmt->fetchAll();

    $rows = [];
    foreach ($parcels as $p) {
        $rows[] = [
            $p['parcel_code'], $p['item_name'], $p['recipient_name'], $p['recipient_id_number'] ?: '—', '', '',
        ];
    }

    $title = 'AMBASA LINER — Parcel Manifest';
    $subtitle = $trip['origin'] . ' to ' . $trip['destination'] . ' | ' . $trip['bus_name'] . ' | ' . date('l, j F Y', strtotime($trip['travel_date']));

    $bytes = SimpleXlsx::build($title, $subtitle,
        ['Parcel Code', 'Item', 'Receiver', 'Receiver ID', 'Driver: Received (tick)', 'Driver: Delivered to office (tick)'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="parcel-manifest-trip-' . $trip['id'] . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

// One tick (Manager or Frontdesk) at the origin office: the bus has left.
// Records the actual departure moment and pages every stop along the
// route, plus the final destination office, so they know it's on its way.
$router->post('/admin/bookings/trip/{id}/departed', function ($request, $params) use ($requireAdminTier, $notifyOfficeStaffSms) {
    $requireAdminTier();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $tripId = (int) $params['id'];

    $stmt = $pdo->prepare('SELECT * FROM trips WHERE id = :id');
    $stmt->execute(['id' => $tripId]);
    $trip = $stmt->fetch();

    if ($trip) {
        $pdo->prepare("UPDATE trips SET status = 'departed', actual_departure_at = NOW() WHERE id = :id")
            ->execute(['id' => $tripId]);

        $message = "Bus {$trip['origin']} \xE2\x86\x92 {$trip['destination']} (trip #{$tripId}) has just departed {$trip['origin']}. Expect it en route.";

        $stopsStmt = $pdo->prepare('SELECT office_id FROM route_stops WHERE route_id = :route_id AND office_id IS NOT NULL');
        $stopsStmt->execute(['route_id' => $trip['route_id'] ?: 0]);
        foreach ($stopsStmt->fetchAll(\PDO::FETCH_COLUMN) as $stopOfficeId) {
            $notifyOfficeStaffSms((int) $stopOfficeId, $message);
        }
        if ($trip['arrival_office_id']) {
            $notifyOfficeStaffSms((int) $trip['arrival_office_id'], $message);
        }
    }

    header('Location: /admin/bookings/trip/' . $tripId);
    exit;
});

// Ticked at an intermediate stop as the bus physically pulls in: records
// the arrival moment for this trip at this office and lets staff bulk-mark
// any parcels destined here as "arrived", texting each recipient to collect.
$router->post('/admin/bookings/trip/{id}/stop/{officeId}/arrived', function ($request, $params) use ($requirePermission) {
    $requirePermission('mark_departed');

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $tripId = (int) $params['id'];
    $officeId = (int) $params['officeId'];

    $pdo->prepare(
        'INSERT INTO trip_stop_events (trip_id, office_id, arrived_at) VALUES (:trip_id, :office_id, NOW())
         ON DUPLICATE KEY UPDATE arrived_at = NOW()'
    )->execute(['trip_id' => $tripId, 'office_id' => $officeId]);

    $parcelIds = array_map('intval', (array) $request->input('parcel_ids', []));
    if ($parcelIds) {
        $placeholders = implode(',', array_fill(0, count($parcelIds), '?'));
        $stmt = $pdo->prepare("SELECT * FROM parcels WHERE trip_id = ? AND destination_office_id = ? AND status = 'in_transit' AND id IN ($placeholders)");
        $stmt->execute(array_merge([$tripId, $officeId], $parcelIds));
        $parcels = $stmt->fetchAll();

        foreach ($parcels as $parcel) {
            $pdo->prepare("UPDATE parcels SET status = 'arrived' WHERE id = :id")->execute(['id' => $parcel['id']]);
            Sms::sendTemplate('parcel_arrived_sender', $parcel['sender_phone'], [
                'code' => $parcel['parcel_code'],
                'item' => $parcel['item_name'],
                'destination' => $parcel['destination'],
            ]);
            Sms::sendTemplate('parcel_arrived_recipient', $parcel['recipient_phone'], [
                'item' => $parcel['item_name'],
                'destination' => $parcel['destination'],
                'code' => $parcel['parcel_code'],
                'inquiry_phone' => setting('parcel_inquiry_phone', '0721438454'),
            ]);
        }
    }

    header('Location: /admin/bookings/trip/' . $tripId);
    exit;
});

// Ticked when the bus leaves an intermediate stop again.
$router->post('/admin/bookings/trip/{id}/stop/{officeId}/departed', function ($request, $params) use ($requirePermission) {
    $requirePermission('mark_departed');

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $pdo->prepare(
        'INSERT INTO trip_stop_events (trip_id, office_id, departed_at) VALUES (:trip_id, :office_id, NOW())
         ON DUPLICATE KEY UPDATE departed_at = NOW()'
    )->execute(['trip_id' => (int) $params['id'], 'office_id' => (int) $params['officeId']]);

    header('Location: /admin/bookings/trip/' . (int) $params['id']);
    exit;
});

// One tick from the manager: the bus has arrived and every parcel it
// carried is physically back at the office — releases them all to
// "arrived" and SMS's every sender (arrived safely) and recipient (come
// pick it up) in one action, instead of notifying parcels one by one.
$router->post('/admin/bookings/trip/{id}/arrived', function ($request, $params) use ($requireAdminTier) {
    $requireAdminTier();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $tripId = (int) $params['id'];

    $stmt = $pdo->prepare('SELECT * FROM trips WHERE id = :id');
    $stmt->execute(['id' => $tripId]);
    $trip = $stmt->fetch();

    if ($trip) {
        $pdo->prepare("UPDATE trips SET status = 'arrived' WHERE id = :id")->execute(['id' => $tripId]);

        $stmt = $pdo->prepare("SELECT * FROM parcels WHERE trip_id = :id AND status = 'in_transit'");
        $stmt->execute(['id' => $tripId]);
        $parcels = $stmt->fetchAll();

        foreach ($parcels as $parcel) {
            $pdo->prepare("UPDATE parcels SET status = 'arrived' WHERE id = :id")->execute(['id' => $parcel['id']]);
            Sms::sendTemplate('parcel_arrived_sender', $parcel['sender_phone'], [
                'code' => $parcel['parcel_code'],
                'item' => $parcel['item_name'],
                'destination' => $parcel['destination'],
            ]);
            Sms::sendTemplate('parcel_arrived_recipient', $parcel['recipient_phone'], [
                'item' => $parcel['item_name'],
                'destination' => $parcel['destination'],
                'code' => $parcel['parcel_code'],
                'inquiry_phone' => setting('parcel_inquiry_phone', '0721438454'),
            ]);
        }
    }

    header('Location: /admin/bookings/trip/' . $tripId);
    exit;
});

$router->post('/admin/bookings/trip/{id}/add', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $tripId = (int) $params['id'];
    $pdo = Database::connection();
    $accountType = $_SESSION['admin_account_type'] ?? '';
    if ($accountType === 'frontdesk') {
        $staffId = (int) ($_SESSION['admin_id'] ?? 0);
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $ticketTotalStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount_paid),0)
             FROM trip_passengers
             WHERE created_by = :staff_id AND channel = 'office'
               AND payment_status != 'failed'
               AND DATE(created_at) = CURDATE() - INTERVAL 1 DAY"
        );
        $ticketTotalStmt->execute(['staff_id' => $staffId]);
        $priorTicketSales = (float) $ticketTotalStmt->fetchColumn();

        $parcelTotalStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount_paid),0)
             FROM parcels
             WHERE recorded_by = :staff_id
               AND payment_status != 'failed'
               AND DATE(created_at) = CURDATE() - INTERVAL 1 DAY"
        );
        $parcelTotalStmt->execute(['staff_id' => $staffId]);
        $priorParcelSales = (float) $parcelTotalStmt->fetchColumn();

        if ($priorTicketSales + $priorParcelSales > 0) {
            $handoverStmt = $pdo->prepare(
                "SELECT status FROM frontdesk_sales_confirmations
                 WHERE staff_id = :staff_id
                   AND office_id = :office_id
                   AND sale_date = CURDATE() - INTERVAL 1 DAY
                 LIMIT 1"
            );
            $handoverStmt->execute(['staff_id' => $staffId, 'office_id' => $officeId]);
            $handoverStatus = $handoverStmt->fetchColumn();
            if ($handoverStatus !== 'collected') {
                http_response_code(423);
                exit('Yesterday’s sales are still uncollected. Confirm and wait for manager/admin payment collection before booking after midnight.');
            }
        }
    }
    $trip = $pdo->prepare('SELECT trips.*, buses.name AS bus_name, buses.total_seats, buses.seat_layout FROM trips JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
    $trip->execute(['id' => $tripId]);
    $trip = $trip->fetch();

    // Each seat gets its own passenger name/phone now — seat_number[],
    // passenger_name[] and phone[] from the form are parallel arrays, one
    // entry per selected seat (a family can still share a phone by typing
    // the same number in each of their seats' phone fields).
    $seatsRaw = (array) $request->input('seat_number', []);
    $namesRaw = (array) $request->input('passenger_name', []);
    $phonesRaw = (array) $request->input('phone', []);

    $seatPassengers = [];
    foreach ($seatsRaw as $i => $seatRaw) {
        $seat = (int) $seatRaw;
        $seatName = trim((string) ($namesRaw[$i] ?? ''));
        if ($seat && $seatName !== '') {
            $seatPassengers[] = ['seat' => $seat, 'name' => $seatName, 'phone' => trim((string) ($phonesRaw[$i] ?? ''))];
        }
    }
    $seats = array_values(array_unique(array_column($seatPassengers, 'seat')));
    $labels = $trip ? BusLayout::labels(BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats'])) : [];
    // The first seat's passenger is the booking's primary contact — their
    // name/phone is used for the parcel/luggage record and duplicate check.
    $name = $seatPassengers[0]['name'] ?? '';
    $phone = $seatPassengers[0]['phone'] ?? '';
    $pickupPoint = trim((string) $request->input('pickup_point')) ?: ($trip ? $trip['origin'] : '');
    $dropoffPoint = trim((string) $request->input('dropoff_point')) ?: null;
    $fareDestination = trim((string) $request->input('drop_off_office_id', ''));
    $dropOffOfficeId = null;
    $farePointId = null;
    if (str_starts_with($fareDestination, 'point_')) {
        $farePointId = (int) substr($fareDestination, 6);
    } elseif (ctype_digit($fareDestination)) {
        $dropOffOfficeId = (int) $fareDestination;
    }
    $hasLuggage = $request->input('has_luggage') ? 1 : 0;
    $luggageDesc = trim((string) $request->input('luggage_description')) ?: null;
    $hasParcel = $request->input('has_parcel') ? 1 : 0;
    $parcelDesc = trim((string) $request->input('parcel_description')) ?: null;
    $parcelWeight = $request->input('parcel_weight') !== '' && $request->input('parcel_weight') !== null ? (float) $request->input('parcel_weight') : null;
    $parcelCount = $request->input('parcel_count') !== '' && $request->input('parcel_count') !== null ? (int) $request->input('parcel_count') : null;
    $parcelPrice = $request->input('parcel_price') !== '' && $request->input('parcel_price') !== null ? (float) $request->input('parcel_price') : null;
    $paymentMethod = (string) $request->input('payment_method', 'cash');
    $paymentReference = trim((string) $request->input('payment_reference', ''));
    $bookingAction = (string) $request->input('action', 'pay');
    $amountPaid = (float) $request->input('amount_paid', 0);

    // Each stop along the route has its own fare (set on the route's stops,
    // not the trip's base price) — use it when a drop-off stop was chosen.
    $seatFare = (float) $trip['price'];
    if ($farePointId) {
        $pointFareStmt = $pdo->prepare('SELECT price FROM pickup_points WHERE id = :id AND is_active = 1');
        $pointFareStmt->execute(['id' => $farePointId]);
        $pointFare = $pointFareStmt->fetchColumn();
        if ($pointFare !== false) {
            $seatFare = (float) $pointFare;
        }
    } elseif ($dropOffOfficeId) {
        $routeStmt = $pdo->prepare(
            'SELECT id FROM routes WHERE origin = :origin AND destination = :destination AND is_active = 1 ORDER BY id ASC LIMIT 1'
        );
        $routeStmt->execute(['origin' => $trip['origin'], 'destination' => $trip['destination']]);
        $routeId = (int) $routeStmt->fetchColumn();
        if (!$routeId) {
            $routeId = (int) ($trip['route_id'] ?: 0);
        }
        $stopFareStmt = $pdo->prepare('SELECT price FROM route_stops WHERE route_id = :route_id AND office_id = :office_id');
        $stopFareStmt->execute(['route_id' => $routeId, 'office_id' => $dropOffOfficeId]);
        $stopFare = $stopFareStmt->fetchColumn();
        if ($stopFare !== false) {
            $seatFare = (float) $stopFare;
        }
    }
    $fare = $seatFare * count($seats) + (float) ($parcelPrice ?: 0);

    // "Reserve Only" holds the seats without any payment — they free up
    // again automatically at 3pm on travel day if still unpaid (see the
    // auto-release above), same as an unpaid online booking would.
    if ($bookingAction === 'reserve') {
        $amountPaid = 0;
    } elseif ($paymentMethod === 'manual' && $paymentReference !== '') {
        // A manual record means staff already confirmed payment happened
        // elsewhere (a till number, a bank transfer, a paybill SMS they read
        // themselves) — the reference is proof, so it's paid in full immediately.
        $amountPaid = $fare;
    }

    $lockedSeats = $trip ? array_map('intval', array_filter(explode(',', (string) $trip['locked_seats']))) : [];
    if (!$trip || empty($seatPassengers) || array_intersect($seats, $lockedSeats)) {
        header('Location: /admin/bookings/trip/' . $tripId);
        exit;
    }

    foreach ($seatPassengers as $sp) {
        $dupStmt = $pdo->prepare(
            "SELECT passenger_name FROM trip_passengers
             WHERE trip_id = :trip AND payment_status != 'failed'
               AND (LOWER(passenger_name) = LOWER(:name) OR (phone = :phone AND phone IS NOT NULL AND phone != ''))"
        );
        $dupStmt->execute(['trip' => $tripId, 'name' => $sp['name'], 'phone' => $sp['phone']]);
        if ($dupStmt->fetchColumn()) {
            header('Location: /admin/bookings/trip/' . $tripId . '?error=duplicate_passenger');
            exit;
        }
    }

    $groupToken = generate_receipt_number();
    $paymentStatus = $amountPaid >= $fare ? 'paid' : 'pending';
    $amountPaidPerSeat = round($amountPaid / count($seatPassengers), 2);
    $lastReceipt = $groupToken;
    $insertedRows = [];

    foreach ($seatPassengers as $i => $sp) {
        $seatLabel = $labels[$sp['seat']] ?? (string) $sp['seat'];
        $receipt = $i === 0 ? $groupToken : generate_receipt_number();
        $lastReceipt = $receipt;
        $pnr = generate_pnr();
        $rowAmount = $i === 0 ? $seatFare + (float) ($parcelPrice ?: 0) : $seatFare;

        $pdo->prepare(
            'INSERT INTO trip_passengers
                (trip_id, seat_number, seat_label, passenger_name, phone, drop_off_office_id, has_luggage, luggage_description,
                 has_parcel, parcel_description, parcel_weight_kg, parcel_count, parcel_price,
                 channel, created_by, payment_method, payment_status, amount, amount_paid, payment_reference, receipt_number, pnr, pickup_point, dropoff_point, group_token)
             VALUES
                (:trip_id, :seat, :seat_label, :name, :phone, :drop_off_office_id, :has_luggage, :luggage_desc,
                 :has_parcel, :parcel_desc, :parcel_weight, :parcel_count, :parcel_price,
                 "office", :created_by, :payment_method, :payment_status, :amount, :amount_paid, :payment_reference, :receipt, :pnr, :pickup_point, :dropoff_point, :group_token)'
        )->execute([
            'trip_id' => $tripId,
            'created_by' => $_SESSION['admin_id'] ?? null,
            'seat' => $sp['seat'],
            'seat_label' => $seatLabel,
            'name' => $sp['name'],
            'phone' => $sp['phone'] ?: null,
            'drop_off_office_id' => $dropOffOfficeId,
            'has_luggage' => $hasLuggage,
            'luggage_desc' => $luggageDesc,
            'has_parcel' => $i === 0 ? $hasParcel : 0,
            'parcel_desc' => $i === 0 ? $parcelDesc : null,
            'parcel_weight' => $i === 0 ? $parcelWeight : null,
            'parcel_count' => $i === 0 ? $parcelCount : null,
            'parcel_price' => $i === 0 ? $parcelPrice : null,
            'payment_method' => $paymentMethod,
            'payment_status' => $paymentStatus,
            'amount' => $rowAmount,
            'amount_paid' => $amountPaidPerSeat,
            'payment_reference' => $paymentMethod === 'manual' ? $paymentReference : null,
            'receipt' => $receipt,
            'pnr' => $pnr,
            'pickup_point' => $pickupPoint,
            'dropoff_point' => $dropoffPoint,
            'group_token' => $groupToken,
        ]);

        $insertedRows[] = [
            'id' => (int) $pdo->lastInsertId(),
            'name' => $sp['name'],
            'seat' => $seatLabel,
            'pnr' => $pnr,
            'amount' => $rowAmount,
        ];
    }

    if ($bookingAction === 'reserve') {
        // Held, unpaid — no STK push, no simulated payment, no ticket SMS.
        // The 3pm auto-release above will free these seats again if no
        // payment is ever recorded.
    } elseif ($paymentMethod === 'mpesa' && $phone && Daraja::isConfigured()) {
        $msisdn = preg_replace('/^0/', '254', $phone);
        $result = Daraja::stkPush($msisdn, (int) round($fare), $groupToken, 'Ambasa Liner ticket');
        if ($result['ok']) {
            $pdo->prepare('UPDATE trip_passengers SET mpesa_checkout_id = :c WHERE group_token = :g')
                ->execute(['c' => $result['checkout_request_id'], 'g' => $groupToken]);
        }
    } elseif ($paymentMethod === 'mpesa' && $phone) {
        // Daraja not configured yet — simulate an instant successful prompt so the office flow can be demoed.
        $simReceipt = 'SIM' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $pdo->prepare('UPDATE trip_passengers SET payment_status = "paid", amount_paid = amount, mpesa_receipt = :r2 WHERE group_token = :g')
            ->execute(['r2' => $simReceipt, 'g' => $groupToken]);
        foreach ($insertedRows as $row) {
            Sms::sendTemplate('ticket_mpesa_paid', $phone, [
                'name' => $row['name'], 'seat' => $row['seat'], 'origin' => $trip['origin'], 'destination' => $trip['destination'],
                'pickup' => $pickupPoint, 'travel_date' => date('d M Y', strtotime($trip['travel_date'])),
                'departure_time' => date('H:i', strtotime($trip['departure_time'])), 'pnr' => $row['pnr'],
                'booking_id' => $row['id'], 'cost' => money($row['amount']), 'receipt' => $groupToken, 'bus' => $trip['bus_name'],
            ]);
        }
    } elseif ($paymentMethod === 'manual' && $paymentStatus === 'paid' && $phone) {
        foreach ($insertedRows as $row) {
            Sms::sendTemplate('ticket_manual_paid', $phone, [
                'name' => $row['name'], 'seat' => $row['seat'], 'origin' => $trip['origin'], 'destination' => $trip['destination'],
                'pickup' => $pickupPoint, 'travel_date' => date('d M Y', strtotime($trip['travel_date'])),
                'departure_time' => date('H:i', strtotime($trip['departure_time'])), 'pnr' => $row['pnr'],
                'booking_id' => $row['id'], 'cost' => money($row['amount']), 'receipt' => $groupToken,
                'reference' => $paymentReference, 'bus' => $trip['bus_name'],
            ]);
        }
    } elseif ($paymentStatus === 'paid' && $phone) {
        foreach ($insertedRows as $row) {
            Sms::sendTemplate('ticket_cash_paid', $phone, [
                'name' => $row['name'], 'seat' => $row['seat'], 'origin' => $trip['origin'], 'destination' => $trip['destination'],
                'pickup' => $pickupPoint, 'travel_date' => date('d M Y', strtotime($trip['travel_date'])),
                'departure_time' => date('H:i', strtotime($trip['departure_time'])), 'pnr' => $row['pnr'],
                'booking_id' => $row['id'], 'cost' => money($row['amount']), 'receipt' => $groupToken, 'bus' => $trip['bus_name'],
            ]);
        }
    }

    // Stay on this page and show the printable receipt right here instead of
    // just bouncing back to a bare travel list.
    header('Location: /admin/bookings/trip/' . $tripId . '?ticket=' . $groupToken);
    exit;
});

$router->post('/admin/bookings/passenger/{id}/delete', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $pdo->prepare('DELETE FROM trip_passengers WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/bookings/trip/' . ($tripId ?: ''));
    exit;
});

// Resets just this one booking — voids its payment and frees the seat again
// (same as the automatic 3pm/15-minute release), but keeps the passenger
// row on file for the record, unlike "Remove" which deletes it outright.
// Only this seat is touched, not the rest of its group booking.
$router->post('/admin/bookings/passenger/{id}/reset', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $pdo->prepare(
        "UPDATE trip_passengers
         SET payment_status = 'failed', amount_paid = 0, mpesa_checkout_id = NULL, boarded = 0
         WHERE id = :id"
    )->execute(['id' => (int) $params['id']]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . ($tripId ?: '')));
    exit;
});

$router->post('/admin/bookings/passenger/{id}/notify', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        'SELECT trip_passengers.*, trips.origin, trips.destination, trips.departure_time, trips.id AS trip_id
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id WHERE trip_passengers.id = :id'
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $p = $stmt->fetch();

    if ($p && $p['phone']) {
        Sms::sendTemplate('trip_reminder', $p['phone'], [
            'name' => $p['passenger_name'],
            'origin' => $p['origin'],
            'destination' => $p['destination'],
            'time' => date('H:i', strtotime($p['departure_time'])),
            'seat' => $p['seat_label'],
            'receipt' => $p['receipt_number'],
        ]);
    }

    header('Location: /admin/bookings/trip/' . ($p['trip_id'] ?? ''));
    exit;
});

// Closes out a reserved (pending, unpaid) seat once the passenger actually
// pays at the office — marks it paid in full and texts the ticket, same as
// a normal walk-in sale would have.
$router->post('/admin/bookings/passenger/{id}/collect-payment', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        'SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                trips.id AS trip_id, buses.name AS bus_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         JOIN buses ON buses.id = trips.bus_id
         WHERE trip_passengers.id = :id'
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $p = $stmt->fetch();

    if ($p && $p['payment_status'] === 'pending') {
        $pdo->prepare("UPDATE trip_passengers SET payment_status = 'paid', amount_paid = amount WHERE id = :id")
            ->execute(['id' => $p['id']]);

        if ($p['phone']) {
            Sms::sendTemplate('ticket_cash_paid', $p['phone'], [
                'receipt' => $p['receipt_number'] ?? $p['group_token'],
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
                'amount' => money($p['amount']),
                'bus' => $p['bus_name'],
            ]);
        }
    }

    header('Location: /admin/bookings/trip/' . ($p['trip_id'] ?? ''));
    exit;
});

$router->post('/admin/bookings/trip/{id}/notify-all', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $tripId = (int) $params['id'];
    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        'SELECT trip_passengers.*, trips.origin, trips.destination, trips.departure_time
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.trip_id = :id AND trip_passengers.phone IS NOT NULL'
    );
    $stmt->execute(['id' => $tripId]);

    foreach ($stmt->fetchAll() as $p) {
        Sms::sendTemplate('trip_reminder', $p['phone'], [
            'name' => $p['passenger_name'],
            'origin' => $p['origin'],
            'destination' => $p['destination'],
            'time' => date('H:i', strtotime($p['departure_time'])),
            'seat' => $p['seat_label'],
            'receipt' => $p['receipt_number'] ?? '',
        ]);
    }

    header('Location: /admin/bookings/trip/' . $tripId);
    exit;
});

$router->post('/admin/bookings/passenger/{id}/board', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $pdo->prepare('UPDATE trip_passengers SET boarded = NOT boarded WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/bookings/trip/' . ($tripId ?: ''));
    exit;
});

$router->post('/admin/bookings/passenger/{id}/update', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $name = trim((string) $request->input('passenger_name'));
    $phone = trim((string) $request->input('phone'));

    if ($name !== '') {
        $pdo->prepare('UPDATE trip_passengers SET passenger_name = :name, phone = :phone WHERE id = :id')
            ->execute(['name' => $name, 'phone' => $phone ?: null, 'id' => (int) $params['id']]);
    }

    header('Location: /admin/bookings/trip/' . ($tripId ?: ''));
    exit;
});

// --- Customers: a dedicated directory of everyone who has travelled or sent/
// received a parcel with us — not buried inside Reports. --------------------

// Shared by the page and the Excel export, so the "who counts as a
// customer" definition only lives in one place.
$fetchCustomers = function (PDO $pdo, string $search): array {
    $sql =
        "SELECT name, phone, SUM(trips) trips, SUM(parcels_sent) parcels_sent, SUM(parcels_received) parcels_received,
                SUM(total_spent) total_spent, MAX(last_activity) last_activity
         FROM (
            SELECT passenger_name AS name, phone, COUNT(*) trips, 0 parcels_sent, 0 parcels_received,
                   COALESCE(SUM(amount_paid),0) total_spent, MAX(created_at) last_activity
            FROM trip_passengers WHERE payment_status != 'failed' GROUP BY passenger_name, phone

            UNION ALL

            SELECT sender_name AS name, sender_phone AS phone, 0, COUNT(*), 0,
                   COALESCE(SUM(amount_paid),0), MAX(created_at)
            FROM parcels GROUP BY sender_name, sender_phone

            UNION ALL

            SELECT recipient_name AS name, recipient_phone AS phone, 0, 0, COUNT(*), 0, MAX(created_at)
            FROM parcels GROUP BY recipient_name, recipient_phone
         ) combined"
        . ($search !== '' ? ' WHERE name LIKE :search OR phone LIKE :search' : '')
        . ' GROUP BY name, phone ORDER BY last_activity DESC LIMIT 300';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($search !== '' ? ['search' => '%' . $search . '%'] : []);

    return $stmt->fetchAll();
};

$router->get('/admin/customers', function ($request) use ($requirePermission, $fetchCustomers) {
    $requirePermission('customers');

    $search = trim((string) $request->input('q', ''));
    $customers = $fetchCustomers(Database::connection(), $search);

    return View::render('admin/customers', [
        'pageTitle' => 'Customers — Ambasa Liner Admin',
        'activeNav' => 'customers',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'customers' => $customers,
        'search' => $search,
    ], 'admin');
});

$router->get('/admin/customers/export.xlsx', function ($request) use ($requirePermission, $fetchCustomers) {
    $requirePermission('customers');

    $search = trim((string) $request->input('q', ''));
    $customers = $fetchCustomers(Database::connection(), $search);

    $rows = [];
    $totals = ['trips' => 0, 'parcels_sent' => 0, 'parcels_received' => 0, 'total_spent' => 0.0];
    foreach ($customers as $c) {
        $rows[] = [
            $c['name'], $c['phone'] ?: '—', (int) $c['trips'], (int) $c['parcels_sent'], (int) $c['parcels_received'],
            number_format((float) $c['total_spent'], 2), date('d M Y', strtotime($c['last_activity'])),
        ];
        $totals['trips'] += (int) $c['trips'];
        $totals['parcels_sent'] += (int) $c['parcels_sent'];
        $totals['parcels_received'] += (int) $c['parcels_received'];
        $totals['total_spent'] += (float) $c['total_spent'];
    }
    $rows[] = ['TOTAL', '', $totals['trips'], $totals['parcels_sent'], $totals['parcels_received'], number_format($totals['total_spent'], 2), ''];

    $bytes = SimpleXlsx::build(
        'AMBASA LINER — Customers Report',
        $search !== '' ? 'Filtered: "' . $search . '" | Generated ' . date('d M Y H:i') : 'Generated ' . date('d M Y H:i'),
        ['Name', 'Phone', 'Trips', 'Parcels Sent', 'Parcels Received', 'Total Spent (KES)', 'Last Activity'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="customers-report.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

// --- Reports: customer lists for everyone, full revenue gated by permission -

// Branded daily finance report — what actually moved today (or any chosen
// day): bookings and parcels collected by method, expenses, and the net.
$router->get('/admin/reports/finance.xlsx', function ($request) use ($requirePermission) {
    $requirePermission('reports');

    $role = $_SESSION['admin_role'] ?? 'admin';
    $permissions = $_SESSION['admin_permissions'] ?? [];
    if ($role !== 'superadmin' && !in_array('reports', $permissions, true)) {
        http_response_code(403);
        exit('Not permitted.');
    }

    $date = (string) $request->input('date', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }

    $pdo = Database::connection();

    $majorOffices = $pdo->query('SELECT id, name FROM offices WHERE is_major = 1 ORDER BY name ASC')->fetchAll();
    if (empty($majorOffices)) {
        http_response_code(400);
        exit('No major offices set up yet — mark at least one office "Major" on the Offices page first.');
    }
    $officeIds = array_column($majorOffices, 'id');
    $officeNames = array_column($majorOffices, 'name');

    // Revenue, by office and payment method (bookings collected via that office's trips).
    $byMethodStmt = $pdo->prepare(
        "SELECT trips.office_id, trip_passengers.payment_method, COALESCE(SUM(trip_passengers.amount_paid),0) collected
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status = 'paid' AND DATE(trip_passengers.created_at) = :date
         GROUP BY trips.office_id, trip_passengers.payment_method"
    );
    $byMethodStmt->execute(['date' => $date]);
    $bookingsByOfficeMethod = [];
    foreach ($byMethodStmt->fetchAll() as $row) {
        $bookingsByOfficeMethod[$row['office_id']][$row['payment_method']] = (float) $row['collected'];
    }

    // Parcels revenue, by the office the parcel was sent from.
    $parcelsStmt = $pdo->prepare(
        "SELECT origin_office_id, COALESCE(SUM(amount_paid),0) collected FROM parcels
         WHERE payment_status = 'paid' AND DATE(created_at) = :date GROUP BY origin_office_id"
    );
    $parcelsStmt->execute(['date' => $date]);
    $parcelsByOffice = [];
    foreach ($parcelsStmt->fetchAll() as $row) {
        $parcelsByOffice[$row['origin_office_id']] = (float) $row['collected'];
    }

    // Expenses, by office and category.
    $expensesStmt = $pdo->prepare(
        "SELECT office_id, category, COALESCE(SUM(amount),0) amt FROM expenses
         WHERE expense_date = :date GROUP BY office_id, category"
    );
    $expensesStmt->execute(['date' => $date]);
    $expensesByOfficeCategory = [];
    $expenseCategories = [];
    foreach ($expensesStmt->fetchAll() as $row) {
        $expensesByOfficeCategory[$row['office_id']][$row['category']] = (float) $row['amt'];
        $expenseCategories[$row['category']] = true;
    }
    $expenseCategories = array_keys($expenseCategories);
    sort($expenseCategories);

    $cashValues = [];
    $mpesaValues = [];
    $parcelsValues = [];
    foreach ($officeIds as $id) {
        $cashValues[] = $bookingsByOfficeMethod[$id]['cash'] ?? 0.0;
        $mpesaValues[] = $bookingsByOfficeMethod[$id]['mpesa'] ?? 0.0;
        $parcelsValues[] = $parcelsByOffice[$id] ?? 0.0;
    }

    $revenueRows = [
        ['Bookings — Cash', $cashValues],
        ['Bookings — M-Pesa', $mpesaValues],
        ['Parcels', $parcelsValues],
    ];
    $revenueTotals = array_fill(0, count($officeIds), 0.0);
    foreach ($revenueRows as [, $values]) {
        foreach (array_values($values) as $i => $v) {
            $revenueTotals[$i] += $v;
        }
    }

    $expenseRows = [];
    foreach ($expenseCategories as $category) {
        $values = [];
        foreach ($officeIds as $id) {
            $values[] = $expensesByOfficeCategory[$id][$category] ?? 0.0;
        }
        $expenseRows[] = [$category, $values];
    }
    $expenseTotals = array_fill(0, count($officeIds), 0.0);
    foreach ($expenseRows as [, $values]) {
        foreach (array_values($values) as $i => $v) {
            $expenseTotals[$i] += $v;
        }
    }

    $netValues = [];
    foreach ($officeIds as $i => $id) {
        $netValues[] = $revenueTotals[$i] - $expenseTotals[$i];
    }

    $bytes = SimpleXlsx::buildStatement(
        'AMBASA LINER',
        date('l, j F Y', strtotime($date)),
        $officeNames,
        [
            ['heading' => 'Revenue', 'rows' => $revenueRows, 'total_label' => 'Total Revenue', 'total_values' => $revenueTotals],
            ['heading' => 'Expenses', 'rows' => $expenseRows ?: [['(none recorded)', array_fill(0, count($officeIds), 0.0)]], 'total_label' => 'Total Expenses', 'total_values' => $expenseTotals],
        ],
        [['Net Profit (Loss)', $netValues]]
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="finance-report-' . $date . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

$router->get('/admin/reports/daily.csv', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $from = (string) $request->input('from', date('Y-m-01'));
    $to = (string) $request->input('to', date('Y-m-d'));
    $staffId = (int) $request->input('staff_id', 0);
    $officeId = (int) $request->input('office_id', 0);
    $pdo = Database::connection();

    $sql = 'SELECT admin_users.id, admin_users.name, offices.name AS office_name
            FROM admin_users LEFT JOIN offices ON offices.id = admin_users.office_id
            WHERE admin_users.account_type = "frontdesk"';
    $params = [];
    if ($staffId) { $sql .= ' AND admin_users.id = :staff_id'; $params['staff_id'] = $staffId; }
    if ($officeId) { $sql .= ' AND admin_users.office_id = :office_id'; $params['office_id'] = $officeId; }
    $sql .= ' ORDER BY offices.name ASC, admin_users.name ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="daily-user-sales-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['User', 'Office', 'Ticket Sales', 'Ticket Count', 'Parcel Sales', 'Parcel Count', 'Grand Total']);
    foreach ($stmt->fetchAll() as $staff) {
        $ticketStmt = $pdo->prepare('SELECT COALESCE(SUM(amount_paid),0) AS ticket_sales, COUNT(*) AS ticket_count FROM trip_passengers WHERE created_by = :staff_id AND channel = "office" AND payment_status != "failed" AND DATE(created_at) BETWEEN :from_date AND :to_date');
        $ticketStmt->execute(['staff_id' => $staff['id'], 'from_date' => $from, 'to_date' => $to]);
        $ticket = $ticketStmt->fetch();
        $parcelStmt = $pdo->prepare('SELECT COALESCE(SUM(amount_paid),0) AS parcel_sales, COUNT(*) AS parcel_count FROM parcels WHERE recorded_by = :staff_id AND payment_status != "failed" AND DATE(created_at) BETWEEN :from_date AND :to_date');
        $parcelStmt->execute(['staff_id' => $staff['id'], 'from_date' => $from, 'to_date' => $to]);
        $parcel = $parcelStmt->fetch();
        fputcsv($out, [
            $staff['name'], $staff['office_name'] ?: 'Not assigned',
            (float) $ticket['ticket_sales'], (int) $ticket['ticket_count'],
            (float) $parcel['parcel_sales'], (int) $parcel['parcel_count'],
            (float) $ticket['ticket_sales'] + (float) $parcel['parcel_sales'],
        ]);
    }
    fclose($out);
    exit;
});

$router->get('/admin/reports', function ($request) use ($requireAdmin, $requirePermission) {
    $accountType = $_SESSION['admin_account_type'] ?? '';
    $role = $_SESSION['admin_role'] ?? 'admin';
    $permissions = $_SESSION['admin_permissions'] ?? [];
    $officeId = (int) ($_SESSION['admin_office_id'] ?? 0) ?: null;
    $isScopedOffice = $officeId && !in_array($accountType, ['admin', 'superadmin'], true);

    if ($isScopedOffice) {
        $requireAdmin();
    } else {
        $requirePermission('reports');
    }

    $canSeeRevenue = $role === 'superadmin' || in_array('reports', $permissions, true);
    $tab = (string) $request->input('tab', 'bookings');
    if (!in_array($tab, ['bookings', 'finance', 'customers', 'expenses', 'offices', 'staff', 'buses', 'routes', 'daily', 'parcels_manifest', 'sales_collection'], true)) {
        $tab = 'bookings';
    }

    $pdo = Database::connection();

    $passengerScope = $isScopedOffice ? 'AND trips.office_id = :office_id' : '';
    $passengersStmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time, buses.name AS bus_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         JOIN buses ON buses.id = trips.bus_id
         WHERE trip_passengers.payment_status != 'failed'
           {$passengerScope}
         ORDER BY trips.travel_date DESC, trips.departure_time DESC"
    );
    $passengersStmt->execute($isScopedOffice ? ['office_id' => $officeId] : []);
    $passengers = $passengersStmt->fetchAll();

    // Visible to every admin: cash/M-Pesa actually collected (confirmed paid only).
    if ($isScopedOffice) {
        $collectedStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(tp.amount_paid),0) FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status = 'paid' AND t.office_id = :office_id"
        );
        $collectedStmt->execute(['office_id' => $officeId]);
        $collected = $collectedStmt->fetchColumn();

        $collectedOnlineStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(tp.amount_paid),0) FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status = 'paid' AND tp.channel = 'online' AND t.office_id = :office_id"
        );
        $collectedOnlineStmt->execute(['office_id' => $officeId]);
        $collectedOnline = $collectedOnlineStmt->fetchColumn();

        $collectedOfficeStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(tp.amount_paid),0) FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status = 'paid' AND tp.channel = 'office' AND t.office_id = :office_id"
        );
        $collectedOfficeStmt->execute(['office_id' => $officeId]);
        $collectedOffice = $collectedOfficeStmt->fetchColumn();
    } else {
        $collected = $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM trip_passengers WHERE payment_status = 'paid'")->fetchColumn();
        $collectedOnline = $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM trip_passengers WHERE payment_status = 'paid' AND channel = 'online'")->fetchColumn();
        $collectedOffice = $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM trip_passengers WHERE payment_status = 'paid' AND channel = 'office'")->fetchColumn();
    }

    $revenue = null;
    $customers = [];
    $expenses = [];
    $totalExpenses = 0.0;
    $offices = [];
    $staffReport = [];
    $busReport = [];
    $routeReport = [];
    $dailyStaffSales = [];
    $parcelManifest = [];
    $salesConfirmations = [];

    if ($canSeeRevenue || $isScopedOffice) {
        $revenue = [
            'total_booked' => (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM trip_passengers WHERE payment_status != 'failed'")->fetchColumn(),
            'outstanding' => (float) $pdo->query("SELECT COALESCE(SUM(amount - amount_paid),0) FROM trip_passengers WHERE payment_status = 'pending'")->fetchColumn(),
            'by_route' => $pdo->query(
                "SELECT trips.origin, trips.destination, COUNT(*) passengers, COALESCE(SUM(trip_passengers.amount_paid),0) collected
                 FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
                 WHERE trip_passengers.payment_status != 'failed'
                 GROUP BY trips.origin, trips.destination"
            )->fetchAll(),
            'by_method' => $pdo->query(
                "SELECT payment_method, COUNT(*) count, COALESCE(SUM(amount_paid),0) collected
                 FROM trip_passengers WHERE payment_status = 'paid' GROUP BY payment_method"
            )->fetchAll(),
        ];

        $customers = $pdo->query(
            "SELECT passenger_name, phone, COUNT(*) trips, COALESCE(SUM(amount_paid),0) total_spent, MAX(created_at) last_trip
             FROM trip_passengers WHERE payment_status != 'failed'
             GROUP BY passenger_name, phone
             ORDER BY total_spent DESC LIMIT 200"
        )->fetchAll();

        $expenses = $pdo->query(
            "SELECT expenses.*, offices.name AS office_name
             FROM expenses LEFT JOIN offices ON offices.id = expenses.office_id
             ORDER BY expense_date DESC, expenses.id DESC LIMIT 200"
        )->fetchAll();
        $totalExpenses = (float) $pdo->query('SELECT COALESCE(SUM(amount),0) FROM expenses')->fetchColumn();

        $offices = $pdo->query(
            "SELECT offices.id, offices.name AS office_name, COUNT(trip_passengers.id) passengers,
                    COALESCE(SUM(trip_passengers.amount_paid),0) collected,
                    COALESCE((SELECT SUM(amount) FROM expenses WHERE expenses.office_id = offices.id), 0) expenses
             FROM offices
             LEFT JOIN trips ON trips.office_id = offices.id
             LEFT JOIN trip_passengers ON trip_passengers.trip_id = trips.id AND trip_passengers.payment_status != 'failed'
             GROUP BY offices.id, offices.name
             ORDER BY offices.name ASC"
        )->fetchAll();

        $staffReport = $pdo->query(
            "SELECT admin_users.id, admin_users.name,
                    offices.name AS office_name,
                    COUNT(trip_passengers.id) bookings,
                    COALESCE(SUM(trip_passengers.amount_paid),0) collected
             FROM admin_users
             JOIN offices ON offices.id = admin_users.office_id
             LEFT JOIN trip_passengers ON trip_passengers.created_by = admin_users.id
                 AND trip_passengers.channel = 'office'
                 AND trip_passengers.payment_status != 'failed'
             WHERE admin_users.account_type = 'frontdesk'
             GROUP BY admin_users.id, admin_users.name, offices.name
             ORDER BY collected DESC, admin_users.name ASC"
        )->fetchAll();

        $busReport = $pdo->query(
            "SELECT buses.id, buses.name, buses.plate_number,
                    COUNT(DISTINCT trips.id) trips,
                    COUNT(trip_passengers.id) passengers,
                    COALESCE(SUM(trip_passengers.amount_paid),0) collected
             FROM buses
             LEFT JOIN trips ON trips.bus_id = buses.id
             LEFT JOIN trip_passengers ON trip_passengers.trip_id = trips.id
                 AND trip_passengers.payment_status != 'failed'
             GROUP BY buses.id, buses.name, buses.plate_number
             ORDER BY collected DESC, buses.name ASC"
        )->fetchAll();

        $routeReport = $pdo->query(
            "SELECT routes.id, routes.origin, routes.destination,
                    routes.price,
                    COUNT(trip_passengers.id) passengers,
                    COALESCE(SUM(trip_passengers.amount_paid),0) collected
             FROM routes
             LEFT JOIN trips ON trips.route_id = routes.id
             LEFT JOIN trip_passengers ON trip_passengers.trip_id = trips.id
                 AND trip_passengers.payment_status != 'failed'
             GROUP BY routes.id, routes.origin, routes.destination, routes.price
             ORDER BY collected DESC, routes.origin ASC, routes.destination ASC"
        )->fetchAll();

        if ($isScopedOffice) {
            $offices = $pdo->prepare(
                "SELECT offices.id, offices.name AS office_name,
                        COUNT(trip_passengers.id) passengers,
                        COALESCE(SUM(trip_passengers.amount_paid),0) collected,
                        COALESCE((SELECT SUM(amount) FROM expenses WHERE expenses.office_id = offices.id), 0) expenses
                 FROM offices
                 LEFT JOIN trips ON trips.office_id = offices.id
                 LEFT JOIN trip_passengers ON trip_passengers.trip_id = trips.id
                     AND trip_passengers.payment_status != 'failed'
                 WHERE offices.id = :office_id
                 GROUP BY offices.id, offices.name"
            );
            $offices->execute(['office_id' => $officeId]);
            $offices = $offices->fetchAll();

            $staffReportStmt = $pdo->prepare(
                "SELECT admin_users.id, admin_users.name, offices.name AS office_name,
                        COUNT(trip_passengers.id) bookings,
                        COALESCE(SUM(trip_passengers.amount_paid),0) collected
                 FROM admin_users
                 JOIN offices ON offices.id = admin_users.office_id
                 LEFT JOIN trip_passengers ON trip_passengers.created_by = admin_users.id
                     AND trip_passengers.channel = 'office'
                     AND trip_passengers.payment_status != 'failed'
                 WHERE admin_users.office_id = :office_id
                    AND admin_users.account_type = 'frontdesk'
                 GROUP BY admin_users.id, admin_users.name, offices.name
                 ORDER BY collected DESC, admin_users.name ASC"
            );
            $staffReportStmt->execute(['office_id' => $officeId]);
            $staffReport = $staffReportStmt->fetchAll();

            $busReportStmt = $pdo->prepare(
                "SELECT buses.id, buses.name, buses.plate_number,
                        COUNT(DISTINCT trips.id) trips,
                        COUNT(trip_passengers.id) passengers,
                        COALESCE(SUM(trip_passengers.amount_paid),0) collected
                 FROM buses
                 JOIN trips ON trips.bus_id = buses.id
                 LEFT JOIN trip_passengers ON trip_passengers.trip_id = trips.id
                     AND trip_passengers.payment_status != 'failed'
                 WHERE trips.office_id = :office_id
                 GROUP BY buses.id, buses.name, buses.plate_number
                 ORDER BY collected DESC, buses.name ASC"
            );
            $busReportStmt->execute(['office_id' => $officeId]);
            $busReport = $busReportStmt->fetchAll();

            $routeReportStmt = $pdo->prepare(
                "SELECT routes.id, routes.origin, routes.destination, routes.price,
                        COUNT(trip_passengers.id) passengers,
                        COALESCE(SUM(trip_passengers.amount_paid),0) collected
                 FROM routes
                 JOIN trips ON trips.route_id = routes.id
                 LEFT JOIN trip_passengers ON trip_passengers.trip_id = trips.id
                     AND trip_passengers.payment_status != 'failed'
                 WHERE trips.office_id = :office_id
                 GROUP BY routes.id, routes.origin, routes.destination, routes.price
                 ORDER BY collected DESC, routes.origin ASC, routes.destination ASC"
            );
            $routeReportStmt->execute(['office_id' => $officeId]);
            $routeReport = $routeReportStmt->fetchAll();
        }
    }

    $officeList = $canSeeRevenue ? $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll() : [];
    $selectedStaffId = (int) $request->input('staff_id', 0);
    $selectedStaff = null;
    $staffSales = [];
    if ($tab === 'staff' && $selectedStaffId) {
        $staffStmt = $pdo->prepare(
            'SELECT admin_users.id, admin_users.name, admin_users.office_id, offices.name AS office_name
             FROM admin_users LEFT JOIN offices ON offices.id = admin_users.office_id
             WHERE admin_users.id = :id AND admin_users.account_type = "frontdesk"'
        );
        $staffStmt->execute(['id' => $selectedStaffId]);
        $selectedStaff = $staffStmt->fetch() ?: null;

        if ($selectedStaff && (!$isScopedOffice || (int) ($_SESSION['admin_office_id'] ?? 0) === (int) $selectedStaff['office_id'])) {
            $salesStmt = $pdo->prepare(
                'SELECT trip_passengers.passenger_name,
                        trip_passengers.seat_label, trip_passengers.amount,
                        trip_passengers.amount_paid, trip_passengers.payment_status,
                        trip_passengers.created_at, trips.origin, trips.destination,
                        trips.travel_date
                 FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
                 WHERE trip_passengers.created_by = :staff_id
                   AND trip_passengers.channel = "office"
                   AND trip_passengers.payment_status != "failed"
                 ORDER BY trip_passengers.created_at DESC'
            );
            $salesStmt->execute(['staff_id' => $selectedStaffId]);
            $staffSales = $salesStmt->fetchAll();
        }
    }

    $fromDate = (string) $request->input('from', date('Y-m-01'));
    $toDate = (string) $request->input('to', date('Y-m-d'));
    $reportStaffId = (int) $request->input('staff_id_report', 0);
    $reportOfficeId = (int) $request->input('office_id_report', 0);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) $fromDate = date('Y-m-01');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) $toDate = date('Y-m-d');
    if ($tab === 'sales_collection') {
        $fromDate = date('Y-m-d');
        $toDate = date('Y-m-d');
    }
    if ($isScopedOffice) {
        $reportOfficeId = $officeId;
    }

    $staffFilterSql = '';
    $staffParams = [];
    if ($reportStaffId) {
        $staffFilterSql .= ' AND admin_users.id = :staff_id';
        $staffParams['staff_id'] = $reportStaffId;
    }
    if ($reportOfficeId) {
        $staffFilterSql .= ' AND admin_users.office_id = :office_id';
        $staffParams['office_id'] = $reportOfficeId;
    }

    $dailyUsers = $pdo->prepare(
        "SELECT admin_users.id, admin_users.name, offices.name AS office_name
         FROM admin_users LEFT JOIN offices ON offices.id = admin_users.office_id
         WHERE admin_users.account_type = 'frontdesk' {$staffFilterSql}
         ORDER BY offices.name ASC, admin_users.name ASC"
    );
    $dailyUsers->execute($staffParams);

    foreach ($dailyUsers->fetchAll() as $staff) {
        $staffId = (int) $staff['id'];
        $ticketStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount_paid),0) AS ticket_sales, COUNT(*) AS ticket_count
             FROM trip_passengers
             WHERE created_by = :staff_id
               AND payment_status != 'failed'
               AND DATE(created_at) BETWEEN :from_date AND :to_date"
        );
        $ticketStmt->execute([
            'staff_id' => $staffId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);
        $ticketRow = $ticketStmt->fetch();

        $parcelStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(amount_paid),0) AS parcel_sales, COUNT(*) AS parcel_count
             FROM parcels
             WHERE recorded_by = :staff_id
               AND payment_status != 'failed'
               AND DATE(created_at) BETWEEN :from_date AND :to_date"
        );
        $parcelStmt->execute([
            'staff_id' => $staffId,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]);
        $parcelRow = $parcelStmt->fetch();

        $dailyStaffSales[] = [
            'staff_id' => $staffId,
            'name' => $staff['name'],
            'office_name' => $staff['office_name'] ?: 'Not assigned',
            'ticket_count' => (int) $ticketRow['ticket_count'],
            'ticket_sales' => (float) $ticketRow['ticket_sales'],
            'parcel_count' => (int) $parcelRow['parcel_count'],
            'parcel_sales' => (float) $parcelRow['parcel_sales'],
        ];
    }

    $parcelSql = "SELECT parcels.*, offices.name AS origin_office_name,
                         recorder.name AS recorded_by_name
                  FROM parcels
                  LEFT JOIN offices ON offices.id = parcels.origin_office_id
                  LEFT JOIN admin_users recorder ON recorder.id = parcels.recorded_by
                  WHERE DATE(parcels.created_at) BETWEEN :from_date AND :to_date";
    $parcelParams = ['from_date' => $fromDate, 'to_date' => $toDate];
    if ($reportStaffId) {
        $parcelSql .= ' AND parcels.recorded_by = :staff_id';
        $parcelParams['staff_id'] = $reportStaffId;
    }
    if ($reportOfficeId) {
        $parcelSql .= ' AND parcels.origin_office_id = :office_id';
        $parcelParams['office_id'] = $reportOfficeId;
    }
    $parcelSql .= ' ORDER BY parcels.created_at DESC';
    $parcelStmt = $pdo->prepare($parcelSql);
    $parcelStmt->execute($parcelParams);
    $parcelManifest = $parcelStmt->fetchAll();

    $confirmationSql = "SELECT confirmations.*, staff.name AS staff_name, offices.name AS office_name,
                               collector.name AS collected_by_name
                        FROM frontdesk_sales_confirmations confirmations
                        LEFT JOIN admin_users staff ON staff.id = confirmations.staff_id
                        LEFT JOIN offices ON offices.id = confirmations.office_id
                        LEFT JOIN admin_users collector ON collector.id = confirmations.collected_by";
    $confirmationParams = [];
    $accountType = $_SESSION['admin_account_type'] ?? '';
    $globalRole = in_array($accountType, ['admin', 'superadmin'], true) || $role === 'superadmin';
    if (!$globalRole) {
        $confirmationSql .= ' WHERE confirmations.office_id = :office_id';
        $confirmationParams['office_id'] = (int) ($_SESSION['admin_office_id'] ?? 0);
    }
    $confirmationSql .= ' ORDER BY confirmations.sale_date DESC, confirmations.confirmed_at DESC';
    $confirmationStmt = $pdo->prepare($confirmationSql);
    $confirmationStmt->execute($confirmationParams);
    $salesConfirmations = $confirmationStmt->fetchAll();

    $officeCategoryTotals = [];
    $officeRows = [];
    if ($isScopedOffice) {
        $officeRows = [['id' => $officeId, 'name' => $pdo->query('SELECT name FROM offices WHERE id = ' . (int) $officeId)->fetchColumn() ?: 'Your Office']];
    } elseif ($reportOfficeId) {
        $officeStmt = $pdo->prepare('SELECT id, name FROM offices WHERE id = :id');
        $officeStmt->execute(['id' => $reportOfficeId]);
        $officeRows = $officeStmt->fetchAll();
    } else {
        $officeRows = $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll();
    }
    $categoryNames = ['nairobi' => 'Nairobi', 'marsabit' => 'Marsabit', 'biashara' => 'Biashara Street', 'online' => 'Online'];

    foreach ($officeRows as $officeRow) {
        $officeRowId = (int) ($officeRow['id'] ?? 0);
        $officeName = $officeRow['name'] ?? 'All offices';
        $officeCategoryTotals[$officeRowId] = ['name' => $officeName, 'categories' => []];

        foreach ($categoryNames as $categoryKey => $categoryLabel) {
            $ticketSql = "SELECT COALESCE(SUM(tp.amount_paid),0) AS sales, COUNT(*) AS count
                          FROM trip_passengers tp JOIN trips t ON t.id = tp.trip_id
                          WHERE tp.payment_status != 'failed'
                            AND DATE(tp.created_at) BETWEEN :from_date AND :to_date";
            $ticketParams = ['from_date' => $fromDate, 'to_date' => $toDate];
            if ($officeRowId) {
                $ticketSql .= ' AND t.office_id = :office_id';
                $ticketParams['office_id'] = $officeRowId;
            }
            if ($reportStaffId) {
                $ticketSql .= ' AND tp.created_by = :staff_id';
                $ticketParams['staff_id'] = $reportStaffId;
            }
            if ($categoryKey === 'nairobi') {
                $ticketSql .= " AND (t.origin LIKE '%Nairobi%' OR t.destination LIKE '%Nairobi%')";
            } elseif ($categoryKey === 'marsabit') {
                $ticketSql .= " AND (t.origin LIKE '%Marsabit%' OR t.destination LIKE '%Marsabit%')";
            } elseif ($categoryKey === 'biashara') {
                $ticketSql .= " AND (tp.pickup_point LIKE '%Biashara%' OR tp.dropoff_point LIKE '%Biashara%')";
            } elseif ($categoryKey === 'online') {
                $ticketSql .= " AND tp.channel = 'online'";
            }
            $ticketStmt = $pdo->prepare($ticketSql);
            $ticketStmt->execute($ticketParams);
            $ticket = $ticketStmt->fetch();

            $parcelSql = "SELECT COALESCE(SUM(amount_paid),0) AS sales, COUNT(*) AS count
                          FROM parcels
                          WHERE payment_status != 'failed'
                            AND DATE(created_at) BETWEEN :from_date AND :to_date";
            $parcelParams = ['from_date' => $fromDate, 'to_date' => $toDate];
            if ($officeRowId) {
                $parcelSql .= ' AND origin_office_id = :office_id';
                $parcelParams['office_id'] = $officeRowId;
            }
            if ($reportStaffId) {
                $parcelSql .= ' AND recorded_by = :staff_id';
                $parcelParams['staff_id'] = $reportStaffId;
            }
            if ($categoryKey === 'nairobi') {
                $parcelSql .= " AND (origin LIKE '%Nairobi%' OR destination LIKE '%Nairobi%')";
            } elseif ($categoryKey === 'marsabit') {
                $parcelSql .= " AND (origin LIKE '%Marsabit%' OR destination LIKE '%Marsabit%')";
            } elseif ($categoryKey === 'biashara') {
                $parcelSql .= " AND (origin LIKE '%Biashara%' OR destination LIKE '%Biashara%')";
            } elseif ($categoryKey === 'online') {
                $parcelSql .= " AND payment_method = 'mpesa'";
            }
            $parcelStmt = $pdo->prepare($parcelSql);
            $parcelStmt->execute($parcelParams);
            $parcel = $parcelStmt->fetch();

            $officeCategoryTotals[$officeRowId]['categories'][$categoryKey] = [
                'ticket_sales' => (float) $ticket['sales'],
                'ticket_count' => (int) $ticket['count'],
                'parcel_sales' => (float) $parcel['sales'],
                'parcel_count' => (int) $parcel['count'],
            ];
        }
    }

    return View::render('admin/reports', [
        'pageTitle' => 'Reports — Ambasa Liner Admin',
        'activeNav' => 'reports',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'tab' => $tab,
        'passengers' => $passengers,
        'collected' => (float) $collected,
        'collectedOnline' => (float) $collectedOnline,
        'collectedOffice' => (float) $collectedOffice,
        'canSeeRevenue' => $canSeeRevenue,
        'canViewOfficeReports' => (bool) $isScopedOffice,
        'revenue' => $revenue,
        'customers' => $customers,
        'expenses' => $expenses,
        'totalExpenses' => $totalExpenses,
        'offices' => $offices,
        'officeList' => $officeList,
        'staffReport' => $staffReport,
        'selectedStaff' => $selectedStaff,
        'staffSales' => $staffSales,
        'dailyStaffSales' => $dailyStaffSales,
        'parcelManifest' => $parcelManifest,
        'fromDate' => $fromDate,
        'toDate' => $toDate,
        'reportStaffId' => $reportStaffId,
        'reportOfficeId' => $reportOfficeId,
        'salesConfirmations' => $salesConfirmations,
        'officeCategoryTotals' => $officeCategoryTotals,
        'busReport' => $busReport,
        'routeReport' => $routeReport,
    ], 'admin');
});

$router->post('/admin/reports/sales/confirm', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $accountType = $_SESSION['admin_account_type'] ?? '';
    if (!in_array($accountType, ['frontdesk', 'manager', 'admin', 'superadmin'], true)) {
        http_response_code(403);
        exit('Forbidden');
    }

    $pdo = Database::connection();
    $staffId = (int) ($_SESSION['admin_id'] ?? 0);
    $officeId = (int) ($_SESSION['admin_office_id'] ?? 0) ?: null;
    $saleDate = (string) $request->input('sale_date', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $saleDate) || $saleDate > date('Y-m-d')) {
        $saleDate = date('Y-m-d');
    }

    $ticketStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount_paid),0)
         FROM trip_passengers
         WHERE created_by = :staff_id AND channel = 'office'
           AND payment_status != 'failed'
           AND DATE(created_at) = :sale_date"
    );
    $ticketStmt->execute(['staff_id' => $staffId, 'sale_date' => $saleDate]);
    $ticketSales = (float) $ticketStmt->fetchColumn();

    $parcelStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount_paid),0)
         FROM parcels
         WHERE recorded_by = :staff_id
           AND payment_status != 'failed'
           AND DATE(created_at) = :sale_date"
    );
    $parcelStmt->execute(['staff_id' => $staffId, 'sale_date' => $saleDate]);
    $parcelSales = (float) $parcelStmt->fetchColumn();

    $grandTotal = $ticketSales + $parcelSales;
    $pdo->prepare(
        "INSERT INTO frontdesk_sales_confirmations
         (staff_id, office_id, sale_date, ticket_sales, parcel_sales, grand_total, confirmed_at, status)
         VALUES (:staff_id, :office_id, :sale_date, :ticket_sales, :parcel_sales, :grand_total, NOW(), 'pending_collection')
         ON DUPLICATE KEY UPDATE ticket_sales = VALUES(ticket_sales), parcel_sales = VALUES(parcel_sales),
         grand_total = VALUES(grand_total), confirmed_at = NOW(),
         status = IF(status = 'collected', 'collected', 'pending_collection')"
    )->execute([
        'staff_id' => $staffId, 'office_id' => $officeId, 'sale_date' => $saleDate,
        'ticket_sales' => $ticketSales, 'parcel_sales' => $parcelSales, 'grand_total' => $grandTotal,
    ]);

    header('Location: /admin/reports?tab=daily&confirmed=1');
    exit;
});

$router->post('/admin/reports/sales/staff/{staffId}/collect', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    $role = $_SESSION['admin_role'] ?? 'admin';
    $accountType = $_SESSION['admin_account_type'] ?? '';
    if (!in_array($accountType, ['manager', 'admin', 'superadmin'], true) && $role !== 'superadmin') {
        http_response_code(403);
        exit('Only manager, admin or superadmin can collect payments.');
    }

    $pdo = Database::connection();
    $staffId = (int) $params['staffId'];
    $saleDate = (string) $request->input('sale_date', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $saleDate)) {
        $saleDate = date('Y-m-d');
    }

    $staffStmt = $pdo->prepare(
        'SELECT id, office_id FROM admin_users WHERE id = :id AND account_type = "frontdesk"'
    );
    $staffStmt->execute(['id' => $staffId]);
    $staff = $staffStmt->fetch();
    if (!$staff) {
        header('Location: /admin/reports?tab=sales_collection');
        exit;
    }

    $officeId = (int) $staff['office_id'];
    $ticketStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount_paid),0) FROM trip_passengers
         WHERE created_by = :staff_id AND channel = 'office'
           AND payment_status != 'failed' AND DATE(created_at) = :sale_date"
    );
    $ticketStmt->execute(['staff_id' => $staffId, 'sale_date' => $saleDate]);
    $ticketSales = (float) $ticketStmt->fetchColumn();

    $parcelStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount_paid),0) FROM parcels
         WHERE recorded_by = :staff_id AND payment_status != 'failed'
           AND DATE(created_at) = :sale_date"
    );
    $parcelStmt->execute(['staff_id' => $staffId, 'sale_date' => $saleDate]);
    $parcelSales = (float) $parcelStmt->fetchColumn();

    $pdo->prepare(
        "INSERT INTO frontdesk_sales_confirmations
         (staff_id, office_id, sale_date, ticket_sales, parcel_sales, grand_total, confirmed_at, collected_by, collected_at, status)
         VALUES (:staff_id, :office_id, :sale_date, :ticket_sales, :parcel_sales, :grand_total, NOW(), :collected_by, NOW(), 'collected')
         ON DUPLICATE KEY UPDATE ticket_sales = VALUES(ticket_sales), parcel_sales = VALUES(parcel_sales),
         grand_total = VALUES(grand_total), collected_by = VALUES(collected_by),
         collected_at = NOW(), status = 'collected'"
    )->execute([
        'staff_id' => $staffId,
        'office_id' => $officeId ?: null,
        'sale_date' => $saleDate,
        'ticket_sales' => $ticketSales,
        'parcel_sales' => $parcelSales,
        'grand_total' => $ticketSales + $parcelSales,
        'collected_by' => (int) $_SESSION['admin_id'],
    ]);

    header('Location: /admin/reports?tab=sales_collection&collected=1');
    exit;
});

$router->post('/admin/reports/sales/{id}/collect', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    $role = $_SESSION['admin_role'] ?? 'admin';
    $accountType = $_SESSION['admin_account_type'] ?? '';
    if (!in_array($accountType, ['manager', 'admin', 'superadmin'], true) && $role !== 'superadmin') {
        http_response_code(403);
        exit('Only manager, admin or superadmin can collect payments.');
    }

    $pdo = Database::connection();
    $confirmationId = (int) $params['id'];
    $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
    $isGlobal = in_array($accountType, ['admin', 'superadmin'], true) || $role === 'superadmin';
    $officeFilter = $isGlobal ? '' : 'AND office_id = :office_id';
    $stmt = $pdo->prepare(
        "UPDATE frontdesk_sales_confirmations
         SET status = 'collected', collected_by = :collected_by, collected_at = NOW()
         WHERE id = :id {$officeFilter} AND status = 'pending_collection'"
    );
    $paramsSql = ['id' => $confirmationId, 'collected_by' => (int) $_SESSION['admin_id']];
    if (!$isGlobal) $paramsSql['office_id'] = $officeId;
    $stmt->execute($paramsSql);

    header('Location: /admin/reports?tab=sales_collection&collected=1');
    exit;
});

$router->post('/admin/expenses', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $officeId = (int) $request->input('office_id', 0) ?: null;
    $category = trim((string) $request->input('category'));
    $description = trim((string) $request->input('description')) ?: null;
    $amount = (float) $request->input('amount');
    $date = (string) $request->input('expense_date') ?: date('Y-m-d');

    if ($category !== '' && $amount > 0) {
        Database::connection()->prepare(
            'INSERT INTO expenses (office_id, category, description, amount, expense_date, recorded_by)
             VALUES (:office_id, :category, :description, :amount, :date, :recorded_by)'
        )->execute([
            'office_id' => $officeId, 'category' => $category, 'description' => $description,
            'amount' => $amount, 'date' => $date, 'recorded_by' => $_SESSION['admin_id'],
        ]);
    }

    header('Location: /admin/reports?tab=expenses');
    exit;
});

$router->post('/admin/expenses/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare('DELETE FROM expenses WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/reports?tab=expenses');
    exit;
});

// --- Analytics: superadmin-only charts over the real trip/ticket data -------

$router->get('/admin/analytics', function () use ($requirePermission) {
    $requirePermission('analytics');

    $pdo = Database::connection();

    $revenueByDay = [];
    for ($i = 13; $i >= 0; $i--) {
        $revenueByDay[date('Y-m-d', strtotime("-{$i} days"))] = 0.0;
    }
    $rows = $pdo->query(
        "SELECT trips.travel_date AS d, COALESCE(SUM(trip_passengers.amount_paid),0) rev
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status = 'paid' AND trips.travel_date >= CURDATE() - INTERVAL 13 DAY
         GROUP BY trips.travel_date"
    )->fetchAll();
    foreach ($rows as $row) {
        if (isset($revenueByDay[$row['d']])) {
            $revenueByDay[$row['d']] = (float) $row['rev'];
        }
    }

    $topRoutes = $pdo->query(
        "SELECT trips.origin, trips.destination, COUNT(*) c
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status != 'failed'
         GROUP BY trips.origin, trips.destination ORDER BY c DESC LIMIT 6"
    )->fetchAll();
    $topRoutes = array_map(fn ($r) => ['label' => $r['origin'] . ' \u{203A} ' . $r['destination'], 'count' => (int) $r['c']], $topRoutes);

    $byMethod = $pdo->query(
        "SELECT payment_method, COUNT(*) c FROM trip_passengers WHERE payment_status = 'paid' GROUP BY payment_method ORDER BY c DESC"
    )->fetchAll();

    $byOffice = $pdo->query(
        "SELECT COALESCE(offices.name, 'Unassigned') AS office_name, COUNT(*) c
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         LEFT JOIN offices ON offices.id = trips.office_id
         WHERE trip_passengers.payment_status != 'failed'
         GROUP BY office_name ORDER BY c DESC"
    )->fetchAll();

    $totalPassengers = (int) $pdo->query("SELECT COUNT(*) FROM trip_passengers WHERE payment_status != 'failed'")->fetchColumn();
    $totalRevenue = (float) $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM trip_passengers WHERE payment_status = 'paid'")->fetchColumn();
    $avgFare = $totalPassengers > 0 ? $totalRevenue / $totalPassengers : 0;

    return View::render('admin/analytics', [
        'pageTitle' => 'Analytics — Ambasa Liner Admin',
        'activeNav' => 'analytics',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'revenueByDay' => $revenueByDay,
        'topRoutes' => $topRoutes,
        'byMethod' => $byMethod,
        'byOffice' => $byOffice,
        'totalPassengers' => $totalPassengers,
        'totalRevenue' => $totalRevenue,
        'avgFare' => $avgFare,
    ], 'admin');
});

// --- Offices: a dedicated page — create offices, see each one's staff count
// and how it's performing (passengers/revenue/expenses). --------------------

$router->get('/admin/offices', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $offices = $pdo->query(
        "SELECT offices.*,
                (SELECT COUNT(*) FROM staff_members WHERE staff_members.office_id = offices.id) AS staff_count,
                (SELECT COUNT(*) FROM admin_users WHERE admin_users.office_id = offices.id) AS admin_count,
                (SELECT COUNT(*) FROM trip_passengers
                   JOIN trips ON trips.id = trip_passengers.trip_id
                   WHERE trips.office_id = offices.id AND trip_passengers.payment_status != 'failed') AS passengers,
                (SELECT COALESCE(SUM(trip_passengers.amount_paid),0) FROM trip_passengers
                   JOIN trips ON trips.id = trip_passengers.trip_id
                   WHERE trips.office_id = offices.id AND trip_passengers.payment_status = 'paid') AS collected,
                (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expenses.office_id = offices.id) AS expenses
         FROM offices
         ORDER BY offices.name ASC"
    )->fetchAll();

    return View::render('admin/offices/index', [
        'pageTitle' => 'Offices — Ambasa Liner Admin',
        'activeNav' => 'offices',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'offices' => $offices,
    ], 'admin');
});

// --- Per-office dashboard: an office's own cashiers see only their office's
// numbers; superadmin can open any office's. -------------------------------

$router->get('/admin/offices/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $role = $_SESSION['admin_role'] ?? 'admin';
    $sessionOfficeId = $_SESSION['admin_office_id'] ?? null;
    $officeId = (int) $params['id'];
    $accountType = $_SESSION['admin_account_type'] ?? null;

    // Not for Frontdesk or Conductor — this office-overview page isn't part
    // of their portal.
    if ($role !== 'superadmin' && (
        (int) $sessionOfficeId !== $officeId || !in_array($accountType, ['manager', 'admin'], true)
    )) {
        http_response_code(403);
        echo View::render('errors/403', [
            'pageTitle' => 'Forbidden — Ambasa Liner Admin',
            'activeNav' => '',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        ], 'admin');
        exit;
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM offices WHERE id = :id');
    $stmt->execute(['id' => $officeId]);
    $office = $stmt->fetch();

    if (!$office) {
        http_response_code(404);
        exit('Office not found.');
    }

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) passengers, COALESCE(SUM(trip_passengers.amount_paid),0) collected
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trips.office_id = :office_id AND trip_passengers.payment_status != 'failed'"
    );
    $stmt->execute(['office_id' => $officeId]);
    $totals = $stmt->fetch();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE office_id = :office_id');
    $stmt->execute(['office_id' => $officeId]);
    $officeExpenses = (float) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT trips.*, buses.name AS bus_name,
                (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS seats_taken
         FROM trips JOIN buses ON buses.id = trips.bus_id
         WHERE trips.office_id = :office_id AND trips.travel_date >= CURDATE() - INTERVAL 7 DAY
         ORDER BY trips.travel_date DESC, trips.departure_time DESC LIMIT 30"
    );
    $stmt->execute(['office_id' => $officeId]);
    $trips = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT staff_members.*, professions.name AS profession_name
         FROM staff_members LEFT JOIN professions ON professions.id = staff_members.profession_id
         WHERE staff_members.office_id = :office_id ORDER BY staff_members.first_name ASC"
    );
    $stmt->execute(['office_id' => $officeId]);
    $staff = $stmt->fetchAll();

    // Only a superadmin sees the other login accounts at this office — a
    // Frontdesk/Manager/Conductor "My Office" view shouldn't list other
    // people's admin accounts.
    $officeAdmins = [];
    if ($role === 'superadmin') {
        $stmt = $pdo->prepare(
            "SELECT id, name, email FROM admin_users WHERE office_id = :office_id ORDER BY name ASC"
        );
        $stmt->execute(['office_id' => $officeId]);
        $officeAdmins = $stmt->fetchAll();
    }

    return View::render('admin/offices/show', [
        'pageTitle' => $office['name'] . ' — Ambasa Liner Admin',
        'activeNav' => 'offices',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'office' => $office,
        'staff' => $staff,
        'officeAdmins' => $officeAdmins,
        'passengers' => (int) $totals['passengers'],
        'collected' => (float) $totals['collected'],
        'expenses' => $officeExpenses,
        'trips' => $trips,
    ], 'admin');
});

// --- Fleet: superadmin-only bus management + seat labeller ------------------

$router->get('/admin/fleet', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $buses = Database::connection()->query(
        "SELECT buses.*,
                TRIM(CONCAT(driver.first_name, ' ', COALESCE(driver.last_name, ''))) AS driver_full_name,
                TRIM(CONCAT(crew.first_name, ' ', COALESCE(crew.last_name, ''))) AS crew_full_name
         FROM buses
         LEFT JOIN staff_members driver ON driver.id = buses.driver_staff_id
         LEFT JOIN staff_members crew ON crew.id = buses.crew_staff_id
         ORDER BY buses.name ASC"
    )->fetchAll();

    return View::render('admin/fleet/index', [
        'pageTitle' => 'Buses — Ambasa Liner Admin',
        'activeNav' => 'fleet',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'buses' => $buses,
    ], 'admin');
});

// A bus's driver/crew must be a real staff record already in the system —
// never free-typed "ghost" names — so both selects are sourced here.
$fetchFleetStaffLists = function (PDO $pdo): array {
    $drivers = $pdo->query(
        "SELECT * FROM staff_members WHERE profession = 'driver' AND status = 'active' ORDER BY first_name ASC"
    )->fetchAll();
    $crew = $pdo->query(
        "SELECT * FROM staff_members WHERE status = 'active' ORDER BY first_name ASC"
    )->fetchAll();

    return [$drivers, $crew];
};

$router->get('/admin/fleet/create', function () use ($requireSuperadmin, $fetchFleetStaffLists) {
    $requireSuperadmin();

    [$drivers, $crew] = $fetchFleetStaffLists(Database::connection());

    return View::render('admin/fleet/form', [
        'pageTitle' => 'Add Bus — Ambasa Liner Admin',
        'activeNav' => 'fleet',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'bus' => null,
        'drivers' => $drivers,
        'crew' => $crew,
        'errors' => [],
        'old' => [],
    ], 'admin');
});

$router->post('/admin/fleet', function ($request) use ($requireSuperadmin, $fetchFleetStaffLists) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $name = trim((string) $request->input('name'));
    $plate = trim((string) $request->input('plate_number'));
    $driverStaffId = (int) $request->input('driver_staff_id', 0) ?: null;
    $crewStaffId = (int) $request->input('crew_staff_id', 0) ?: null;
    $seatLayoutJson = (string) $request->input('seat_layout_json', '');
    $seatLayout = json_decode($seatLayoutJson, true);

    $errors = [];
    if ($name === '') {
        $errors[] = 'Bus name is required.';
    }
    if ($plate === '') {
        $errors[] = 'Plate number is required.';
    }
    if (!is_array($seatLayout) || empty($seatLayout['seats'])) {
        $errors[] = 'Build the seat layout below before saving.';
    }
    // The driver/crew must be a real, active staff record — never a free-typed name.
    if ($driverStaffId) {
        $check = $pdo->prepare("SELECT id FROM staff_members WHERE id = :id AND profession = 'driver' AND status = 'active'");
        $check->execute(['id' => $driverStaffId]);
        if (!$check->fetch()) {
            $errors[] = 'Choose a real, active driver from the list.';
        }
    }
    if ($crewStaffId) {
        $check = $pdo->prepare("SELECT id FROM staff_members WHERE id = :id AND status = 'active'");
        $check->execute(['id' => $crewStaffId]);
        if (!$check->fetch()) {
            $errors[] = 'Choose a real, active staff member for crew.';
        }
    }

    if ($errors) {
        [$drivers, $crew] = $fetchFleetStaffLists($pdo);

        return View::render('admin/fleet/form', [
            'pageTitle' => 'Add Bus — Ambasa Liner Admin',
            'activeNav' => 'fleet',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'bus' => null,
            'drivers' => $drivers,
            'crew' => $crew,
            'errors' => $errors,
            'old' => $_POST,
        ], 'admin');
    }

    $pdo->prepare(
        'INSERT INTO buses (name, plate_number, driver_staff_id, crew_staff_id, total_seats, seat_layout)
         VALUES (:name, :plate, :driver, :crew, :total_seats, :seat_layout)'
    )->execute([
        'name' => $name,
        'plate' => $plate,
        'driver' => $driverStaffId,
        'crew' => $crewStaffId,
        'total_seats' => count($seatLayout['seats']),
        'seat_layout' => json_encode($seatLayout),
    ]);

    header('Location: /admin/fleet');
    exit;
});

$router->get('/admin/fleet/{id}/edit', function ($request, $params) use ($requireSuperadmin, $fetchFleetStaffLists) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM buses WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $bus = $stmt->fetch();

    if (!$bus) {
        http_response_code(404);
        exit('Bus not found.');
    }

    [$drivers, $crew] = $fetchFleetStaffLists($pdo);

    return View::render('admin/fleet/form', [
        'pageTitle' => 'Edit Bus — Ambasa Liner Admin',
        'activeNav' => 'fleet',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'bus' => $bus,
        'drivers' => $drivers,
        'crew' => $crew,
        'errors' => [],
        'old' => [],
    ], 'admin');
});

$router->post('/admin/fleet/{id}', function ($request, $params) use ($requireSuperadmin, $fetchFleetStaffLists) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM buses WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $bus = $stmt->fetch();

    if (!$bus) {
        http_response_code(404);
        exit('Bus not found.');
    }

    $name = trim((string) $request->input('name'));
    $plate = trim((string) $request->input('plate_number'));
    $driverStaffId = (int) $request->input('driver_staff_id', 0) ?: null;
    $crewStaffId = (int) $request->input('crew_staff_id', 0) ?: null;
    $seatLayoutJson = (string) $request->input('seat_layout_json', '');
    $seatLayout = json_decode($seatLayoutJson, true);

    $errors = [];
    if ($name === '') {
        $errors[] = 'Bus name is required.';
    }
    if ($plate === '') {
        $errors[] = 'Plate number is required.';
    }
    if (!is_array($seatLayout) || empty($seatLayout['seats'])) {
        $errors[] = 'Build the seat layout below before saving.';
    }
    if ($driverStaffId) {
        $check = $pdo->prepare("SELECT id FROM staff_members WHERE id = :id AND profession = 'driver' AND status = 'active'");
        $check->execute(['id' => $driverStaffId]);
        if (!$check->fetch()) {
            $errors[] = 'Choose a real, active driver from the list.';
        }
    }
    if ($crewStaffId) {
        $check = $pdo->prepare("SELECT id FROM staff_members WHERE id = :id AND status = 'active'");
        $check->execute(['id' => $crewStaffId]);
        if (!$check->fetch()) {
            $errors[] = 'Choose a real, active staff member for crew.';
        }
    }

    if ($errors) {
        [$drivers, $crew] = $fetchFleetStaffLists($pdo);

        return View::render('admin/fleet/form', [
            'pageTitle' => 'Edit Bus — Ambasa Liner Admin',
            'activeNav' => 'fleet',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'bus' => $bus,
            'drivers' => $drivers,
            'crew' => $crew,
            'errors' => $errors,
            'old' => $_POST,
        ], 'admin');
    }

    $pdo->prepare(
        'UPDATE buses SET name = :name, plate_number = :plate, driver_staff_id = :driver, crew_staff_id = :crew,
            total_seats = :total_seats, seat_layout = :seat_layout WHERE id = :id'
    )->execute([
        'name' => $name,
        'plate' => $plate,
        'driver' => $driverStaffId,
        'crew' => $crewStaffId,
        'total_seats' => count($seatLayout['seats']),
        'seat_layout' => json_encode($seatLayout),
        'id' => $bus['id'],
    ]);

    header('Location: /admin/fleet');
    exit;
});

$router->post('/admin/fleet/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $id = (int) $params['id'];

    $inUse = $pdo->prepare(
        'SELECT (SELECT COUNT(*) FROM routes WHERE bus_id = :id1)
            + (SELECT COUNT(*) FROM route_bus_rotation WHERE bus_id = :id2)
            + (SELECT COUNT(*) FROM trips WHERE bus_id = :id3 AND travel_date >= CURDATE())'
    );
    $inUse->execute(['id1' => $id, 'id2' => $id, 'id3' => $id]);

    if ((int) $inUse->fetchColumn() > 0) {
        $_SESSION['flash_error'] = 'This bus is used by a route, rotation, or an upcoming trip — remove it from those first.';
        header('Location: /admin/fleet');
        exit;
    }

    $pdo->prepare('DELETE FROM buses WHERE id = :id')->execute(['id' => $id]);

    header('Location: /admin/fleet');
    exit;
});

// --- Routes: recurring scheduled templates (superadmin only) ---------------
// A route is "Bus A leaves <office> at <time> for <destination>, KES <price>"
// every day. database/generate_trips.php (run daily, or the button below)
// turns each active route into today's actual trips row if one doesn't exist
// yet — so the same route is always "on the move" without being re-typed.

$router->get('/admin/routes', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();
    $majorOffices = array_values(array_filter($offices, fn ($o) => (bool) $o['is_major']));
    $buses = $pdo->query('SELECT * FROM buses ORDER BY name ASC')->fetchAll();
    $routes = $pdo->query(
        'SELECT routes.*, offices.name AS office_name, buses.name AS bus_name
         FROM routes JOIN offices ON offices.id = routes.office_id JOIN buses ON buses.id = routes.bus_id
         ORDER BY routes.is_active DESC, routes.departure_time ASC'
    )->fetchAll();

    // A point tied to a specific route (route_id set) only offers itself as a
    // stop on that route; a point with no route is general-purpose and offered
    // everywhere, same as before this linking existed.
    $allPickupPoints = $pdo->query('SELECT * FROM pickup_points WHERE is_active = 1 ORDER BY town ASC, name ASC')->fetchAll();
    $globalPickupPoints = array_values(array_filter($allPickupPoints, fn ($p) => !$p['route_id']));
    $pickupPointsByRoute = [];
    foreach ($allPickupPoints as $p) {
        if ($p['route_id']) {
            $pickupPointsByRoute[(int) $p['route_id']][] = $p;
        }
    }

    $stopRows = $pdo->query(
        "SELECT route_stops.*,
                COALESCE(route_stops.stop_name, offices.name, pickup_points.name) AS stop_display_name
         FROM route_stops
         LEFT JOIN offices ON offices.id = route_stops.office_id
         LEFT JOIN pickup_points ON pickup_points.id = route_stops.pickup_point_id
         ORDER BY route_stops.route_id ASC, route_stops.stop_order ASC"
    )->fetchAll();
    $stopsByRoute = [];
    foreach ($stopRows as $stop) {
        $stopsByRoute[$stop['route_id']][] = $stop;
    }

    // Show Pickup / Drop-off Points automatically in each route's stops.
    // They are the single source of both the stop name and its directional fare.
    foreach ($routes as $route) {
        $autoPointStmt = $pdo->prepare(
            "SELECT id, name, price FROM pickup_points
             WHERE is_active = 1 AND price > 0
               AND (route_id = :route_id OR
                    (route_id IS NULL AND (
                      LOWER(:origin) LIKE CONCAT('%', LOWER(town), '%')
                      OR LOWER(:destination) LIKE CONCAT('%', LOWER(town), '%')
                    ))
                   )
             ORDER BY name ASC"
        );
        $autoPointStmt->execute([
            'route_id' => (int) $route['id'],
            'origin' => $route['origin'],
            'destination' => $route['destination'],
        ]);
        $existingPointIds = [];
        foreach ($stopsByRoute[$route['id']] ?? [] as $existingStop) {
            if (!empty($existingStop['pickup_point_id'])) {
                $existingPointIds[(int) $existingStop['pickup_point_id']] = true;
            }
        }
        $order = count($stopsByRoute[$route['id']] ?? []) + 1;
        foreach ($autoPointStmt->fetchAll() as $autoPoint) {
            $pointId = (int) $autoPoint['id'];
            if (isset($existingPointIds[$pointId])) {
                continue;
            }
            $stopsByRoute[$route['id']][] = [
                'route_id' => (int) $route['id'],
                'office_id' => null,
                'pickup_point_id' => $pointId,
                'stop_name' => $autoPoint['name'],
                'stop_display_name' => $autoPoint['name'],
                'stop_order' => $order++,
                'price' => (float) $autoPoint['price'],
            ];
        }
    }

    $rotationRows = $pdo->query(
        'SELECT route_bus_rotation.*, buses.name AS bus_name
         FROM route_bus_rotation JOIN buses ON buses.id = route_bus_rotation.bus_id
         ORDER BY route_bus_rotation.route_id ASC, route_bus_rotation.position ASC'
    )->fetchAll();
    $rotationByRoute = [];
    foreach ($rotationRows as $rotation) {
        $rotationByRoute[$rotation['route_id']][] = $rotation;
    }

    return View::render('admin/routes/index', [
        'pageTitle' => 'Routes — Ambasa Liner Admin',
        'activeNav' => 'routes',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'offices' => $offices,
        'majorOffices' => $majorOffices,
        'buses' => $buses,
        'routes' => $routes,
        'globalPickupPoints' => $globalPickupPoints,
        'pickupPointsByRoute' => $pickupPointsByRoute,
        'stopsByRoute' => $stopsByRoute,
        'rotationByRoute' => $rotationByRoute,
        'errors' => [],
    ], 'admin');
});

// Replace a route's intermediate stops with the given ordered list — called
// from both create and edit, so a route's stop list is always a clean slate
// rather than an accumulating diff.
// Each selection is "office:ID" (a real office) or "point:ID" (a named
// pickup/drop-off point, not an office) — either way priced from the origin.
$saveRouteStops = function (PDO $pdo, int $routeId, array $stopSelections, array $stopPrices): void {
    $pdo->prepare('DELETE FROM route_stops WHERE route_id = :route_id')->execute(['route_id' => $routeId]);

    if (empty(array_filter(array_map('strval', $stopSelections)))) {
        $routeRow = $pdo->prepare('SELECT origin, destination FROM routes WHERE id = :id');
        $routeRow->execute(['id' => $routeId]);
        $routeRow = $routeRow->fetch();

        if ($routeRow) {
            $pointStmt = $pdo->prepare(
                "SELECT id, name, price FROM pickup_points
                 WHERE is_active = 1 AND price > 0
                   AND (route_id = :route_id OR
                        (route_id IS NULL AND (
                          LOWER(:origin) LIKE CONCAT('%', LOWER(town), '%')
                          OR LOWER(:destination) LIKE CONCAT('%', LOWER(town), '%')
                        ))
                   )
                 ORDER BY stop_type DESC, name ASC"
            );
            $pointStmt->execute([
                'route_id' => $routeId,
                'origin' => $routeRow['origin'],
                'destination' => $routeRow['destination'],
            ]);

            $order = 1;
            foreach ($pointStmt->fetchAll() as $point) {
                $pdo->prepare(
                    'INSERT INTO route_stops (route_id, office_id, pickup_point_id, stop_name, stop_order, price)
                     VALUES (:route_id, NULL, :pickup_point_id, :stop_name, :stop_order, :price)'
                )->execute([
                    'route_id' => $routeId,
                    'pickup_point_id' => (int) $point['id'],
                    'stop_name' => $point['name'],
                    'stop_order' => $order,
                    'price' => (float) $point['price'],
                ]);
                $order++;
            }
        }
        return;
    }

    $order = 1;
    foreach ($stopSelections as $i => $selection) {
        $price = (float) ($stopPrices[$i] ?? 0);
        [$type, $id] = array_pad(explode(':', (string) $selection, 2), 2, null);
        $id = (int) $id;
        if (!$id || $price <= 0 || !in_array($type, ['office', 'point'], true)) {
            continue;
        }

        $officeId = null;
        $pickupPointId = null;
        $stopName = null;
        if ($type === 'office') {
            $officeId = $id;
            $nameStmt = $pdo->prepare('SELECT name FROM offices WHERE id = :id');
            $nameStmt->execute(['id' => $id]);
            $stopName = $nameStmt->fetchColumn() ?: null;
        } else {
            $pickupPointId = $id;
            $nameStmt = $pdo->prepare('SELECT name FROM pickup_points WHERE id = :id');
            $nameStmt->execute(['id' => $id]);
            $stopName = $nameStmt->fetchColumn() ?: null;
        }
        if (!$stopName) {
            continue;
        }

        $pdo->prepare(
            'INSERT INTO route_stops (route_id, office_id, pickup_point_id, stop_name, stop_order, price)
             VALUES (:route_id, :office_id, :pickup_point_id, :stop_name, :stop_order, :price)'
        )->execute([
            'route_id' => $routeId, 'office_id' => $officeId, 'pickup_point_id' => $pickupPointId,
            'stop_name' => $stopName, 'stop_order' => $order, 'price' => $price,
        ]);
        $order++;
    }
};

// Replace a route's bus rotation with the given ordered list of buses —
// same delete-then-reinsert pattern as $saveRouteStops. An empty list means
// the route keeps using its single fixed bus_id (no rotation).
$saveRouteRotation = function (PDO $pdo, int $routeId, array $rotationBusIds): void {
    $pdo->prepare('DELETE FROM route_bus_rotation WHERE route_id = :route_id')->execute(['route_id' => $routeId]);

    $position = 1;
    foreach ($rotationBusIds as $busId) {
        $busId = (int) $busId;
        if (!$busId) {
            continue;
        }
        $pdo->prepare(
            'INSERT INTO route_bus_rotation (route_id, bus_id, position) VALUES (:route_id, :bus_id, :position)'
        )->execute(['route_id' => $routeId, 'bus_id' => $busId, 'position' => $position]);
        $position++;
    }
};

$router->post('/admin/offices', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $location = trim((string) $request->input('location')) ?: null;
    $isMajor = $request->input('is_major') ? 1 : 0;

    if ($name !== '') {
        Database::connection()->prepare('INSERT INTO offices (name, location, is_major) VALUES (:name, :location, :is_major)')
            ->execute(['name' => $name, 'location' => $location, 'is_major' => $isMajor]);
    }

    header('Location: /admin/offices');
    exit;
});

$router->post('/admin/routes', function ($request) use ($requireSuperadmin, $saveRouteStops, $saveRouteRotation) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $officeId = (int) $request->input('office_id');
    $arrivalOfficeId = (int) $request->input('arrival_office_id', 0) ?: null;
    $busId = (int) $request->input('bus_id');
    $origin = trim((string) $request->input('origin'));
    $destination = trim((string) $request->input('destination'));
    $departureTime = trim((string) $request->input('departure_time'));
    $price = (float) $request->input('price');

    if ($officeId && $busId && $origin !== '' && $destination !== '' && $departureTime !== '' && $price > 0) {
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO routes (office_id, arrival_office_id, bus_id, origin, destination, departure_time, price, is_active)
             VALUES (:office_id, :arrival_office_id, :bus_id, :origin, :destination, :departure_time, :price, 1)'
        )->execute([
            'office_id' => $officeId, 'arrival_office_id' => $arrivalOfficeId, 'bus_id' => $busId,
            'origin' => $origin, 'destination' => $destination,
            'departure_time' => $departureTime, 'price' => $price,
        ]);

        $newRouteId = (int) $pdo->lastInsertId();
        $saveRouteStops($pdo, $newRouteId, (array) $request->input('stop_office_id', []), (array) $request->input('stop_price', []));
        $saveRouteRotation($pdo, $newRouteId, (array) $request->input('rotation_bus_id', []));
    }

    header('Location: /admin/routes');
    exit;
});

$router->post('/admin/routes/{id}/toggle', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare('UPDATE routes SET is_active = NOT is_active WHERE id = :id')
        ->execute(['id' => (int) $params['id']]);

    header('Location: /admin/routes');
    exit;
});

$router->post('/admin/routes/generate-trips', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    require BASE_PATH . '/database/generate_trips.php';
    $created = generate_trips_for_routes(Database::connection());

    header('Location: /admin/routes?generated=' . $created);
    exit;
});

$router->post('/admin/routes/{id}', function ($request, $params) use ($requireSuperadmin, $saveRouteStops, $saveRouteRotation) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $officeId = (int) $request->input('office_id');
    $arrivalOfficeId = (int) $request->input('arrival_office_id', 0) ?: null;
    $busId = (int) $request->input('bus_id');
    $origin = trim((string) $request->input('origin'));
    $destination = trim((string) $request->input('destination'));
    $departureTime = trim((string) $request->input('departure_time'));
    $price = (float) $request->input('price');
    $routeId = (int) $params['id'];

    if ($officeId && $busId && $origin !== '' && $destination !== '' && $departureTime !== '' && $price > 0) {
        $pdo = Database::connection();
        $pdo->prepare(
            'UPDATE routes SET office_id = :office_id, arrival_office_id = :arrival_office_id, bus_id = :bus_id,
                origin = :origin, destination = :destination, departure_time = :departure_time, price = :price
             WHERE id = :id'
        )->execute([
            'office_id' => $officeId, 'arrival_office_id' => $arrivalOfficeId, 'bus_id' => $busId,
            'origin' => $origin, 'destination' => $destination, 'departure_time' => $departureTime,
            'price' => $price, 'id' => $routeId,
        ]);

        $saveRouteStops($pdo, $routeId, (array) $request->input('stop_office_id', []), (array) $request->input('stop_price', []));
        $saveRouteRotation($pdo, $routeId, (array) $request->input('rotation_bus_id', []));
    }

    header('Location: /admin/routes');
    exit;
});

$router->post('/admin/routes/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare('DELETE FROM routes WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/routes');
    exit;
});

$router->post('/admin/offices/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $location = trim((string) $request->input('location')) ?: null;
    $isMajor = $request->input('is_major') ? 1 : 0;

    if ($name !== '') {
        Database::connection()->prepare('UPDATE offices SET name = :name, location = :location, is_major = :is_major WHERE id = :id')
            ->execute(['name' => $name, 'location' => $location, 'is_major' => $isMajor, 'id' => (int) $params['id']]);
    }

    header('Location: /admin/offices/' . (int) $params['id']);
    exit;
});

$router->post('/admin/offices/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $inUse = (int) $pdo->query('SELECT COUNT(*) FROM routes WHERE office_id = ' . (int) $params['id'] . ' OR arrival_office_id = ' . (int) $params['id'])->fetchColumn();

    if ($inUse === 0) {
        $pdo->prepare('DELETE FROM offices WHERE id = :id')->execute(['id' => (int) $params['id']]);
    }

    header('Location: /admin/offices');
    exit;
});

// --- Not-yet-built sections: show a coming-soon placeholder -----------------

$comingSoon = [];

foreach ($comingSoon as $key => $label) {
    $router->get("/admin/{$key}", function () use ($requireAdmin, $key, $label) {
        $requireAdmin();

        return View::render('admin/coming-soon', [
            'pageTitle' => $label . ' — Ambasa Liner Admin',
            'activeNav' => $key,
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'featureLabel' => $label,
        ], 'admin');
    });
}

// --- User management: superadmin only --------------------------------------

// Splits admin_users into the four tiers directors actually think in —
// Frontdesk, Manager, Admin, Superadmin — shared by the list page and its
// per-tier report export.
$fetchAdminTiers = function (PDO $pdo, array $allPermissions): array {
    $rows = $pdo->query(
        'SELECT admin_users.id, admin_users.name, admin_users.email, admin_users.phone, admin_users.role, admin_users.permissions,
                admin_users.account_type,
                admin_users.pin_hash IS NOT NULL AS has_pin,
                admin_users.status, admin_users.photo_path, admin_users.created_at, offices.name AS office_name
         FROM admin_users LEFT JOIN offices ON offices.id = admin_users.office_id
         ORDER BY admin_users.role = "superadmin" DESC, admin_users.created_at ASC'
    )->fetchAll();

    $tiers = ['frontdesk' => [], 'manager' => [], 'admin' => [], 'superadmin' => [], 'conductor' => []];
    foreach ($rows as $row) {
        $type = $row['account_type'] ?? 'frontdesk';
        $tiers[$type][] = $row;
    }

    return $tiers;
};

$router->get('/admin/users', function ($request) use ($requireSuperadmin, $allPermissions, $fetchAdminTiers) {
    $requireSuperadmin();

    $tiers = $fetchAdminTiers(Database::connection(), $allPermissions);

    $type = $request->input('type', '');
    $type = in_array($type, ['frontdesk', 'manager', 'admin', 'superadmin'], true) ? $type : null;

    return View::render('admin/users/index', [
        'pageTitle' => 'Admin Accounts — Ambasa Liner Admin',
        'activeNav' => 'users',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'tiers' => $tiers,
        'type' => $type,
        'currentAdminId' => $_SESSION['admin_id'],
    ], 'admin');
});

$router->get('/admin/users/export.xlsx', function ($request) use ($requireSuperadmin, $allPermissions, $fetchAdminTiers) {
    $requireSuperadmin();

    $tierLabels = ['frontdesk' => 'Frontdesk', 'manager' => 'Managers', 'admin' => 'Admins', 'superadmin' => 'Superadmin'];
    $type = $request->input('type', '');
    $type = in_array($type, ['frontdesk', 'manager', 'admin', 'superadmin'], true) ? $type : null;

    $tiers = $fetchAdminTiers(Database::connection(), $allPermissions);
    $admins = $type ? $tiers[$type] : array_merge(...array_values($tiers));

    $rows = [];
    foreach ($admins as $a) {
        $rows[] = [
            $a['name'], $a['email'] ?: '—', $a['phone'] ?: '—', $a['office_name'] ?? '—', ucfirst($a['status'] ?? 'active'),
        ];
    }

    $bytes = SimpleXlsx::build(
        'AMBASA LINER — ' . ($type ? $tierLabels[$type] : 'Admin Accounts') . ' Report',
        'Generated ' . date('d M Y H:i'),
        ['Name', 'Email', 'Phone', 'Office', 'Status'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . ($type ?: 'admin-accounts') . '-report.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

$router->get('/admin/users/create', function ($request) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();
    $buses = $pdo->query('SELECT id, name, plate_number FROM buses ORDER BY name ASC')->fetchAll();
    $lockedType = $request->input('type', '');
    $lockedType = in_array($lockedType, ['frontdesk', 'manager', 'admin', 'superadmin', 'conductor'], true) ? $lockedType : null;

    return View::render('admin/users/create', [
        'pageTitle' => 'Add Admin — Ambasa Liner Admin',
        'activeNav' => 'users',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'allPermissions' => $allPermissions,
        'offices' => $offices,
        'buses' => $buses,
        'lockedType' => $lockedType,
        'errors' => [],
        'old' => $lockedType ? ['account_type' => $lockedType] : [],
    ], 'admin');
});

$router->post('/admin/users', function ($request) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $email = trim((string) $request->input('email')) ?: null;
    $phone = trim((string) $request->input('phone'));
    $phoneSecondary = trim((string) $request->input('phone_secondary')) ?: null;
    $idNumber = trim((string) $request->input('id_number')) ?: null;
    $officeId = (int) $request->input('office_id', 0) ?: null;
    $newOfficeName = trim((string) $request->input('new_office_name'));

    // Four account-type presets replace raw permission checkboxes: Frontdesk
    // (bookings/parcels only — the baseline every admin login has — signs in
    // with a PIN texted to their phone instead of a password), Manager
    // (Frontdesk plus dashboard/analytics/reports/customers and staff SMS),
    // Admin (every permission key, shares the /admin login with Manager),
    // and Superadmin (full rights, including staff/user management and
    // settings — only an existing Superadmin can grant this).
    // Every tier is created the same way now: a temporary credential is
    // generated here and texted to the phone number — nobody types a
    // password/PIN for someone else, and no email is required at all — and
    // they're forced through an OTP + reset the first time they sign in with it.
    $accountType = in_array($request->input('account_type'), ['frontdesk', 'manager', 'admin', 'superadmin', 'conductor'], true)
        ? $request->input('account_type') : 'frontdesk';
    $role = $accountType === 'superadmin' ? 'superadmin' : 'admin';
    $permissions = match ($accountType) {
        'manager' => ['dashboard', 'analytics', 'reports', 'customers'],
        'admin', 'superadmin' => $allPermissions,
        default => [],
    };
    $isFrontdesk = in_array($accountType, ['frontdesk', 'conductor'], true);

    // "Mark bus departed" is a right of its own, not one of the four tier
    // permissions above: Manager, Admin and Superadmin have it by default
    // (every checkbox below starts ticked for them), but a Frontdesk account
    // only gets it if the superadmin explicitly ticks it for that one account.
    if ($request->input('can_mark_departed') === '1') {
        $permissions[] = 'mark_departed';
    }

    $errors = [];
    if ($name === '') {
        $errors[] = 'Full name is required.';
    }
    if ($idNumber === null) {
        $errors[] = 'ID number is required.';
    }
    if ($phone === '') {
        $errors[] = 'A phone number is required — their temporary sign-in credential and reset code are both texted there.';
    }

    $pdo = Database::connection();

    if (!$errors && $email !== null) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'That email address is not valid.';
        } else {
            $exists = $pdo->prepare('SELECT id FROM admin_users WHERE email = :email');
            $exists->execute(['email' => $email]);
            if ($exists->fetch()) {
                $errors[] = 'An admin with that email already exists.';
            }
        }
    }

    if ($errors) {
        $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();
        $buses = $pdo->query('SELECT id, name, plate_number FROM buses ORDER BY name ASC')->fetchAll();

        return View::render('admin/users/create', [
            'pageTitle' => 'Add Admin — Ambasa Liner Admin',
            'activeNav' => 'users',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'allPermissions' => $allPermissions,
            'offices' => $offices,
            'buses' => $buses,
            'lockedType' => null,
            'errors' => $errors,
            'old' => [
                'name' => $name, 'email' => $email, 'phone' => $phone, 'phone_secondary' => $phoneSecondary,
                'id_number' => $idNumber, 'account_type' => $accountType, 'office_id' => $officeId,
                'bus_id' => (int) $request->input('bus_id', 0),
            ],
        ], 'admin');
    }

    if ($newOfficeName !== '') {
        $pdo->prepare('INSERT INTO offices (name) VALUES (:name)')->execute(['name' => $newOfficeName]);
        $officeId = (int) $pdo->lastInsertId();
    }

    $idDocument = id_picture_upload($_FILES['id_document'] ?? null, 'id');
    $passport = id_picture_upload($_FILES['passport'] ?? null, 'passport');

    $pinHash = null;
    $temp = null; // the plaintext PIN or password, shown in the SMS only, never stored
    if ($isFrontdesk) {
        $temp = (string) random_int(100000, 999999);
        $pinHash = password_hash($temp, PASSWORD_BCRYPT);
    } else {
        $temp = bin2hex(random_bytes(4)); // 8-char temporary password
    }

    $stmt = $pdo->prepare(
        'INSERT INTO admin_users
            (name, email, phone, phone_secondary, id_number, id_document_path, passport_path,
             password_hash, pin_hash, must_change_password, role, account_type, office_id, permissions)
         VALUES
            (:name, :email, :phone, :phone2, :id_number, :id_doc, :passport,
             :hash, :pin_hash, 1, :role, :account_type, :office_id, :permissions)'
    );
    $stmt->execute([
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'phone2' => $phoneSecondary,
        'id_number' => $idNumber,
        'id_doc' => $idDocument,
        'passport' => $passport,
        'hash' => password_hash($isFrontdesk ? bin2hex(random_bytes(16)) : $temp, PASSWORD_BCRYPT),
        'pin_hash' => $pinHash,
        'role' => $role,
        'account_type' => $accountType,
        'office_id' => $officeId,
        'permissions' => implode(',', $permissions),
    ]);

    // A Conductor needs a staff_members row behind the scenes, since bus
    // crew assignment (buses.crew_staff_id) is keyed to staff records, not
    // admin logins — this keeps creation a single form, same as Frontdesk.
    if ($accountType === 'conductor') {
        $newAdminId = (int) $pdo->lastInsertId();
        $nameParts = preg_split('/\s+/', trim($name), 2);
        $pdo->prepare(
            'INSERT INTO staff_members (profession, first_name, last_name, phone, phone_secondary, id_number, id_document_path, email, office_id, admin_user_id)
             VALUES ("employee", :first_name, :last_name, :phone, :phone2, :id_number, :id_doc, :email, :office_id, :admin_user_id)'
        )->execute([
            'first_name' => $nameParts[0] ?? $name,
            'last_name' => $nameParts[1] ?? null,
            'phone' => $phone,
            'phone2' => $phoneSecondary,
            'id_number' => $idNumber,
            'id_doc' => $idDocument,
            'email' => $email,
            'office_id' => $officeId,
            'admin_user_id' => $newAdminId,
        ]);
        $newStaffId = (int) $pdo->lastInsertId();

        $busId = (int) $request->input('bus_id', 0) ?: null;
        if ($busId) {
            $pdo->prepare('UPDATE buses SET crew_staff_id = :staff_id WHERE id = :bus_id')
                ->execute(['staff_id' => $newStaffId, 'bus_id' => $busId]);
        }
    }

    if ($isFrontdesk) {
        Sms::send($phone, "Welcome to Ambasa Liner, {$name}. Your temporary Frontdesk PIN is {$temp}. Sign in at ambasaliners.com/staff/login — you'll be asked to verify and set your own PIN.");
    } else {
        Sms::send($phone, "Welcome to Ambasa Liner, {$name}. Your temporary password is {$temp}. Sign in at ambasaliners.com/admin — you'll be asked to verify and set your own password.");
    }

    header('Location: /admin/users');
    exit;
});

// Turns an existing staff_members HR record (Office Staff or Conductor —
// already has name, ID, phone, office on file) into a real login account,
// instead of re-typing everything into the separate "Add Admin" form.
$router->post('/admin/staff/{id}/convert', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM staff_members WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $staff = $stmt->fetch();

    if (!$staff) {
        header('Location: /admin/staff');
        exit;
    }

    if (!empty($staff['admin_user_id'])) {
        header('Location: /admin/staff/' . (int) $staff['id'] . '/edit?error=already_converted');
        exit;
    }

    $accountType = $request->input('account_type') === 'conductor' ? 'conductor' : 'frontdesk';
    $name = trim($staff['first_name'] . ' ' . ($staff['middle_name'] ? $staff['middle_name'] . ' ' : '') . $staff['last_name']);
    $temp = (string) random_int(100000, 999999);

    $pdo->prepare(
        'INSERT INTO admin_users
            (name, phone, phone_secondary, id_number, id_document_path, password_hash, pin_hash,
             must_change_password, role, account_type, office_id, permissions)
         VALUES
            (:name, :phone, :phone2, :id_number, :id_doc, :hash, :pin_hash, 1, "admin", :account_type, :office_id, "")'
    )->execute([
        'name' => $name,
        'phone' => $staff['phone'],
        'phone2' => $staff['phone_secondary'],
        'id_number' => $staff['id_number'],
        'id_doc' => $staff['id_document_path'],
        'hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT),
        'pin_hash' => password_hash($temp, PASSWORD_BCRYPT),
        'account_type' => $accountType,
        'office_id' => $staff['office_id'],
    ]);
    $newAdminId = (int) $pdo->lastInsertId();

    $pdo->prepare('UPDATE staff_members SET admin_user_id = :admin_id WHERE id = :id')
        ->execute(['admin_id' => $newAdminId, 'id' => $staff['id']]);

    $label = $accountType === 'conductor' ? 'Conductor' : 'Frontdesk';
    Sms::send(
        $staff['phone'],
        "Welcome to Ambasa Liner, {$name}. Your temporary {$label} PIN is {$temp}. Sign in at ambasaliners.com/staff/login — you'll be asked to verify and set your own PIN."
    );

    header('Location: /admin/staff/' . (int) $staff['id'] . '/edit?converted=1');
    exit;
});

$router->post('/admin/users/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $id = (int) $params['id'];

    if ($id === (int) $_SESSION['admin_id']) {
        header('Location: /admin/users');
        exit;
    }

    $stmt = Database::connection()->prepare('DELETE FROM admin_users WHERE id = :id AND role != "superadmin"');
    $stmt->execute(['id' => $id]);

    header('Location: /admin/users');
    exit;
});

$router->post('/admin/users/{id}/suspend', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $id = (int) $params['id'];
    if ($id === (int) $_SESSION['admin_id']) {
        header('Location: /admin/users');
        exit;
    }

    Database::connection()->prepare("UPDATE admin_users SET status = IF(status = 'active', 'suspended', 'active') WHERE id = :id AND role != 'superadmin'")
        ->execute(['id' => $id]);

    header('Location: /admin/users');
    exit;
});

// One-click "Message login credentials" from the account list: generates a
// fresh temporary PIN/password, texts it to the account's phone, and forces
// them through the OTP + reset flow on next sign-in — without needing to
// open the full edit form first.
$router->post('/admin/users/{id}/message-credentials', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $id = (int) $params['id'];
    $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $admin = $stmt->fetch();

    $redirect = '/admin/users' . ($request->input('type') ? '?type=' . urlencode($request->input('type')) : '');

    if (!$admin || empty($admin['phone'])) {
        header('Location: ' . $redirect . (str_contains($redirect, '?') ? '&' : '?') . 'credential_error=1');
        exit;
    }

    $isFrontdesk = $admin['role'] !== 'superadmin' && !empty($admin['pin_hash']);

    if ($isFrontdesk) {
        $temp = (string) random_int(100000, 999999);
        $pdo->prepare('UPDATE admin_users SET pin_hash = :hash, must_change_password = 1 WHERE id = :id')
            ->execute(['hash' => password_hash($temp, PASSWORD_BCRYPT), 'id' => $id]);
        Sms::send($admin['phone'], "Hi {$admin['name']}, your new temporary Ambasa Liner Frontdesk PIN is {$temp}. Sign in at ambasaliners.com/staff/login — you'll be asked to verify and set your own PIN.");
    } else {
        $temp = bin2hex(random_bytes(4));
        $pdo->prepare('UPDATE admin_users SET password_hash = :hash, must_change_password = 1 WHERE id = :id')
            ->execute(['hash' => password_hash($temp, PASSWORD_BCRYPT), 'id' => $id]);
        Sms::send($admin['phone'], "Hi {$admin['name']}, your new temporary Ambasa Liner password is {$temp}. Sign in at ambasaliners.com/admin — you'll be asked to verify and set your own password.");
    }

    header('Location: ' . $redirect . (str_contains($redirect, '?') ? '&' : '?') . 'credential_sent=1');
    exit;
});

// Lets a superadmin see exactly what another account's dashboard looks like
// (read-only in spirit — nothing here grants new rights beyond what the
// previewed account already has) without logging out of their own session.
$router->get('/admin/users/{id}/preview', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $admin = $stmt->fetch();

    if (!$admin || $admin['role'] === 'superadmin') {
        header('Location: /admin/users');
        exit;
    }

    if (empty($_SESSION['preview_original'])) {
        $_SESSION['preview_original'] = [
            'admin_id' => $_SESSION['admin_id'], 'admin_name' => $_SESSION['admin_name'],
            'admin_role' => $_SESSION['admin_role'], 'admin_office_id' => $_SESSION['admin_office_id'] ?? null,
            'admin_permissions' => $_SESSION['admin_permissions'] ?? [], 'admin_account_type' => $_SESSION['admin_account_type'] ?? null,
        ];
    }

    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_name'] = $admin['name'];
    $_SESSION['admin_role'] = $admin['role'];
    $_SESSION['admin_office_id'] = $admin['office_id'] ?? null;
    $_SESSION['admin_permissions'] = array_filter(explode(',', (string) $admin['permissions']));
    $_SESSION['admin_account_type'] = $admin['account_type'] ?? 'frontdesk';

    header('Location: ' . ($_SESSION['admin_account_type'] === 'conductor' ? '/admin/conductor' : '/admin/dashboard'));
    exit;
});

$router->get('/admin/preview/exit', function () {
    if (!empty($_SESSION['preview_original'])) {
        $orig = $_SESSION['preview_original'];
        $_SESSION['admin_id'] = $orig['admin_id'];
        $_SESSION['admin_name'] = $orig['admin_name'];
        $_SESSION['admin_role'] = $orig['admin_role'];
        $_SESSION['admin_office_id'] = $orig['admin_office_id'];
        $_SESSION['admin_permissions'] = $orig['admin_permissions'];
        $_SESSION['admin_account_type'] = $orig['admin_account_type'];
        unset($_SESSION['preview_original']);
    }

    header('Location: /admin/users');
    exit;
});

$router->get('/admin/users/{id}/edit', function ($request, $params) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $admin = $stmt->fetch();

    if (!$admin) {
        http_response_code(404);
        exit('Admin not found.');
    }

    $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();

    return View::render('admin/users/edit', [
        'pageTitle' => 'Edit Admin — Ambasa Liner Admin',
        'activeNav' => 'users',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'admin' => $admin,
        'offices' => $offices,
        'allPermissions' => $allPermissions,
        'errors' => [],
    ], 'admin');
});

$router->post('/admin/users/{id}/edit', function ($request, $params) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $id = (int) $params['id'];
    $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $admin = $stmt->fetch();

    if (!$admin) {
        http_response_code(404);
        exit('Admin not found.');
    }

    $name = trim((string) $request->input('name'));
    $email = trim((string) $request->input('email')) ?: null;
    $phone = trim((string) $request->input('phone'));
    $phoneSecondary = trim((string) $request->input('phone_secondary')) ?: null;
    $idNumber = trim((string) $request->input('id_number')) ?: null;
    $officeId = (int) $request->input('office_id', 0) ?: null;
    $accountType = in_array($request->input('account_type'), ['frontdesk', 'manager', 'admin', 'superadmin', 'conductor'], true)
        ? $request->input('account_type') : 'frontdesk';
    $permissions = match ($accountType) {
        'manager' => ['dashboard', 'analytics', 'reports', 'customers'],
        'admin', 'superadmin' => $allPermissions,
        default => [],
    };
    // Was already a superadmin and the form can't demote one (no radio for
    // it here) — keep treating it as superadmin either way.
    $promotingToSuperadmin = $admin['role'] !== 'superadmin' && $accountType === 'superadmin';
    $isFrontdesk = $admin['role'] !== 'superadmin' && in_array($accountType, ['frontdesk', 'conductor'], true);
    $resendCredential = $request->input('resend_pin') === '1';

    if ($request->input('can_mark_departed') === '1') {
        $permissions[] = 'mark_departed';
    }

    $errors = [];
    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if ($email !== null) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'That email address is not valid.';
        } else {
            $exists = $pdo->prepare('SELECT id FROM admin_users WHERE email = :email AND id != :id');
            $exists->execute(['email' => $email, 'id' => $id]);
            if ($exists->fetch()) {
                $errors[] = 'Another admin already uses that email.';
            }
        }
    }
    if ($admin['role'] !== 'superadmin' && $phone === '') {
        $errors[] = 'A phone number is required — their temporary credential and reset code are both texted there.';
    }

    if ($errors) {
        $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();

        return View::render('admin/users/edit', [
            'pageTitle' => 'Edit Admin — Ambasa Liner Admin',
            'activeNav' => 'users',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'admin' => array_merge($admin, $request->body),
            'offices' => $offices,
            'allPermissions' => $allPermissions,
            'errors' => $errors,
        ], 'admin');
    }

    $photo = photo_upload($_FILES['photo'] ?? null, 'photo') ?: $admin['photo_path'];
    $idDocument = id_picture_upload($_FILES['id_document'] ?? null, 'id') ?: $admin['id_document_path'];
    $passport = id_picture_upload($_FILES['passport'] ?? null, 'passport') ?: $admin['passport_path'];

    if ($admin['role'] === 'superadmin') {
        $pdo->prepare('UPDATE admin_users SET name = :name, email = :email, photo_path = :photo WHERE id = :id')
            ->execute(['name' => $name, 'email' => $email, 'photo' => $photo, 'id' => $id]);
    } elseif ($promotingToSuperadmin) {
        // Promoting clears office/tier-specific fields — a superadmin isn't
        // tied to one office or a limited permission list.
        $pdo->prepare(
            'UPDATE admin_users SET name = :name, email = :email, phone = :phone, phone_secondary = :phone2,
                id_number = :id_number, id_document_path = :id_doc, passport_path = :passport,
                role = "superadmin", account_type = "superadmin", office_id = NULL, permissions = NULL,
                photo_path = :photo WHERE id = :id'
        )->execute([
            'name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'phone2' => $phoneSecondary,
            'id_number' => $idNumber, 'id_doc' => $idDocument, 'passport' => $passport,
            'photo' => $photo, 'id' => $id,
        ]);
    } else {
        $pdo->prepare(
            'UPDATE admin_users SET name = :name, email = :email, phone = :phone, phone_secondary = :phone2,
                id_number = :id_number, id_document_path = :id_doc, passport_path = :passport,
                office_id = :office_id, photo_path = :photo, permissions = :permissions, account_type = :account_type WHERE id = :id'
        )->execute([
            'name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'phone2' => $phoneSecondary,
            'id_number' => $idNumber, 'id_doc' => $idDocument, 'passport' => $passport,
            'office_id' => $officeId, 'photo' => $photo,
            'permissions' => implode(',', $permissions), 'account_type' => $accountType, 'id' => $id,
        ]);
    }

    // No one ever types a new password/PIN for someone else here — a
    // "resend" always generates a fresh temporary credential, texts it, and
    // forces that person through the OTP + reset flow again on next login.
    if ($admin['role'] !== 'superadmin' && ($resendCredential || (empty($admin['pin_hash']) && $isFrontdesk))) {
        if ($isFrontdesk) {
            $temp = (string) random_int(100000, 999999);
            $pdo->prepare('UPDATE admin_users SET pin_hash = :hash, must_change_password = 1 WHERE id = :id')
                ->execute(['hash' => password_hash($temp, PASSWORD_BCRYPT), 'id' => $id]);
            Sms::send($phone, "Hi {$name}, your new temporary Ambasa Liner Frontdesk PIN is {$temp}. Sign in at ambasaliners.com/staff/login — you'll be asked to verify and set your own PIN.");
        } else {
            $temp = bin2hex(random_bytes(4));
            $pdo->prepare('UPDATE admin_users SET password_hash = :hash, must_change_password = 1 WHERE id = :id')
                ->execute(['hash' => password_hash($temp, PASSWORD_BCRYPT), 'id' => $id]);
            Sms::send($phone, "Hi {$name}, your new temporary Ambasa Liner password is {$temp}. Sign in at ambasaliners.com/admin — you'll be asked to verify and set your own password.");
        }
    }

    header('Location: /admin/users');
    exit;
});

$router->get('/admin/users/{id}/photo', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $stmt = Database::connection()->prepare('SELECT photo_path FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    ambasa_serve_photo($stmt->fetchColumn());
});

// --- Staff / Employees / Drivers: one dedicated creation page, branching by
// profession (driver, employee, admin). Driver/employee go into staff_members
// (no login); admin also creates an admin_users account with a one-time
// temporary password shown once for copying, forced to change on first login.

function staff_upload(?array $file, string $prefix): ?string
{
    return ambasa_upload($file, $prefix, ['pdf'], 'staff', 5 * 1024 * 1024);
}

/** @param string[] $allowedExt lower-case extensions without the dot */
function ambasa_upload(?array $file, string $prefix, array $allowedExt, string $subdir, int $maxBytes): ?string
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > $maxBytes) {
        return null;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        return null;
    }

    $dir = BASE_PATH . '/storage/uploads/' . $subdir;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        return null;
    }

    return $filename;
}

function photo_upload(?array $file, string $prefix): ?string
{
    return ambasa_upload($file, $prefix, ['jpg', 'jpeg', 'png', 'webp'], 'photos', 3 * 1024 * 1024);
}

function id_picture_upload(?array $file, string $prefix): ?string
{
    return ambasa_upload($file, $prefix, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], 'staff', 5 * 1024 * 1024);
}

// --- Professions: admin-defined HR categories (Driver, Cashier, ...) -------

$router->get('/admin/professions', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $professions = Database::connection()->query(
        "SELECT professions.*, (SELECT COUNT(*) FROM staff_members WHERE staff_members.profession_id = professions.id) AS people_count
         FROM professions ORDER BY name ASC"
    )->fetchAll();

    return View::render('admin/professions/index', [
        'pageTitle' => 'Professions — Ambasa Liner Admin',
        'activeNav' => 'staff',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'professions' => $professions,
    ], 'admin');
});

$router->post('/admin/professions', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $isDriver = $request->input('is_driver') ? 1 : 0;

    if ($name !== '') {
        Database::connection()->prepare('INSERT INTO professions (name, is_driver) VALUES (:name, :is_driver)')
            ->execute(['name' => $name, 'is_driver' => $isDriver]);
    }

    header('Location: /admin/professions');
    exit;
});

// --- Staff: a box per profession (+ Admins), drill in for an editable list -

$router->get('/admin/staff', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $professions = $pdo->query(
        "SELECT professions.*, (SELECT COUNT(*) FROM staff_members WHERE staff_members.profession_id = professions.id) AS people_count
         FROM professions ORDER BY name ASC"
    )->fetchAll();
    $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM admin_users WHERE role = 'admin'")->fetchColumn();

    $tempPassword = $_SESSION['flash_temp_password'] ?? null;
    $tempPasswordFor = $_SESSION['flash_temp_password_for'] ?? null;
    unset($_SESSION['flash_temp_password'], $_SESSION['flash_temp_password_for']);

    return View::render('admin/staff/index', [
        'pageTitle' => 'Staff — Ambasa Liner Admin',
        'activeNav' => 'staff',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'professions' => $professions,
        'adminCount' => $adminCount,
        'tempPassword' => $tempPassword,
        'tempPasswordFor' => $tempPasswordFor,
    ], 'admin');
});

$router->get('/admin/staff/profession/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM professions WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $profession = $stmt->fetch();

    if (!$profession) {
        http_response_code(404);
        exit('Profession not found.');
    }

    $stmt = $pdo->prepare(
        'SELECT staff_members.*, offices.name AS office_name
         FROM staff_members LEFT JOIN offices ON offices.id = staff_members.office_id
         WHERE staff_members.profession_id = :id
         ORDER BY staff_members.created_at DESC'
    );
    $stmt->execute(['id' => $profession['id']]);
    $people = $stmt->fetchAll();

    return View::render('admin/staff/profession', [
        'pageTitle' => $profession['name'] . ' — Ambasa Liner Admin',
        'activeNav' => 'staff',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'profession' => $profession,
        'people' => $people,
    ], 'admin');
});

$router->get('/admin/staff/profession/{id}/export.xlsx', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM professions WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $profession = $stmt->fetch();

    if (!$profession) {
        http_response_code(404);
        exit('Profession not found.');
    }

    $stmt = $pdo->prepare(
        'SELECT staff_members.*, offices.name AS office_name
         FROM staff_members LEFT JOIN offices ON offices.id = staff_members.office_id
         WHERE staff_members.profession_id = :id
         ORDER BY staff_members.first_name ASC'
    );
    $stmt->execute(['id' => $profession['id']]);
    $people = $stmt->fetchAll();

    $rows = [];
    foreach ($people as $s) {
        $rows[] = [
            trim($s['first_name'] . ' ' . ($s['middle_name'] ?? '') . ' ' . ($s['last_name'] ?? '')),
            $s['phone'] ?: '—', $s['email'] ?: '—', $s['id_number'] ?: '—',
            $s['office_name'] ?? '—', $s['years_experience'] !== null ? $s['years_experience'] . ' yrs' : '—',
            ucfirst($s['status']),
        ];
    }

    $bytes = SimpleXlsx::build(
        'AMBASA LINER — ' . $profession['name'] . ' Report',
        'Generated ' . date('d M Y H:i'),
        ['Name', 'Phone', 'Email', 'ID No.', 'Office', 'Experience', 'Status'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . strtolower(str_replace(' ', '-', $profession['name'])) . '-report.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

$router->get('/admin/staff/create', function ($request) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();
    $professions = $pdo->query('SELECT * FROM professions ORDER BY name ASC')->fetchAll();

    return View::render('admin/staff/create', [
        'pageTitle' => 'Add Person — Ambasa Liner Admin',
        'activeNav' => 'staff',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'offices' => $offices,
        'professions' => $professions,
        'allPermissions' => $allPermissions,
        'person' => null,
        'errors' => [],
        'old' => ['profession_id' => $request->input('profession_id')],
    ], 'admin');
});

$router->post('/admin/staff', function ($request) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $isAdminProfession = (string) $request->input('profession_id') === 'admin';
    $professionId = $isAdminProfession ? null : ((int) $request->input('profession_id') ?: null);
    $firstName = trim((string) $request->input('first_name'));
    $middleName = trim((string) $request->input('middle_name')) ?: null;
    $lastName = trim((string) $request->input('last_name')) ?: null;
    $phone = trim((string) $request->input('phone'));
    $phoneSecondary = trim((string) $request->input('phone_secondary')) ?: null;
    $idNumber = trim((string) $request->input('id_number')) ?: null;
    $officeId = (int) $request->input('office_id', 0) ?: null;
    $pdo = Database::connection();

    $errors = [];
    if (!$isAdminProfession && !$professionId) {
        $errors[] = 'Choose a profession.';
    }
    if ($firstName === '') {
        $errors[] = 'First name is required.';
    }

    if ($isAdminProfession) {
        $email = trim((string) $request->input('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email is required for an admin account (used to log in).';
        } elseif (!$errors) {
            $exists = $pdo->prepare('SELECT id FROM admin_users WHERE email = :email');
            $exists->execute(['email' => $email]);
            if ($exists->fetch()) {
                $errors[] = 'An admin with that email already exists.';
            }
        }
    } elseif ($phone === '') {
        $errors[] = 'Phone number is required.';
    }

    if ($errors) {
        $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();
        $professions = $pdo->query('SELECT * FROM professions ORDER BY name ASC')->fetchAll();

        return View::render('admin/staff/create', [
            'pageTitle' => 'Add Person — Ambasa Liner Admin',
            'activeNav' => 'staff',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'offices' => $offices,
            'professions' => $professions,
            'allPermissions' => $allPermissions,
            'person' => null,
            'errors' => $errors,
            'old' => $request->body,
        ], 'admin');
    }

    $fullName = trim(preg_replace('/\s+/', ' ', implode(' ', array_filter([$firstName, $middleName, $lastName]))));
    $photo = photo_upload($_FILES['photo'] ?? null, 'photo');

    if ($isAdminProfession) {
        $email = trim((string) $request->input('email'));
        $selected = (array) $request->input('permissions', []);
        $permissions = array_values(array_intersect($allPermissions, $selected));
        $tempPassword = substr(bin2hex(random_bytes(6)), 0, 10);

        $pdo->prepare(
            'INSERT INTO admin_users (name, email, password_hash, role, office_id, id_number, photo_path, permissions, must_change_password)
             VALUES (:name, :email, :hash, "admin", :office_id, :id_number, :photo, :permissions, 1)'
        )->execute([
            'name' => $fullName, 'email' => $email, 'hash' => password_hash($tempPassword, PASSWORD_BCRYPT),
            'office_id' => $officeId, 'id_number' => $idNumber, 'photo' => $photo, 'permissions' => implode(',', $permissions),
        ]);

        Email::send($email, 'Your Ambasa Liner admin account', "Hi {$fullName},\n\nYour login email is {$email}.\nTemporary password: {$tempPassword}\n\nYou'll be asked to set your own password on first login.");

        $_SESSION['flash_temp_password'] = $tempPassword;
        $_SESSION['flash_temp_password_for'] = $fullName . ' (' . $email . ')';
    } else {
        $stmt = $pdo->prepare('SELECT is_driver FROM professions WHERE id = :id');
        $stmt->execute(['id' => $professionId]);
        $isDriver = (bool) $stmt->fetchColumn();

        $idDocument = staff_upload($_FILES['id_document'] ?? null, 'id');
        $licenseDocument = $isDriver ? staff_upload($_FILES['license_document'] ?? null, 'license') : null;
        $yearsExperience = $isDriver ? ((int) $request->input('years_experience') ?: null) : null;
        $email = trim((string) $request->input('email')) ?: null;

        $pdo->prepare(
            'INSERT INTO staff_members
                (profession, profession_id, first_name, middle_name, last_name, phone, phone_secondary, id_number,
                 id_document_path, license_document_path, photo_path, years_experience, email, office_id)
             VALUES
                ("employee", :profession_id, :first, :middle, :last, :phone, :phone2, :id_number,
                 :id_doc, :license_doc, :photo, :years, :email, :office_id)'
        )->execute([
            'profession_id' => $professionId, 'first' => $firstName, 'middle' => $middleName, 'last' => $lastName,
            'phone' => $phone, 'phone2' => $phoneSecondary, 'id_number' => $idNumber,
            'id_doc' => $idDocument, 'license_doc' => $licenseDocument, 'photo' => $photo, 'years' => $yearsExperience,
            'email' => $email, 'office_id' => $officeId,
        ]);
    }

    header('Location: /admin/staff');
    exit;
});

$router->get('/admin/staff/{id}/edit', function ($request, $params) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM staff_members WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $person = $stmt->fetch();

    if (!$person) {
        http_response_code(404);
        exit('Person not found.');
    }

    $offices = $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll();
    $professions = $pdo->query('SELECT * FROM professions ORDER BY name ASC')->fetchAll();

    return View::render('admin/staff/edit', [
        'pageTitle' => 'Edit ' . $person['first_name'] . ' — Ambasa Liner Admin',
        'activeNav' => 'staff',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'person' => $person,
        'offices' => $offices,
        'professions' => $professions,
        'errors' => [],
    ], 'admin');
});

$router->post('/admin/staff/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM staff_members WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $person = $stmt->fetch();

    if (!$person) {
        http_response_code(404);
        exit('Person not found.');
    }

    $stmt2 = $pdo->prepare('SELECT is_driver FROM professions WHERE id = :id');
    $stmt2->execute(['id' => (int) $request->input('profession_id')]);
    $isDriver = (bool) $stmt2->fetchColumn();

    $idDocument = staff_upload($_FILES['id_document'] ?? null, 'id') ?: $person['id_document_path'];
    $licenseDocument = $isDriver ? (staff_upload($_FILES['license_document'] ?? null, 'license') ?: $person['license_document_path']) : null;
    $photo = photo_upload($_FILES['photo'] ?? null, 'photo') ?: $person['photo_path'];

    $pdo->prepare(
        'UPDATE staff_members SET
            profession_id = :profession_id, first_name = :first, middle_name = :middle, last_name = :last,
            phone = :phone, phone_secondary = :phone2, id_number = :id_number, email = :email, office_id = :office_id,
            id_document_path = :id_doc, license_document_path = :license_doc, photo_path = :photo,
            years_experience = :years
         WHERE id = :id'
    )->execute([
        'profession_id' => (int) $request->input('profession_id') ?: null,
        'first' => trim((string) $request->input('first_name')),
        'middle' => trim((string) $request->input('middle_name')) ?: null,
        'last' => trim((string) $request->input('last_name')) ?: null,
        'phone' => trim((string) $request->input('phone')),
        'phone2' => trim((string) $request->input('phone_secondary')) ?: null,
        'id_number' => trim((string) $request->input('id_number')) ?: null,
        'email' => trim((string) $request->input('email')) ?: null,
        'office_id' => (int) $request->input('office_id', 0) ?: null,
        'id_doc' => $idDocument,
        'license_doc' => $licenseDocument,
        'photo' => $photo,
        'years' => $isDriver ? ((int) $request->input('years_experience') ?: null) : null,
        'id' => $person['id'],
    ]);

    header('Location: /admin/staff/profession/' . (int) $request->input('profession_id'));
    exit;
});

$router->post('/admin/staff/{id}/suspend', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $pdo->prepare("UPDATE staff_members SET status = IF(status = 'active', 'suspended', 'active') WHERE id = :id")
        ->execute(['id' => (int) $params['id']]);

    $stmt = $pdo->prepare('SELECT profession_id FROM staff_members WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);

    header('Location: /admin/staff/profession/' . (int) $stmt->fetchColumn());
    exit;
});

$router->post('/admin/staff/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT profession_id FROM staff_members WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $professionId = $stmt->fetchColumn();

    $pdo->prepare('DELETE FROM staff_members WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/staff/profession/' . (int) $professionId);
    exit;
});

$router->get('/admin/staff/{id}/document/{field}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    $field = $params['field'] === 'license' ? 'license_document_path' : 'id_document_path';
    $stmt = Database::connection()->prepare("SELECT {$field} AS path FROM staff_members WHERE id = :id");
    $stmt->execute(['id' => (int) $params['id']]);
    $path = $stmt->fetchColumn();

    $fullPath = $path ? BASE_PATH . '/storage/uploads/staff/' . $path : null;
    if (!$path || !is_file($fullPath)) {
        http_response_code(404);
        exit('Document not found.');
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
    readfile($fullPath);
    exit;
});

$router->get('/admin/staff/{id}/photo', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $stmt = Database::connection()->prepare('SELECT photo_path FROM staff_members WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    ambasa_serve_photo($stmt->fetchColumn());
});

// --- Settings: superadmin-only danger zone. A full reset wipes the fleet's
// operational setup (offices, routes, buses, staff, and every booking/
// parcel/expense) so the real client can start configuring it from a blank
// slate — admin accounts and SMS/payment config are left untouched. ---------

// Named pickup/drop-off stops (not offices) — e.g. "Biashara Street" in
// Nairobi — offered as the pickup/drop-off choice on both booking forms.
$router->get('/admin/pickup-points', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $points = $pdo->query(
        "SELECT pickup_points.*, routes.origin AS route_origin, routes.destination AS route_destination
         FROM pickup_points LEFT JOIN routes ON routes.id = pickup_points.route_id
         ORDER BY pickup_points.town ASC, pickup_points.name ASC"
    )->fetchAll();
    $routes = $pdo->query(
        "SELECT id, origin, destination FROM routes WHERE is_active = 1 ORDER BY origin ASC, destination ASC"
    )->fetchAll();

    return View::render('admin/pickup-points', [
        'pageTitle' => 'Pickup & Drop-off Points — Ambasa Liner Admin',
        'activeNav' => 'pickup-points',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'points' => $points,
        'routes' => $routes,
    ], 'admin');
});

$router->post('/admin/pickup-points', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $town = trim((string) $request->input('town'));
    $name = trim((string) $request->input('name'));
    $price = (float) $request->input('price');
    $routeId = (int) $request->input('route_id', 0) ?: null;
    $stopType = $request->input('stop_type') === 'major' ? 'major' : 'dropoff';

    if ($town !== '' && $name !== '' && $price > 0) {
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO pickup_points (town, name, price, route_id, stop_type) VALUES (:town, :name, :price, :route_id, :stop_type)'
        )->execute(['town' => $town, 'name' => $name, 'price' => $price, 'route_id' => $routeId, 'stop_type' => $stopType]);
        $pointId = (int) $pdo->lastInsertId();

        if ($routeId) {
            $nextOrderStmt = $pdo->prepare(
                'SELECT COALESCE(MAX(stop_order), 0) + 1 FROM route_stops WHERE route_id = :route_id'
            );
            $nextOrderStmt->execute(['route_id' => $routeId]);
            $nextOrder = (int) $nextOrderStmt->fetchColumn();
            $pdo->prepare(
                'INSERT INTO route_stops (route_id, office_id, pickup_point_id, stop_name, stop_order, price)
                 VALUES (:route_id, NULL, :pickup_point_id, :stop_name, :stop_order, :price)'
            )->execute([
                'route_id' => $routeId,
                'pickup_point_id' => $pointId,
                'stop_name' => $name,
                'stop_order' => $nextOrder,
                'price' => $price,
            ]);
        }
    }

    header('Location: /admin/pickup-points');
    exit;
});

$router->post('/admin/pickup-points/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $price = (float) $request->input('price');
    $routeId = (int) $request->input('route_id', 0) ?: null;
    $stopType = $request->input('stop_type') === 'major' ? 'major' : 'dropoff';
    if ($price >= 0) {
        $pdo = Database::connection();
        $pointId = (int) $params['id'];
        $pdo->prepare('UPDATE pickup_points SET price = :price, route_id = :route_id, stop_type = :stop_type WHERE id = :id')
            ->execute(['price' => $price, 'route_id' => $routeId, 'stop_type' => $stopType, 'id' => $pointId]);

        $pdo->prepare('DELETE FROM route_stops WHERE pickup_point_id = :point_id')
            ->execute(['point_id' => $pointId]);

        if ($routeId && $price > 0) {
            $nameStmt = $pdo->prepare('SELECT name FROM pickup_points WHERE id = :id');
            $nameStmt->execute(['id' => $pointId]);
            $name = $nameStmt->fetchColumn();
            $nextOrderStmt = $pdo->prepare(
                'SELECT COALESCE(MAX(stop_order), 0) + 1 FROM route_stops WHERE route_id = :route_id'
            );
            $nextOrderStmt->execute(['route_id' => $routeId]);
            $nextOrder = (int) $nextOrderStmt->fetchColumn();
            $pdo->prepare(
                'INSERT INTO route_stops (route_id, office_id, pickup_point_id, stop_name, stop_order, price)
                 VALUES (:route_id, NULL, :pickup_point_id, :stop_name, :stop_order, :price)'
            )->execute([
                'route_id' => $routeId,
                'pickup_point_id' => $pointId,
                'stop_name' => $name,
                'stop_order' => $nextOrder,
                'price' => $price,
            ]);
        }
    }

    header('Location: /admin/pickup-points');
    exit;
});

$router->post('/admin/pickup-points/{id}/toggle', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare('UPDATE pickup_points SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id')
        ->execute(['id' => (int) $params['id']]);

    header('Location: /admin/pickup-points');
    exit;
});

$router->post('/admin/pickup-points/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare('DELETE FROM pickup_points WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/pickup-points');
    exit;
});

$router->get('/admin/settings', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    return View::render('admin/settings', [
        'pageTitle' => 'Settings — Ambasa Liner Admin',
        'activeNav' => 'settings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'onlineBookingEnabled' => online_booking_enabled(),
        'googleSiteVerification' => setting('google_site_verification', ''),
        'contactNotifyPhone' => setting('contact_notify_phone', ''),
        'parcelInquiryPhone' => setting('parcel_inquiry_phone', '0721438454'),
    ], 'admin');
});

// One switch: turn online booking off and the public site shows "Coming
// Soon" instead of the booking flow — used when the fleet isn't ready to
// take real bookings yet (e.g. still being set up for a new client).
$router->post('/admin/settings/online-booking', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    set_setting('online_booking_enabled', $request->input('enabled') === '1' ? '1' : '0');

    header('Location: /admin/settings');
    exit;
});

$router->post('/admin/settings/google-site-verification', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    set_setting('google_site_verification', trim((string) $request->input('code')));

    header('Location: /admin/settings?saved=gsc');
    exit;
});

$router->post('/admin/settings/contact-notify-phone', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    set_setting('contact_notify_phone', trim((string) $request->input('phone')));

    header('Location: /admin/settings?saved=contact');
    exit;
});

$router->post('/admin/settings/parcel-inquiry-phone', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    set_setting('parcel_inquiry_phone', trim((string) $request->input('phone')) ?: '0721438454');

    header('Location: /admin/settings?saved=parcel');
    exit;
});

$router->post('/admin/settings/reset', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    if (trim((string) $request->input('confirm')) !== 'RESET EVERYTHING') {
        header('Location: /admin/settings?error=confirm_mismatch');
        exit;
    }

    $pdo = Database::connection();
    $pdo->beginTransaction();
    try {
        // Detach admin accounts from offices first — offices are about to be
        // deleted, and accounts themselves must survive the reset.
        $pdo->exec('UPDATE admin_users SET office_id = NULL');

        foreach ([
            'trip_passengers', 'parcels', 'expenses', 'route_bus_rotation',
            'route_stops', 'trips', 'routes', 'staff_members', 'buses', 'offices',
        ] as $table) {
            $pdo->exec("DELETE FROM {$table}");
        }

        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        header('Location: /admin/settings?error=reset_failed');
        exit;
    }

    // The admin performing the reset may have just had their own office
    // detached — clear it from the session so nothing stale lingers.
    $_SESSION['admin_office_id'] = null;

    header('Location: /admin/settings?reset=done');
    exit;
});

// --- SMS Templates: every outgoing SMS body, editable without touching code.
// Templates are keyed (e.g. 'ticket_booked') and looked up by Sms::sendTemplate()
// at send time, so editing one here changes every future message of that kind. --

// --- Staff SMS: Admins and Managers (not Frontdesk) can message their
// employees — drivers and any other profession — by profession or all at
// once. Separate from customer-facing templates/broadcast above. ----------

$router->get('/admin/staff/sms', function () use ($requirePermission) {
    $requirePermission('customers');

    $pdo = Database::connection();
    $staff = $pdo->query(
        "SELECT staff_members.*, professions.name AS profession_name
         FROM staff_members LEFT JOIN professions ON professions.id = staff_members.profession_id
         WHERE staff_members.status = 'active' ORDER BY staff_members.first_name ASC"
    )->fetchAll();

    return View::render('admin/staff/sms', [
        'pageTitle' => 'Message Staff — Ambasa Liner Admin',
        'activeNav' => 'staff-sms',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'staff' => $staff,
        'sent' => (int) ($_GET['sent'] ?? -1),
    ], 'admin');
});

$router->post('/admin/staff/sms', function ($request) use ($requirePermission) {
    $requirePermission('customers');

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $ids = array_map('intval', (array) $request->input('staff_ids', []));
    $message = trim((string) $request->input('message'));

    $sent = 0;
    if ($ids && $message !== '') {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT phone FROM staff_members WHERE id IN ({$placeholders}) AND status = 'active'"
        );
        $stmt->execute($ids);

        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $phone) {
            if (Sms::send($phone, $message)) {
                $sent++;
            }
        }
    }

    header('Location: /admin/staff/sms?sent=' . $sent);
    exit;
});

$router->get('/admin/sms-templates', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $templates = $pdo->query('SELECT * FROM sms_templates ORDER BY category ASC, label ASC')->fetchAll();

    $byCategory = [];
    foreach ($templates as $t) {
        $byCategory[$t['category']][] = $t;
    }

    return View::render('admin/sms-templates/index', [
        'pageTitle' => 'SMS Templates — Ambasa Liner Admin',
        'activeNav' => 'sms-templates',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'byCategory' => $byCategory,
        'saved' => ($_GET['saved'] ?? '') === '1',
    ], 'admin');
});

$router->get('/admin/sms-templates/test', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $templates = $pdo->query('SELECT id, template_key, label, body FROM sms_templates ORDER BY label ASC')->fetchAll();

    $result = $_SESSION['sms_test_result'] ?? null;
    unset($_SESSION['sms_test_result']);

    return View::render('admin/sms-templates/test', [
        'pageTitle' => 'Test SMS — Ambasa Liner Admin',
        'activeNav' => 'sms-templates',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'templates' => $templates,
        'configured' => Sms::isConfigured(),
        'result' => $result,
    ], 'admin');
});

$router->post('/admin/sms-templates/test', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $phone = trim((string) $request->input('phone'));
    $message = trim((string) $request->input('message'));

    $ok = $phone && $message ? Sms::send($phone, $message) : false;

    $_SESSION['sms_test_result'] = [
        'ok' => $ok,
        'phone' => $phone,
        'configured' => Sms::isConfigured(),
    ];

    header('Location: /admin/sms-templates/test');
    exit;
});

$router->get('/admin/sms-templates/broadcast', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name ASC')->fetchAll();

    return View::render('admin/sms-templates/broadcast', [
        'pageTitle' => 'Send Notice / Promotion — Ambasa Liner Admin',
        'activeNav' => 'sms-templates',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'offices' => $offices,
        'sent' => (int) ($_GET['sent'] ?? 0),
    ], 'admin');
});

$router->post('/admin/sms-templates/broadcast', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $kind = $request->input('kind') === 'office_closed' ? 'office_closed' : 'promotion';

    // Gather recipient phone numbers: everyone who has ever booked a ticket or
    // sent/received a parcel, de-duplicated. Good enough for a small operator
    // without a dedicated customer/contacts table beyond what already exists.
    $phones = $pdo->query(
        "SELECT DISTINCT phone FROM trip_passengers WHERE phone IS NOT NULL AND phone != ''
         UNION
         SELECT DISTINCT sender_phone FROM parcels WHERE sender_phone IS NOT NULL AND sender_phone != ''
         UNION
         SELECT DISTINCT recipient_phone FROM parcels WHERE recipient_phone IS NOT NULL AND recipient_phone != ''"
    )->fetchAll(\PDO::FETCH_COLUMN);

    $sent = 0;
    if ($kind === 'office_closed') {
        $officeId = (int) $request->input('office_id');
        $officeStmt = $pdo->prepare('SELECT name FROM offices WHERE id = :id');
        $officeStmt->execute(['id' => $officeId]);
        $officeName = $officeStmt->fetchColumn() ?: 'our';
        $date = trim((string) $request->input('date'));

        foreach ($phones as $phone) {
            if (Sms::sendTemplate('office_closed', $phone, ['office' => $officeName, 'date' => $date])) {
                $sent++;
            }
        }
    } else {
        $offerText = trim((string) $request->input('offer_text'));
        foreach ($phones as $phone) {
            if (Sms::sendTemplate('promotion', $phone, ['offer_text' => $offerText])) {
                $sent++;
            }
        }
    }

    header('Location: /admin/sms-templates/broadcast?sent=' . $sent);
    exit;
});

// Registered last among /admin/sms-templates/* POST routes — its {id} wildcard
// would otherwise swallow /test and /broadcast since the router matches in
// registration order.
$router->post('/admin/sms-templates/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('UPDATE sms_templates SET body = :body, is_active = :active WHERE id = :id');
    $stmt->execute([
        'body' => trim((string) $request->input('body')),
        'active' => $request->input('is_active') ? 1 : 0,
        'id' => (int) $params['id'],
    ]);

    header('Location: /admin/sms-templates?saved=1');
    exit;
});

// --- Complaints inbox: complaints and "send a parcel" pre-requests from the
// public site. Superadmin sees every office; a Manager-tier admin sees only
// complaints addressed to their own office (or office-less ones, e.g. a
// general complaint with no office picked). Frontdesk never sees this at all
// — same 'customers' permission gate as Message Staff and the Reports page. --

$router->get('/admin/complaints', function ($request) use ($requirePermission) {
    $requirePermission('customers');

    $pdo = Database::connection();
    $role = $_SESSION['admin_role'] ?? null;
    $officeId = $_SESSION['admin_office_id'] ?? null;

    $sql = "SELECT complaints.*, offices.name AS office_name FROM complaints
            LEFT JOIN offices ON offices.id = complaints.office_id";
    $params = [];

    if ($role !== 'superadmin') {
        $sql .= ' WHERE (complaints.office_id = :office_id OR complaints.office_id IS NULL)';
        $params['office_id'] = $officeId;
    }

    $sql .= ' ORDER BY complaints.status ASC, complaints.created_at DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return View::render('admin/complaints/index', [
        'pageTitle' => 'Complaints — Ambasa Liner Admin',
        'activeNav' => 'complaints',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'complaints' => $stmt->fetchAll(),
    ], 'admin');
});

$router->post('/admin/complaints/{id}/resolve', function ($request, $params) use ($requirePermission) {
    $requirePermission('customers');

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare(
        "UPDATE complaints SET status = 'resolved', resolved_at = NOW() WHERE id = :id"
    )->execute(['id' => (int) $params['id']]);

    header('Location: /admin/complaints');
    exit;
});

function ambasa_serve_photo(?string $filename): void
{
    $fullPath = $filename ? BASE_PATH . '/storage/uploads/photos/' . $filename : null;
    if (!$filename || !is_file($fullPath)) {
        http_response_code(404);
        exit;
    }

    $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg')));
    readfile($fullPath);
    exit;
}
