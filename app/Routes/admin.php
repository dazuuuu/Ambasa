<?php
use App\Services\RecordCleanup;
use App\Services\StaffLogin;
use App\Services\ManagementAccount;
use App\Services\AccountDocuments;
use App\Services\DashboardPreview;
use App\Services\TripSeats;
use App\Services\FrontdeskBooking;
use App\Services\MainLocations;

use App\Core\Database;
use App\Policies\Frontdesk;
use App\Core\View;
use App\Support\BusLayout;
use App\Support\SimpleXlsx;
use App\Services\Daraja;
use App\Services\Sms;
use App\Services\Inbox;
use App\Services\StaffBroadcast;
use App\Services\UserSales;
use App\Services\StaffRecords;
use App\Services\ExpenseLedger;
use App\Services\PassengerProfiles;
use App\Services\RouteStops;
use App\Services\PointFares;
use App\Services\ParcelPrice;
use App\Services\ParcelBatch;
use App\Services\ParcelStops;
use App\Services\OfficeRemoval;
use App\Services\SeatTransfer;
use App\Services\SeatIntegrity;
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

    // Field staff (conductor, frontdesk) stay signed in for weeks at a time —
    // every page view slides their session cookie's expiry further out, so
    // as long as they open the app at least once a month they're never
    // bounced back to a PIN prompt mid-shift. Admin/superadmin keep the
    // short, fixed session from config/security.php.
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true) && session_id()) {
        $security = \App\Core\Application::config('security');
        setcookie(session_name(), session_id(), [
            'expires' => time() + 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => $security['session_secure'] ?? true,
            'httponly' => $security['session_http_only'] ?? true,
            'samesite' => 'Lax',
        ]);
    }

    if (!empty($_SESSION['preview_original'])) {
        $request = new App\Core\Request();
        $account = DashboardPreview::accounts(Database::connection(), $_SESSION['preview_original'],
            $_SESSION['admin_account_type'], (int)$_SESSION['admin_id'])[0] ?? null;
        if (!$account || (int)$account['office_id'] !== (int)($_SESSION['admin_office_id'] ?? 0)) {
            @file_put_contents(BASE_PATH.'/storage/logs/preview-debug.log',
                date('c')." KICKED path={$request->path} account_type={$_SESSION['admin_account_type']} admin_id={$_SESSION['admin_id']}"
                ." session_office=".json_encode($_SESSION['admin_office_id'] ?? null)
                ." found_account=".json_encode($account)."\n", FILE_APPEND);
            $_SESSION = [];
            session_destroy();
            header('Location: /admin');
            exit;
        }
        $_SESSION['admin_permissions'] = array_filter(explode(',', (string)$account['permissions']));
        if ($request->isPost()) DashboardPreview::audit('POST '.rawurlencode($request->path));
    }

    if (Frontdesk::active() && !Frontdesk::allows(Database::connection(), (new App\Core\Request())->path,
        (int) $_SESSION['admin_id'], (int) ($_SESSION['admin_office_id'] ?? 0))) {
        @file_put_contents(BASE_PATH.'/storage/logs/preview-debug.log',
            date('c')." BLOCKED403 path=".(new App\Core\Request())->path." admin_id={$_SESSION['admin_id']} account_type={$_SESSION['admin_account_type']}\n", FILE_APPEND);
        http_response_code(403);
        exit('This action is unavailable to front desk accounts.');
    }

    // Every authenticated page view and action, by whoever is actually
    // logged in right now (the real account, even mid-Preview) — so staff
    // can't dispute who opened a page or made a change.
    $logRequest = new App\Core\Request();
    \App\Services\ActivityLog::record(Database::connection(), (int) $_SESSION['admin_id'], $_SESSION['admin_name'] ?? null,
        $_SESSION['admin_account_type'] ?? null, $logRequest->isPost() ? 'POST' : 'GET', $logRequest->path);

    return true;
};

if (Frontdesk::active()) {
    require __DIR__ . '/frontdesk.php';
} else {
    // Bookmarked staff pages must also resolve after a session expires.
    foreach (['/admin/my-expenses','/admin/conductor'] as $staffPage) {
        $router->get($staffPage, static function () {
            header('Location: '.(empty($_SESSION['admin_id']) ? '/staff/login' : '/admin/dashboard'));
            exit;
        });
    }
}
require __DIR__ . '/staff-records.php';
require __DIR__ . '/extra-sales.php';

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

    if (!$admin || ($admin['account_type'] === null && !empty($admin['pin_hash'])) || in_array($admin['account_type'],['frontdesk','conductor'],true) || !password_verify($password, $admin['password_hash'])) {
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
    // A fresh login must never inherit any leftover state from whoever used
    // this browser/session before (preview flags, a stale admin_id, etc.) —
    // wipe it completely rather than unsetting known keys one at a time.
    $_SESSION = [];
    $_SESSION['admin_otp_pending'] = false;
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_name'] = $admin['name'];
    $_SESSION['admin_role'] = $admin['role'];
    $_SESSION['admin_office_id'] = $admin['office_id'] ?? null;
    $_SESSION['admin_permissions'] = $isSuperAccount
        ? ['dashboard', 'routes', 'bookings', 'fleet', 'analytics', 'reports', 'users']
        : array_filter(explode(',', (string) $admin['permissions']));
    $_SESSION['admin_report_permissions'] = (string) ($admin['report_permissions'] ?? '');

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

$staffLogin = function ($request) use ($sendAdminOtp) {
    if (!empty($_SESSION['admin_id'])) {
        header('Location: /admin/dashboard');
        exit;
    }

    $body = $request->body;
    $pinMode = $request->isPost() ? isset($body['pin']) : ($request->query['mode'] ?? '') === 'pin';
    $username = is_string($body['username'] ?? null) ? trim($body['username']) : '';
    $render = static fn(?string $error) => View::render('admin/staff-login', [
        'pageTitle' => 'Sign In — Ambasa Liner',
        'pinMode' => $pinMode, 'username' => $username, 'error' => $error,
    ], 'admin-auth');

    if (!$request->isPost()) return $render(null);
    if (!csrf_verify($body['_token'] ?? null)) return $render('Your session expired. Please try again.');

    $secret = $body[$pinMode ? 'pin' : 'password'] ?? '';
    $accounts = Database::connection()->query('SELECT * FROM admin_users WHERE ' . StaffLogin::ELIGIBLE_ALL);
    $admin = StaffLogin::find($accounts, $pinMode ? null : $username, is_string($secret) ? $secret : '');
    if (!$admin) {
        return $render($pinMode ? 'Check your PIN or sign in with your username.'
            : 'Check your username/email and password or PIN.');
    }

    if (($admin['status'] ?? 'active') === 'suspended') {
        return $render('This account has been suspended. Contact a superadmin.');
    }

    // NULL account_type is legacy data from before this column existed, and
    // covers two different old row shapes: a PIN-only frontdesk/conductor
    // account, or a plain password-only admin account — tell them apart by
    // whether a PIN hash was ever set, since account_type alone can't.
    $isPinAccount = in_array($admin['account_type'] ?? '', ['frontdesk', 'conductor'], true)
        || ($admin['account_type'] === null && $admin['pin_hash'] !== null);

    session_regenerate_id(true);
    // A fresh login must never inherit any leftover state from whoever used
    // this browser/session before (preview flags, a stale admin_id, etc.) —
    // wipe it completely rather than unsetting known keys one at a time.
    $_SESSION = [];
    $_SESSION['admin_otp_pending'] = false;
    $_SESSION['admin_id'] = $admin['id'];
    $_SESSION['admin_name'] = $admin['name'];
    $_SESSION['admin_role'] = $admin['role'];
    $_SESSION['admin_office_id'] = $admin['office_id'] ?? null;
    $_SESSION['admin_permissions'] = array_filter(explode(',', (string) $admin['permissions']));
    $_SESSION['admin_report_permissions'] = (string) ($admin['report_permissions'] ?? '');
    $_SESSION['admin_must_change_password'] = !empty($admin['must_change_password']);
    $_SESSION['admin_is_frontdesk'] = $isPinAccount;
    $_SESSION['admin_account_type'] = $admin['account_type'] ?? ($isPinAccount ? 'frontdesk' : 'admin');

    if ($_SESSION['admin_must_change_password']) {
        if ($isPinAccount) {
            $_SESSION['setup_pin_hash'] = $admin['pin_hash'];
            if (empty($admin['staff_verified_at'])) {
                $_SESSION['admin_otp_pending'] = true;
                $sendAdminOtp(Database::connection(), $admin);
                header('Location: /admin/verify-otp');
            } else {
                header('Location: /staff/set-pin');
            }
        } else {
            $_SESSION['admin_otp_pending'] = true;
            $sendAdminOtp(Database::connection(), $admin);
            header('Location: /admin/verify-otp');
        }
        exit;
    }

    \App\Services\ActivityLog::record(Database::connection(), (int) $admin['id'], $admin['name'] ?? null,
        $_SESSION['admin_account_type'] ?? null, 'POST', $request->path, 'Logged in');

    header('Location: ' . ($_SESSION['admin_account_type'] === 'conductor' ? '/admin/conductor' : '/admin/dashboard'));
    exit;
};
$router->get('/staff/login', $staffLogin);
$router->post('/staff/login', $staffLogin);

// One shared login page for admin, manager, frontdesk and conductor —
// superadmin stays on its own separate, unlinked /admin/superadmin page.
$router->get('/admin', function () {
    if (!empty($_SESSION['admin_id'])) {
        header('Location: /admin/dashboard');
        exit;
    }
    header('Location: /staff/login');
    exit;
});
$router->post('/admin', $staffLogin);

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

// Self-service "Forgot password" by phone, independent of the sign-in
// session: phone -> OTP texted -> enter code + new password. Reuses the
// same otp_hash/otp_expires_at columns as the forced first-login reset,
// but keyed off its own session flag so it never collides with that flow.
$router->get('/staff/forgot', function () {
    return View::render('admin/forgot-password', [
        'pageTitle' => 'Reset Password — Ambasa Liner Admin',
        'step' => 'phone',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/staff/forgot', function ($request) {
    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'phone', 'error' => 'Your session expired, please try again.'], 'admin-auth');
    }

    $phone = Sms::normalizePhone(Sms::localMobile((string) $request->input('phone')));
    $pdo = Database::connection();
    $stmt = $pdo->prepare("SELECT * FROM admin_users WHERE status='active' AND phone IS NOT NULL AND phone != ''");
    $stmt->execute();
    $admin = null;
    foreach ($stmt->fetchAll() as $row) {
        if (Sms::normalizePhone(Sms::localMobile($row['phone'])) === $phone) { $admin = $row; break; }
    }

    if (!$admin) {
        return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'phone', 'error' => 'No account found with that phone number.'], 'admin-auth');
    }

    $otp = (string) random_int(100000, 999999);
    $pdo->prepare('UPDATE admin_users SET otp_hash = :hash, otp_expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = :id')
        ->execute(['hash' => password_hash($otp, PASSWORD_BCRYPT), 'id' => $admin['id']]);
    Sms::send($admin['phone'], "Ambasa Liner password reset code: {$otp}. It expires in 10 minutes. Do not share it with anyone.");

    $_SESSION['reset_admin_id'] = $admin['id'];

    return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'verify', 'error' => null], 'admin-auth');
});

$router->post('/staff/forgot/resend', function () {
    if (empty($_SESSION['reset_admin_id'])) {
        header('Location: /staff/forgot');
        exit;
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM admin_users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['reset_admin_id']]);
    $admin = $stmt->fetch();

    if ($admin) {
        $otp = (string) random_int(100000, 999999);
        $pdo->prepare('UPDATE admin_users SET otp_hash = :hash, otp_expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = :id')
            ->execute(['hash' => password_hash($otp, PASSWORD_BCRYPT), 'id' => $admin['id']]);
        Sms::send($admin['phone'], "Ambasa Liner password reset code: {$otp}. It expires in 10 minutes. Do not share it with anyone.");
    }

    return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'verify', 'error' => 'A new code has been sent.'], 'admin-auth');
});

$router->post('/staff/forgot/verify', function ($request) {
    if (empty($_SESSION['reset_admin_id'])) {
        header('Location: /staff/forgot');
        exit;
    }

    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'verify', 'error' => 'Your session expired, please try again.'], 'admin-auth');
    }

    $code = (string) $request->input('otp');
    $password = (string) $request->input('password');
    $confirm = (string) $request->input('password_confirmation');

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT otp_hash FROM admin_users WHERE id = :id AND otp_hash IS NOT NULL AND otp_expires_at >= NOW()');
    $stmt->execute(['id' => $_SESSION['reset_admin_id']]);
    $row = $stmt->fetch();
    $valid = $row && password_verify($code, $row['otp_hash']);

    if (!$valid) {
        return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'verify', 'error' => 'That code is incorrect or has expired.'], 'admin-auth');
    }
    if (strlen($password) < 8) {
        return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'verify', 'error' => 'Password must be at least 8 characters.'], 'admin-auth');
    }
    if ($password !== $confirm) {
        return View::render('admin/forgot-password', ['pageTitle' => 'Reset Password — Ambasa Liner Admin', 'step' => 'verify', 'error' => 'Passwords do not match.'], 'admin-auth');
    }

    $pdo->prepare('UPDATE admin_users SET password_hash = :hash, otp_hash = NULL, otp_expires_at = NULL, must_change_password = 0 WHERE id = :id')
        ->execute(['hash' => password_hash($password, PASSWORD_BCRYPT), 'id' => $_SESSION['reset_admin_id']]);

    unset($_SESSION['reset_admin_id']);

    $_SESSION['flash_success'] = 'Password reset. Sign in with your new password.';
    header('Location: /staff/login');
    exit;
});

$router->get('/staff/set-pin', function () {
    if (empty($_SESSION['admin_id']) || !Frontdesk::active() || empty($_SESSION['admin_must_change_password'])
        || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => null], 'admin-auth');
});

$router->post('/staff/set-pin', function ($request) {
    if (empty($_SESSION['admin_id']) || !Frontdesk::active() || empty($_SESSION['admin_must_change_password'])
        || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    if (!csrf_verify($request->input('_token'))) {
        return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => 'Your session expired, please try again.'], 'admin-auth');
    }

    $pin = (string) $request->input('pin');
    $confirm = (string) $request->input('pin_confirmation');

    if (!preg_match('/^\d{6}$/D', $pin)) {
        return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => 'Your PIN must be exactly 6 digits.'], 'admin-auth');
    }
    if ($pin !== $confirm) {
        return View::render('admin/set-pin', ['pageTitle' => 'Set Your PIN — Ambasa Liner Admin', 'error' => 'PINs do not match.'], 'admin-auth');
    }

    // A reissued temporary PIN revokes any previous password and pending setup.
    $update = Database::connection()->prepare('UPDATE admin_users SET pin_hash=?, password_hash=?,
        staff_verified_at=COALESCE(staff_verified_at,NOW()), must_change_password=0
        WHERE id=? AND pin_hash=? AND must_change_password=1 AND ' . StaffLogin::ELIGIBLE);
    $update->execute([password_hash($pin, PASSWORD_BCRYPT), password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT),
        $_SESSION['admin_id'], $_SESSION['setup_pin_hash'] ?? null]);
    if (!$update->rowCount()) {
        $_SESSION = [];
        header('Location: /staff/login');
        exit;
    }
    unset($_SESSION['setup_pin_hash']);
    $_SESSION['admin_must_change_password'] = false;
    header('Location: ' . ($_SESSION['admin_account_type'] === 'conductor' ? '/admin/conductor' : '/admin/dashboard'));
    exit;
});

$router->get('/admin/set-password', function () {
    if (empty($_SESSION['admin_id']) || Frontdesk::active() || !empty($_SESSION['preview_original']) || !empty($_SESSION['admin_otp_pending'])) {
        header('Location: /admin');
        exit;
    }

    return View::render('admin/set-password', [
        'pageTitle' => 'Set Your Password — Ambasa Liner Admin',
        'error' => null,
    ], 'admin-auth');
});

$router->post('/admin/set-password', function ($request) {
    if (empty($_SESSION['admin_id']) || Frontdesk::active() || !empty($_SESSION['preview_original']) || !empty($_SESSION['admin_otp_pending'])) {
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
    if (!empty($_SESSION['admin_id'])) {
        \App\Services\ActivityLog::record(Database::connection(), (int) $_SESSION['admin_id'],
            $_SESSION['admin_name'] ?? null, $_SESSION['admin_account_type'] ?? null, 'POST', '/admin/logout', 'Logged out');
    }
    $_SESSION = [];
    session_destroy();
    header('Location: ' . ($wasSuper ? '/admin/superadmin' : ($wasFrontdesk ? '/staff/login' : '/admin')));
    exit;
});

// Conductor portal: today's trip(s) on the bus they're crewing, with the
// passenger manifest (tick boarded/alighted, seat-ordered) and the parcels
// riding on that trip (tick loaded/arrived) — nothing else.
$router->get('/admin/conductor', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT id FROM staff_members WHERE admin_user_id = :id');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $staff = $stmt->fetch();
    $staffId = $staff['id'] ?? null;

    $trips = [];
    $bus = null;
    $allRoutes = false;
    if ($staffId) {
        $busStmt = $pdo->prepare('SELECT name, plate_number FROM buses WHERE crew_staff_id = :staff_id LIMIT 1');
        $busStmt->execute(['staff_id' => $staffId]);
        $bus = $busStmt->fetch() ?: null;

        $stmt = $pdo->prepare(
            "SELECT trips.*, buses.name AS bus_name, buses.plate_number,
                    (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS passenger_count,
                    (SELECT COUNT(*) FROM parcels p WHERE p.trip_id = trips.id) AS parcel_count
             FROM trips LEFT JOIN buses ON buses.id = trips.bus_id
             WHERE buses.crew_staff_id = :staff_id AND trips.travel_date = CURDATE()
             ORDER BY trips.departure_time ASC"
        );
        $stmt->execute(['staff_id' => $staffId]);
        $trips = $stmt->fetchAll();
    } elseif (($_SESSION['admin_role'] ?? '') === 'superadmin') {
        // A superadmin isn't crewing any bus, so show every bus's trips today
        // instead of a dead-end "not linked" message — lets them open any
        // trip's real manifest directly, same as a conductor would.
        $allRoutes = true;
        $stmt = $pdo->query(
            "SELECT trips.*, buses.name AS bus_name, buses.plate_number,
                    (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS passenger_count,
                    (SELECT COUNT(*) FROM parcels p WHERE p.trip_id = trips.id) AS parcel_count
             FROM trips LEFT JOIN buses ON buses.id = trips.bus_id
             WHERE trips.travel_date = CURDATE()
             ORDER BY trips.departure_time ASC"
        );
        $trips = $stmt->fetchAll();
    }

    return View::render('admin/conductor-dashboard', [
        'pageTitle' => 'Conductor — Ambasa Liner',
        'activeNav' => 'conductor',
        'adminName' => $_SESSION['admin_name'] ?? 'Conductor',
        'trips' => $trips,
        'bus' => $bus,
        'linked' => (bool) $staffId,
        'allRoutes' => $allRoutes,
    ], 'conductor');
});

$router->get('/admin/conductor/trip/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $tripId = (int) $params['id'];

    $tripStmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name, buses.plate_number FROM trips
        LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = ?');
    $tripStmt->execute([$tripId]);
    $trip = $tripStmt->fetch();

    if (!$trip) {
        http_response_code(404);
        return 'Trip not found.';
    }

    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, offices.name AS drop_off_office_name
         FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         LEFT JOIN offices ON offices.id = trip_passengers.drop_off_office_id
         WHERE trip_passengers.trip_id = :id AND trip_passengers.payment_status != 'failed'
         ORDER BY trip_passengers.seat_number ASC"
    );
    $stmt->execute(['id' => $tripId]);
    $passengers = $stmt->fetchAll();

    $parcelStmt = $pdo->prepare('SELECT * FROM parcels WHERE trip_id = ? ORDER BY id');
    $parcelStmt->execute([$tripId]);
    $parcels = $parcelStmt->fetchAll();

    return View::render('admin/conductor-manifest', [
        'pageTitle' => 'Manifest — Ambasa Liner',
        'activeNav' => 'conductor',
        'adminName' => $_SESSION['admin_name'] ?? 'Conductor',
        'tripId' => $tripId,
        'trip' => $trip,
        'passengers' => $passengers,
        'parcels' => $parcels,
    ], 'conductor');
});

// From the manifest itself: lets a conductor (or superadmin previewing one)
// start the trip even after the scheduled departure time has passed —
// doesn't block on "overdue", just records the real departure moment.
$router->post('/admin/conductor/trip/{id}/departed', function ($request, $params) use ($requireAdmin, $notifyOfficeStaffSms) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $tripId = (int) $params['id'];

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT t.*,b.plate_number FROM trips t LEFT JOIN buses b ON b.id=t.bus_id
        WHERE t.id=? AND t.status='scheduled' FOR UPDATE");
    $stmt->execute([$tripId]);
    $trip = $stmt->fetch();
    $targets = [];
    if ($trip) {
        $pdo->prepare("UPDATE trips SET status='departed',actual_departure_at=NOW() WHERE id=?")->execute([$tripId]);
        $message = "Bus {$trip['plate_number']} departed {$trip['origin']} for {$trip['destination']} at "
            .date('H:i')." (trip #$tripId).";
        $targets = array_column(RouteStops::list($pdo,(int)$trip['route_id']),'office_id');
        $targets[] = $trip['arrival_office_id'];
        $targets = array_diff(array_unique(array_filter($targets)),[$trip['office_id']]);
        foreach ($targets as $office) Inbox::post($pdo,(int)$_SESSION['admin_id'],(int)$office,'departure',$message);
    }
    $pdo->commit();
    foreach ($targets as $office) $notifyOfficeStaffSms((int)$office,$message);

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . $tripId));
    exit;
});

// From the manifest itself: closes the trip out as arrived and releases every
// parcel it carried, same as the office-side action, but reachable by the
// conductor (or superadmin previewing one) so operations never stall just
// because no admin-tier account is free to click it.
$router->post('/admin/conductor/trip/{id}/arrived', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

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
            if (!StaffRecords::receive($pdo,(int)$parcel['id'],(int)$_SESSION['admin_id'])) continue;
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

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . $tripId));
    exit;
});

// Flat "Passengers" and "Parcels" menu pages: every passenger/parcel on
// today's trip(s) for this conductor's own assigned bus — never anyone
// else's route — grouped by trip when there's more than one today.
$router->get('/admin/conductor/passengers', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $from = (string) $request->input('from', $request->input('date', date('Y-m-d')));
    $to = (string) $request->input('to', $request->input('date', date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = date('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT id FROM staff_members WHERE admin_user_id = :id');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $staffId = $stmt->fetchColumn();

    $trips = [];
    if ($staffId) {
        $tripStmt = $pdo->prepare(
            "SELECT trips.*, buses.name AS bus_name, buses.plate_number FROM trips
             LEFT JOIN buses ON buses.id = trips.bus_id
             WHERE buses.crew_staff_id = :staff_id AND trips.travel_date BETWEEN :from AND :to
             ORDER BY trips.travel_date ASC, trips.departure_time ASC"
        );
        $tripStmt->execute(['staff_id' => $staffId, 'from' => $from, 'to' => $to]);
        $passengerStmt = $pdo->prepare(
            "SELECT trip_passengers.*, offices.name AS drop_off_office_name
             FROM trip_passengers LEFT JOIN offices ON offices.id = trip_passengers.drop_off_office_id
             WHERE trip_passengers.trip_id = :id AND trip_passengers.payment_status != 'failed'
             ORDER BY trip_passengers.seat_number ASC"
        );
        foreach ($tripStmt->fetchAll() as $trip) {
            $passengerStmt->execute(['id' => $trip['id']]);
            $trip['passengers'] = $passengerStmt->fetchAll();
            $trips[] = $trip;
        }
    }

    return View::render('admin/conductor-passengers', [
        'pageTitle' => 'Passengers — Ambasa Liner',
        'activeNav' => 'conductor-passengers',
        'adminName' => $_SESSION['admin_name'] ?? 'Conductor',
        'trips' => $trips,
        'from' => $from,
        'to' => $to,
        'linked' => (bool) $staffId,
    ], 'conductor');
});

$router->get('/admin/conductor/parcels', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $from = (string) $request->input('from', $request->input('date', date('Y-m-d')));
    $to = (string) $request->input('to', $request->input('date', date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = date('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT id FROM staff_members WHERE admin_user_id = :id');
    $stmt->execute(['id' => $_SESSION['admin_id']]);
    $staffId = $stmt->fetchColumn();

    $trips = [];
    if ($staffId) {
        $tripStmt = $pdo->prepare(
            "SELECT trips.*, buses.name AS bus_name, buses.plate_number FROM trips
             LEFT JOIN buses ON buses.id = trips.bus_id
             WHERE buses.crew_staff_id = :staff_id AND trips.travel_date BETWEEN :from AND :to
             ORDER BY trips.travel_date ASC, trips.departure_time ASC"
        );
        $tripStmt->execute(['staff_id' => $staffId, 'from' => $from, 'to' => $to]);
        $parcelStmt = $pdo->prepare('SELECT * FROM parcels WHERE trip_id = ? ORDER BY id');
        foreach ($tripStmt->fetchAll() as $trip) {
            $parcelStmt->execute([$trip['id']]);
            $trip['parcels'] = $parcelStmt->fetchAll();
            $trips[] = $trip;
        }
    }

    return View::render('admin/conductor-parcels', [
        'pageTitle' => 'Parcels — Ambasa Liner',
        'activeNav' => 'conductor-parcels',
        'adminName' => $_SESSION['admin_name'] ?? 'Conductor',
        'trips' => $trips,
        'from' => $from,
        'to' => $to,
        'linked' => (bool) $staffId,
    ], 'conductor');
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

    $boarded = $request->input('boarded') === '1' ? 1 : 0;
    $pdo->prepare('UPDATE trip_passengers SET boarded = :b, absent_reason = IF(:b = 1, NULL, absent_reason) WHERE id = :id')
        ->execute(['b' => $boarded, 'id' => (int) $params['id']]);

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . (int) $tripId));
    exit;
});

$router->post('/admin/conductor/passenger/{id}/absent', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $reason = trim((string) $request->input('reason', ''));
    if ($reason === '' || mb_strlen($reason) > 255) {
        http_response_code(422);
        exit('Enter a reason (up to 255 characters) for why this passenger is not on the bus.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $pdo->prepare('UPDATE trip_passengers SET boarded = 0, absent_reason = :r WHERE id = :id')
        ->execute(['r' => $reason, 'id' => (int) $params['id']]);

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . (int) $tripId));
    exit;
});

$router->post('/admin/conductor/passenger/{id}/alighted', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $pdo->prepare('UPDATE trip_passengers SET alighted_at = :a WHERE id = :id')
        ->execute(['a' => $request->input('alighted') === '1' ? date('Y-m-d H:i:s') : null, 'id' => (int) $params['id']]);

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . (int) $tripId));
    exit;
});

// Ticking many passengers at once — a seat-by-seat form is fine for one
// trip, but selecting every checked box on a multi-trip Passengers page
// (and on a single manifest with a full bus) one at a time wastes a
// conductor's time at the door, so this applies one tick to all of them.
$router->post('/admin/conductor/passengers/bulk', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])))));
    $action = (string) $request->input('bulk_action', '');

    // A real conductor account only ever ticks its own bus's passengers —
    // Frontdesk::allows() only checked the path, not which ids were posted,
    // so cross-check ownership here too before touching anyone's row.
    if ($ids && ($_SESSION['admin_account_type'] ?? '') === 'conductor') {
        $pdo = Database::connection();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $owned = $pdo->prepare(
            "SELECT tp.id FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id LEFT JOIN buses b ON b.id = t.bus_id
             JOIN staff_members s ON s.id = b.crew_staff_id
             WHERE s.admin_user_id = ? AND tp.id IN ($placeholders)"
        );
        $owned->execute([(int) $_SESSION['admin_id'], ...$ids]);
        $ids = $owned->fetchAll(PDO::FETCH_COLUMN);
    }

    if ($ids && in_array($action, ['present', 'absent', 'not_present', 'got_off'], true)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        if ($action === 'present') {
            $pdo = Database::connection();
            $pdo->prepare("UPDATE trip_passengers SET boarded = 1, absent_reason = NULL WHERE id IN ($placeholders)")
                ->execute($ids);
        } elseif ($action === 'absent') {
            $reason = trim((string) $request->input('reason', ''));
            if ($reason === '' || mb_strlen($reason) > 255) {
                http_response_code(422);
                exit('Enter a reason (up to 255 characters) for why these passengers are not on the bus.');
            }
            $pdo = Database::connection();
            $stmt = $pdo->prepare("UPDATE trip_passengers SET boarded = 0, absent_reason = ? WHERE id IN ($placeholders)");
            $stmt->execute([$reason, ...$ids]);
        } elseif ($action === 'not_present') {
            // "Clear status" — back to not marked either way.
            Database::connection()
                ->prepare("UPDATE trip_passengers SET boarded = 0, absent_reason = NULL WHERE id IN ($placeholders)")
                ->execute($ids);
        } else {
            Database::connection()
                ->prepare("UPDATE trip_passengers SET alighted_at = NOW() WHERE id IN ($placeholders) AND alighted_at IS NULL")
                ->execute($ids);
        }
    }

    header('Location: ' . conductorBackTo($request, '/admin/conductor/passengers'));
    exit;
});

$router->post('/admin/conductor/parcel/{id}/loaded', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trip_id FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();

    $loaded = $request->input('loaded') === '1';
    $pdo->prepare('UPDATE parcels SET conductor_loaded_at = :a, conductor_loaded_by = :b WHERE id = :id')
        ->execute([
            'a' => $loaded ? date('Y-m-d H:i:s') : null,
            'b' => $loaded ? (int) $_SESSION['admin_id'] : null,
            'id' => (int) $params['id'],
        ]);

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . (int) $tripId));
    exit;
});

$router->post('/admin/conductor/parcel/{id}/arrived', function ($request, $params) use ($requireAdmin, $notifyOfficeStaffSms) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();
    $tripId = $parcel['trip_id'] ?? null;

    if ($parcel) {
        $arrived = $request->input('arrived') === '1';
        $pdo->prepare('UPDATE parcels SET conductor_arrived_at = :a, conductor_arrived_by = :b WHERE id = :id')
            ->execute([
                'a' => $arrived ? date('Y-m-d H:i:s') : null,
                'b' => $arrived ? (int) $_SESSION['admin_id'] : null,
                'id' => (int) $params['id'],
            ]);
        // Not the customer-facing "arrived" SMS — that still only fires when
        // the destination office actually receives it (StaffRecords::receive).
        // This just tells that office's desk the parcel is here, ready to log.
        if ($arrived && $parcel['destination_office_id']) {
            Inbox::post($pdo, (int) $_SESSION['admin_id'], (int) $parcel['destination_office_id'], 'message',
                "Parcel {$parcel['parcel_code']} ({$parcel['item_name']}) has arrived on the bus — ready to receive.");
            $notifyOfficeStaffSms((int) $parcel['destination_office_id'],
                "Parcel {$parcel['parcel_code']} arrived at your office on the bus. Please receive it in the system.");
        }
    }

    header('Location: ' . conductorBackTo($request, '/admin/conductor/trip/' . (int) $tripId));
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

    $ticketMoney = RecordCleanup::TICKETS;
    $today = $pdo->prepare(
        "SELECT COUNT(IF(trip_passengers.is_current,1,NULL)) c, COALESCE(SUM(trip_passengers.amount_paid),0) revenue
         FROM $ticketMoney trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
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
         FROM $ticketMoney trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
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

    $todayExpensesStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM expenses WHERE expense_date = CURDATE() " . ($scoped ? 'AND office_id = :office_id' : '')
    );
    $todayExpensesStmt->execute($officeParam);
    $todayExpenses = (float) $todayExpensesStmt->fetchColumn();

    $totalBookings = array_sum(array_column($byStatus, 'c')) ?: 1;

    $monthStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(trip_passengers.amount_paid),0) revenue
         FROM $ticketMoney trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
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
            "SELECT offices.name AS office_name, COUNT(IF(trip_passengers.is_current,1,NULL)) c, COALESCE(SUM(trip_passengers.amount_paid),0) revenue
             FROM $ticketMoney trip_passengers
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
        'todayExpenses' => $todayExpenses,
    ], 'admin');
});

// Tickets and Bookings used to be two separate pages pointing at the same
// trip/seat screen — confusing for office staff and superadmins alike.
// Tickets is now just an alias so old links/bookmarks still land somewhere.
// (Frontdesk/conductor accounts never reach this: frontdesk.php registers
// its own /admin/tickets — their "My tickets" list — first.)
$router->get('/admin/tickets', function ($request) {
    $query = $request->query ? ('?' . http_build_query($request->query)) : '';
    header('Location: /admin/bookings' . $query);
    exit;
});

// Booking list — every ticket booked on the system (any channel), split into
// Active / Inactive (failed) / Reservation tabs. "Add a booking" from here
// goes to the trip/seat screen at /admin/bookings to actually sell one.
$router->get('/admin/booking-list', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $tab = (string) $request->input('tab', 'active');
    if (!in_array($tab, ['active', 'inactive', 'reservations'], true)) $tab = 'active';

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $where = [];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = '(trips.office_id = :office_id OR trips.office_id IS NULL)';
        $params['office_id'] = $officeId;
    }
    if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk') {
        $where[] = 'trip_passengers.created_by = :seller';
        $params['seller'] = (int) $_SESSION['admin_id'];
    }

    if ($tab === 'inactive') {
        $where[] = "trip_passengers.payment_status = 'failed'";
    } elseif ($tab === 'reservations') {
        $where[] = "trip_passengers.channel = 'office' AND trip_passengers.payment_status = 'pending' AND trip_passengers.amount_paid = 0";
    } else {
        $where[] = "trip_passengers.payment_status != 'failed'
            AND NOT (trip_passengers.channel = 'office' AND trip_passengers.payment_status = 'pending' AND trip_passengers.amount_paid = 0)";
    }

    $search = trim((string) $request->input('q', ''));
    if ($search !== '') {
        $where[] = '(trip_passengers.receipt_number LIKE :search OR trip_passengers.pnr LIKE :search
            OR trip_passengers.passenger_name LIKE :search OR trip_passengers.phone LIKE :search
            OR trip_passengers.seat_label LIKE :search)';
        $params['search'] = '%' . $search . '%';
    }
    // Nothing in the date range picker (from/to/date) at all — not even an
    // explicit "show everything" choice — means a fresh visit to this page,
    // so default it to today only. Once staff pick a range from the
    // calendar, that's respected instead.
    $noDateFilterGiven = !isset($request->query['from']) && !isset($request->query['to']) && !isset($request->query['date']);
    $from = (string) $request->input('from', $request->input('date', $noDateFilterGiven ? date('Y-m-d') : ''));
    $to = (string) $request->input('to', $request->input('date', $noDateFilterGiven ? date('Y-m-d') : ''));
    if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = '';
    if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = '';
    if ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
    if ($from !== '' && $to !== '') {
        $where[] = 'trips.travel_date BETWEEN :from AND :to';
        $params['from'] = $from;
        $params['to'] = $to;
    } elseif ($from !== '') {
        $where[] = 'trips.travel_date >= :from';
        $params['from'] = $from;
    } elseif ($to !== '') {
        $where[] = 'trips.travel_date <= :to';
        $params['to'] = $to;
    }
    $route = (string) $request->input('route', '');
    if ($route !== '' && str_contains($route, '|')) {
        [$origin, $destination] = explode('|', $route, 2);
        $where[] = 'trips.origin = :origin AND trips.destination = :destination';
        $params['origin'] = $origin;
        $params['destination'] = $destination;
    }

    $pdo = Database::connection();

    $sql = "FROM trip_passengers
            JOIN trips ON trips.id = trip_passengers.trip_id
            LEFT JOIN admin_users ON admin_users.id = trip_passengers.created_by
            WHERE " . implode(' AND ', $where);

    // Shown in full, not paged by 10 — staff just scroll the one page
    // instead of clicking through numbered pages to find a booking.
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date,
                admin_users.name AS booked_by_name
         {$sql}
         ORDER BY trip_passengers.created_at DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $page = 1;
    $pages = 1;

    // Group for display: by the passenger's ACTUAL pickup/drop-off (not just
    // the trip's overall route — a passenger can board/alight at a stop along
    // the way, e.g. Sagana-Marsabit on a Nairobi-Moyale trip, and that must
    // show as its own destination group, not get lumped under "Nairobi ›
    // Moyale"), then by travel date within each group, with today's date
    // called out separately from a seat booked for a later day — a booking
    // for tomorrow is a real, active booking, but it isn't "today's" and must
    // never be mixed in with today's list as if the passenger is travelling
    // right now.
    $groups = [];
    foreach ($rows as $r) {
        $origin = $r['pickup_point'] ?: $r['origin'];
        $destination = $r['dropoff_point'] ?: $r['destination'];
        $routeKey = $origin . '|' . $destination;
        $groups[$routeKey]['origin'] = $origin;
        $groups[$routeKey]['destination'] = $destination;
        $groups[$routeKey]['dates'][$r['travel_date']][] = $r;
    }
    ksort($groups);
    foreach ($groups as &$g) {
        ksort($g['dates']);
    }
    unset($g);

    $routes = $pdo->query(
        "SELECT DISTINCT origin, destination FROM trips ORDER BY origin, destination"
    )->fetchAll();
    $destinationBreakdown = \App\Services\TripSummary::destinationBreakdown($rows);

    return View::render('admin/bookings/list', [
        'pageTitle' => 'Booking list — Ambasa Liner Admin',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'tab' => $tab,
        'rows' => $rows,
        'groups' => $groups,
        'destinationBreakdown' => $destinationBreakdown,
        'routes' => $routes,
        'search' => $search,
        'from' => $from,
        'to' => $to,
        'route' => $route,
        'page' => $page,
        'pages' => $pages,
    ], 'admin');
});

// CSV download of the Booking list — same tab/search/date/route filters as
// the page itself, so "Download CSV" just re-submits the current view as CSV.
$router->get('/admin/booking-list.csv', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $tab = (string) $request->input('tab', 'active');
    if (!in_array($tab, ['active', 'inactive', 'reservations'], true)) $tab = 'active';

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $where = [];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = '(trips.office_id = :office_id OR trips.office_id IS NULL)';
        $params['office_id'] = $officeId;
    }
    if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk') {
        $where[] = 'trip_passengers.created_by = :seller';
        $params['seller'] = (int) $_SESSION['admin_id'];
    }

    if ($tab === 'inactive') {
        $where[] = "trip_passengers.payment_status = 'failed'";
    } elseif ($tab === 'reservations') {
        $where[] = "trip_passengers.channel = 'office' AND trip_passengers.payment_status = 'pending' AND trip_passengers.amount_paid = 0";
    } else {
        $where[] = "trip_passengers.payment_status != 'failed'
            AND NOT (trip_passengers.channel = 'office' AND trip_passengers.payment_status = 'pending' AND trip_passengers.amount_paid = 0)";
    }

    $search = trim((string) $request->input('q', ''));
    if ($search !== '') {
        $where[] = '(trip_passengers.receipt_number LIKE :search OR trip_passengers.pnr LIKE :search
            OR trip_passengers.passenger_name LIKE :search OR trip_passengers.phone LIKE :search
            OR trip_passengers.seat_label LIKE :search)';
        $params['search'] = '%' . $search . '%';
    }
    $from = (string) $request->input('from', $request->input('date', ''));
    $to = (string) $request->input('to', $request->input('date', ''));
    if ($from !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = '';
    if ($to !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = '';
    if ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
    if ($from !== '' && $to !== '') {
        $where[] = 'trips.travel_date BETWEEN :from AND :to';
        $params['from'] = $from;
        $params['to'] = $to;
    } elseif ($from !== '') {
        $where[] = 'trips.travel_date >= :from';
        $params['from'] = $from;
    } elseif ($to !== '') {
        $where[] = 'trips.travel_date <= :to';
        $params['to'] = $to;
    }
    $route = (string) $request->input('route', '');
    if ($route !== '' && str_contains($route, '|')) {
        [$origin, $destination] = explode('|', $route, 2);
        $where[] = 'trips.origin = :origin AND trips.destination = :destination';
        $params['origin'] = $origin;
        $params['destination'] = $destination;
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date,
                admin_users.name AS booked_by_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         LEFT JOIN admin_users ON admin_users.id = trip_passengers.created_by
         WHERE " . implode(' AND ', $where) . "
         ORDER BY trip_passengers.created_at DESC"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="booking-list-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Booking ID', 'Passenger', 'Phone', 'Pickup', 'Dropoff', 'Travel Date', 'Channel', 'Payment Method', 'Payment Status', 'Amount Paid', 'Booked By']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['receipt_number'], $r['passenger_name'], $r['phone'],
            $r['pickup_point'] ?: $r['origin'], $r['dropoff_point'] ?: $r['destination'],
            $r['travel_date'], $r['channel'], $r['payment_method'], $r['payment_status'],
            $r['amount_paid'], $r['booked_by_name'] ?: ($r['channel'] === 'online' ? 'Online' : ''),
        ]);
    }
    fclose($out);
    exit;
});

// --- Parcels: send (pick a route, item, recipient, drop-off office, pay) and
// receive (notify, verify ID, release) — a two-way desk operation. ----------

$router->get('/admin/parcels', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $status = (string) $request->input('status', '');
    $q = trim((string) $request->input('q', ''));
    $page = max(1, (int) $request->input('page', 1));
    $perPage = 10;

    $pdo = Database::connection();
    $where = [];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = '(parcels.origin_office_id = :office_id OR parcels.destination_office_id = :office_id)';
        $params['office_id'] = $officeId;
    }
    // "Sent"/"Received" quick-stat links on the frontdesk dashboard narrow
    // the same list down to just this agent's own recorded/received parcels.
    $mode = (string) $request->input('mode', '');
    if ($mode === 'sent') {
        $where[] = 'parcels.recorded_by = :agent_id';
        $params['agent_id'] = $_SESSION['admin_id'];
    } elseif ($mode === 'received') {
        $where[] = 'parcels.received_by = :agent_id';
        $params['agent_id'] = $_SESSION['admin_id'];
    }
    if ($status === 'active') {
        $where[] = "parcels.status IN ('in_transit', 'arrived')";
    } elseif (in_array($status, ['picked_up', 'lost', 'refunded'], true)) {
        $where[] = 'parcels.status = :status';
        $params['status'] = $status;
    }
    if ($q !== '') {
        $where[] = '(parcels.parcel_code LIKE :q OR parcels.waybill_number LIKE :q OR parcels.sender_name LIKE :q OR parcels.recipient_name LIKE :q)';
        $params['q'] = '%' . $q . '%';
    }
    // Groups the consignment's item rows down to one line — the earliest
    // row's id stands for the whole waybill in the list.
    $groupExpr = 'COALESCE(parcels.group_token, parcels.parcel_code)';
    $where[] = "parcels.id = (SELECT MIN(p2.id) FROM parcels p2 WHERE COALESCE(p2.group_token, p2.parcel_code) = $groupExpr)";

    $countSql = "SELECT COUNT(*) FROM parcels" . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);

    $sql = "SELECT parcels.*, oo.name AS origin_office_name, do.name AS destination_office_name,
                (SELECT COUNT(*) FROM parcels p3 WHERE COALESCE(p3.group_token,p3.parcel_code) = $groupExpr) item_count,
                NOT EXISTS (SELECT 1 FROM parcels p4 WHERE COALESCE(p4.group_token,p4.parcel_code) = $groupExpr AND p4.payment_status != 'paid') all_paid
            FROM parcels
            LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
            LEFT JOIN offices do ON do.id = parcels.destination_office_id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
        . ' ORDER BY parcels.created_at DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

    return View::render('admin/parcels/index', [
        'pageTitle' => 'Parcel List',
        'activeNav' => 'parcels',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Parcel list', 'url' => null]],
        'parcels' => $parcels,
        'status' => $status,
        'q' => $q,
        'mode' => $mode,
        'page' => $page,
        'pages' => $pages,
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
    if (Frontdesk::active()) {
        $where[] = 'parcels.parcel_code = :exact_code';
        $params['exact_code'] = trim((string)$request->input('code','')) ?: null;
    }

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

    if (Frontdesk::active()) {
        return View::render('frontdesk/parcels', ['pageTitle'=>'Release parcels',
            'activeNav'=>'parcels-waiting', 'parcels'=>$parcels], 'frontdesk');
    }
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
    // Every office, not just ones paired by an active route — a receiving
    // clerk needs to find a parcel regardless of whether a route between
    // its sending and receiving office still exists.
    $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();

    $where = ["parcels.status = 'in_transit'"];
    $params = [];
    if (Frontdesk::active()) {
        $where[] = 'parcels.parcel_code = :exact_code';
        $params['exact_code'] = trim((string)$request->input('code','')) ?: null;
    }

    $sendingOffice = (int) $request->input('sending_office', 0) ?: null;
    $receivingOffice = (int) $request->input('receiving_office', 0) ?: null;
    $from = (string) $request->input('start_date', date('Y-m-d'));
    $to = (string) $request->input('end_date', date('Y-m-d'));

    if ($role !== 'superadmin' && $officeId) {
        // Non-superadmin can only ever receive at their own office, so that
        // stays enforced regardless of what the Receiving office filter says.
        $where[] = 'parcels.destination_office_id = :office_id';
        $params['office_id'] = $officeId;
    } elseif ($receivingOffice) {
        $where[] = 'parcels.destination_office_id = :receiving_office';
        $params['receiving_office'] = $receivingOffice;
    }
    if ($sendingOffice) {
        $where[] = 'parcels.origin_office_id = :sending_office';
        $params['sending_office'] = $sendingOffice;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = 'DATE(parcels.created_at) BETWEEN :from AND :to';
        $params['from'] = $from;
        $params['to'] = $to;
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
        'pageTitle' => 'Receive Parcel',
        'activeNav' => 'parcels-receive',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Receive', 'url' => null]],
        'parcels' => $parcels,
        'offices' => $offices,
        'sendingOffice' => $sendingOffice,
        'receivingOffice' => $receivingOffice,
        'from' => $from, 'to' => $to,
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
    if (Frontdesk::active()) {
        $byCode = $pdo->prepare("SELECT id FROM parcels WHERE destination_office_id=? AND parcel_code=? AND status='in_transit'");
        $byCode->execute([$officeId,trim((string)($request->body['code'] ?? ''))]);
        $parcelIds = array_intersect($parcelIds,$byCode->fetchAll(PDO::FETCH_COLUMN));
        if (!$parcelIds) { http_response_code(422); exit('Check the parcel code and destination.'); }
    }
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
            if (!StaffRecords::receive($pdo,(int)$parcel['id'],(int)$_SESSION['admin_id'])) continue;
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

    if (Frontdesk::active()) {
        header('Location: /admin/parcels?mode=received',true,303);
        exit;
    }
    header('Location: /admin/parcels/waiting');
    exit;
});

$router->get('/admin/parcels/send', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $routes = ParcelStops::routes($pdo);
    return View::render('admin/parcels/send', [
        'pageTitle' => 'Send a Parcel — Ambasa Liner Admin',
        'activeNav' => 'parcels-send',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'routes' => $routes,

        'mpesaEnabled' => Daraja::isConfigured(),
        'errors' => [],
        'old' => [],
    ], 'admin');
});

// Dispatch — shared by admin/superadmin/manager and frontdesk (its frontdesk
// twin is in app/Routes/frontdesk.php); same filters, same table, same
// modal, same service calls either way, so the two never drift apart.
$router->get('/admin/parcels/dispatch', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();
    $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();
    $sendingOffice = (int) $request->input('sending_office', 0) ?: null;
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
        'pageTitle' => 'Dispatch — Ambasa Liner Admin', 'activeNav' => 'parcels-dispatch',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'parcels' => $parcels, 'from' => $from, 'to' => $to,
        'sendingOffice' => $sendingOffice, 'receivingOffice' => $receivingOffice,
        'offices' => $offices, 'trips' => $trips, 'buses' => $buses,
    ], 'admin');
});

$router->post('/admin/parcels/dispatch', function ($request) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    $pdo = Database::connection();
    $mode = (string) $request->input('mode', 'trip');
    $vehicleId = (int) $request->input($mode === 'trip' ? 'trip_id' : 'bus_id', 0);
    $parcelIds = (array) $request->input('parcel_ids', []);
    \App\Services\ParcelDispatch::dispatch($pdo, $parcelIds, $mode, $vehicleId, (int) $_SESSION['admin_id']);
    header('Location: /admin/parcels/dispatch');
    exit;
});

$router->get('/admin/parcels/item-prices', function () use ($requireAdmin) {
    $requireAdmin();

    $prices = Database::connection()->query('SELECT * FROM parcel_item_prices ORDER BY item_name')->fetchAll();
    return View::render('admin/parcels/item-prices', [
        'pageTitle' => 'Item prices — Ambasa Liner Admin',
        'activeNav' => 'parcels-item-prices',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'prices' => $prices,
    ], 'admin');
});

$router->post('/admin/parcels/item-prices', function ($request) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    $name = trim((string) $request->input('item_name'));
    $price = ParcelPrice::parse($request->input('price'));
    if ($name === '' || mb_strlen($name) > 191 || $price === null) {
        http_response_code(422);
        exit('Enter a valid item name and price.');
    }
    Database::connection()->prepare(
        'INSERT INTO parcel_item_prices (item_name, price) VALUES (:name, :price)
         ON DUPLICATE KEY UPDATE price = :price'
    )->execute(['name' => $name, 'price' => $price]);
    header('Location: /admin/parcels/item-prices');
    exit;
});

$router->post('/admin/parcels/item-prices/{id}/delete', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    Database::connection()->prepare('DELETE FROM parcel_item_prices WHERE id = ?')->execute([(int) $params['id']]);
    header('Location: /admin/parcels/item-prices');
    exit;
});

$router->post('/admin/parcels', function ($request) use ($requireAdmin, $notifyOfficeStaffSms) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();

    $routes = ParcelStops::routes($pdo);
    $routeId = (int)$request->input('route_select');
    $route = $routes[$routeId] ?? null;
    $travelDate = (string)$request->input('travel_date');
    $errors = [];
    try {
        if (!$route) throw new DomainException('Select an active route.');
        $segment = ParcelStops::segment($route,(string)$request->input('pickup_key'),(string)$request->input('dropoff_key'));
        $originOfficeId = $segment['start']['office_id'];
        $destinationOfficeId = $segment['end']['office_id'];
        $origin = $segment['start']['name'];
        $destination = $segment['end']['name'];
    } catch (DomainException $error) {
        $errors[] = $error->getMessage();
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$travelDate) || date('Y-m-d',strtotime($travelDate)) !== $travelDate || $travelDate < date('Y-m-d')) {
        $errors[] = 'Choose a valid travel date from today onward.';
    }

    try {
        $batch = ParcelBatch::prepare($request->body,Daraja::isConfigured());
    } catch (DomainException $error) {
        $errors[] = $error->getMessage();
    }

    $senderName = trim((string) $request->input('sender_name'));
    $senderId = trim((string) $request->input('sender_id_number')) ?: null;
    $senderPhone = Sms::localMobile((string) $request->input('sender_phone'));

    $recipientName = trim((string) $request->input('recipient_name'));
    $recipientId = trim((string) $request->input('recipient_id_number')) ?: null;
    $recipientPhone = Sms::localMobile((string) $request->input('recipient_phone'));

    if ($senderName === '' || $senderPhone === '') $errors[] = 'Sender name and phone are required.';
    if ($recipientName === '' || $recipientPhone === '') $errors[] = 'Recipient name and phone are required.';
    if (!$errors) {
        require_once BASE_PATH . '/database/generate_trips.php';
        create_trip_for_route_date($pdo,$route,$travelDate);
        $run = $pdo->prepare("SELECT id FROM trips WHERE route_id=? AND travel_date=? AND status='scheduled'
            AND office_id=? AND arrival_office_id=? ORDER BY id LIMIT 1");
        $run->execute([$routeId,$travelDate,$route['office_id'],$route['arrival_office_id']]);
        $tripId = $run->fetchColumn();
        if (!$tripId) $errors[] = 'No scheduled bus for this direction and date.';
    }
    if ($errors) {
        return View::render('admin/parcels/send', [
            'pageTitle' => 'Send a Parcel — Ambasa Liner Admin',
            'activeNav' => 'parcels-send',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'routes' => $routes,

            'mpesaEnabled' => Daraja::isConfigured(),
            'errors' => $errors,
            'old' => $request->body,
        ], 'admin');
    }

    $saved = ParcelBatch::save($pdo,$batch,[
        'origin_office_id'=>$originOfficeId,'destination_office_id'=>$destinationOfficeId,
        'trip_id'=>$tripId,'origin'=>$origin,'destination'=>$destination,
        'sender_name'=>$senderName,'sender_id'=>$senderId,'sender_phone'=>$senderPhone,
        'recipient_name'=>$recipientName,'recipient_id'=>$recipientId,'recipient_phone'=>$recipientPhone,
        'recorded_by'=>$_SESSION['admin_id'],
    ]);
    $ids = array_column($saved,'id');
    $notice = '';
    if ($batch['method']==='mpesa') {
        $params = implode(',',array_fill(0,count($ids),'?'));
        if ($batch['reference']===null) {
            $msisdn = preg_replace('/^0/', '254', $senderPhone);
            $result = Daraja::stkPush($msisdn,(int)$batch['total'],$saved[0]['receipt'],'Ambasa Liner parcel');
            if ($result['ok']) {
                $pdo->prepare("UPDATE parcels SET mpesa_checkout_id=? WHERE id IN ($params)")
                    ->execute([$result['checkout_request_id'],...$ids]);
                $notice = 'Waiting for M-Pesa confirmation.';
            } else {
                $notice = 'M-Pesa prompt failed. Parcels saved with payment pending.';
            }
        } else {
            $notice = 'M-Pesa recorded manually · '.$batch['reference'];
        }
    }
    $_SESSION['parcel_batch'] = ['user'=>$_SESSION['admin_id'],'items'=>$saved,'total'=>$batch['total'],'notice'=>$notice];

    \App\Services\ParcelRegistration::notify($saved,$senderPhone,$recipientPhone,$origin,$destination);
    header('Location: /admin/parcels?receipt='.$ids[0]);
    exit;
});

$router->get('/admin/parcels/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare("SELECT parcels.*, oo.name origin_office_name, do.name destination_office_name,
        creator.name created_by_name
        FROM parcels
        LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
        LEFT JOIN offices do ON do.id = parcels.destination_office_id
        LEFT JOIN admin_users creator ON creator.id = parcels.recorded_by
        WHERE parcels.id = :id");
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();
    if (!$parcel) { http_response_code(404); exit('Parcel not found.'); }

    $groupKey = $parcel['group_token'] ?: $parcel['parcel_code'];
    $items = $pdo->prepare('SELECT * FROM parcels WHERE COALESCE(group_token, parcel_code) = :group ORDER BY id');
    $items->execute(['group' => $groupKey]);
    $items = $items->fetchAll();

    $total = array_sum(array_map(fn($row) => $row['cost'] * $row['quantity'], $items));
    $allPaid = !array_filter($items, fn($row) => $row['payment_status'] !== 'paid');
    $buses = $pdo->query('SELECT id, name, plate_number FROM buses ORDER BY name')->fetchAll();

    return View::render('admin/parcels/show', [
        'pageTitle' => 'Parcel Details',
        'activeNav' => 'parcels',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'parcel' => $parcel,
        'items' => $items,
        'total' => $total,
        'allPaid' => $allPaid,
        'buses' => $buses,
        'isSuperadmin' => ($_SESSION['admin_role'] ?? 'admin') === 'superadmin',
    ], 'admin');
});

$router->post('/admin/parcels/{id}/notify', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $stmt = Database::connection()->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();

    if ($parcel) {
        StaffRecords::receive(Database::connection(),(int)$parcel['id'],(int)$_SESSION['admin_id']);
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
    if ($idNumber === '') { http_response_code(422); exit('Enter the recipient ID number.'); }
    if (Frontdesk::active() && !hash_equals($parcel['parcel_code'],(string)($request->body['code'] ?? ''))) {
        http_response_code(422); exit('Verify the parcel code and recipient ID.');
    }
    if ($parcel['recipient_id_number'] && $idNumber !== $parcel['recipient_id_number']) {
        header('Location: /admin/parcels?error=id_mismatch');
        exit;
    }

    $release = $pdo->prepare("UPDATE parcels SET status='picked_up', picked_up_at=NOW(), picked_up_by=?,
        recipient_id_number = COALESCE(recipient_id_number, ?) WHERE id=? AND status='arrived'");
    $release->execute([(int) $_SESSION['admin_id'], $idNumber, $parcel['id']]);
    if (!$release->rowCount()) { http_response_code(409); exit('Parcel is not awaiting collection.'); }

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

// Lets the agent who sent a parcel void their own mistaken entry, as long as
// nobody has touched it since (still in_transit) — it drops out of sales and
// company totals immediately (same exclusion as a processed refund), but
// unlike /refund above it never posts an expense: no money actually moved.
$router->post('/admin/parcels/{id}/cancel', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();

    $accountType = $_SESSION['admin_account_type'] ?? '';
    $isOwnParcel = $parcel && (int) $parcel['recorded_by'] === (int) $_SESSION['admin_id'];
    $canOverride = in_array($accountType, ['admin', 'superadmin', 'manager'], true);

    if (!$parcel || $parcel['status'] !== 'in_transit' || !($isOwnParcel || $canOverride)) {
        http_response_code(422);
        exit('This parcel can no longer be deleted — it has already moved past sending, or is not yours.');
    }

    $pdo->prepare("UPDATE parcels SET status = 'refunded' WHERE id = :id")->execute(['id' => $parcel['id']]);

    header('Location: ' . ($request->input('return') ?: '/admin/parcels'));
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
    // A date in the past is allowed too — read-only browsing of an earlier
    // day's trips and who was on them, not a route to sell against a trip
    // that's already run.
    $browseDate = (string) $request->input('date', '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $browseDate) || date('Y-m-d', strtotime($browseDate)) !== $browseDate) {
        $browseDate = date('Y-m-d');
    }
    $isPastDate = $browseDate < date('Y-m-d');
    if (!$isPastDate) {
        require_once BASE_PATH . '/database/generate_trips.php';
        generate_trips_for_date($pdo, $browseDate);
    }
    if (Frontdesk::active()) {
        $schedule = FrontdeskBooking::schedule($pdo, $browseDate, (int)$officeId, $request->query);
        if ($schedule['runs']) {
            $run = reset($schedule['runs']);
            $filter = http_build_query(array_intersect_key($schedule,array_flip(['pickup','dropoff'])));
            header('Location: /admin/bookings/trip/'.$run['id'].'?'.$filter);
            exit;
        }
        return View::render('frontdesk/routes', compact('schedule','browseDate') + [
            'pageTitle'=>'New booking', 'activeNav'=>'bookings',
        ], 'frontdesk');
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
        "SELECT trips.*, buses.name AS bus_name, COALESCE(buses.total_seats,49) AS total_seats, buses.seat_layout, offices.name AS office_name,
                (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS seats_taken
         FROM trips
         LEFT JOIN buses ON buses.id = trips.bus_id
         LEFT JOIN offices ON offices.id = trips.office_id
         JOIN routes ON routes.id = trips.route_id
         WHERE trips.travel_date = :browse_date AND trips.status IN ('scheduled', 'departed', 'arrived')
           AND routes.is_active = 1 AND routes.price > 0
           AND trips.office_id = routes.office_id AND trips.arrival_office_id = routes.arrival_office_id
           AND trips.price > 0
           {$officeFilter}
         ORDER BY (trips.status='scheduled') DESC, trips.departure_time, trips.id"
    );
    $stmt->execute($params);
    // Every scheduled bus on this route and date — if two vehicles run the
    // same route the same day, staff need to see and book both, not just one.
    $trips = [];
    foreach ($stmt as $tripRow) {
        $tripRow['total_seats'] = count(BusLayout::labels(BusLayout::decode($tripRow['seat_layout'],(int)$tripRow['total_seats'])));
        $trips[] = $tripRow;
    }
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
    $from = (string) $request->input('from', $request->input('date', date('Y-m-d')));
    $to = (string) $request->input('to', $request->input('date', date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = date('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];

    $selectCols = "trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                   offices.name AS office_name, booked.name AS booked_by_name, bookedOffice.name AS booked_by_office_name";
    $selectJoins = "LEFT JOIN admin_users booked ON booked.id = trip_passengers.created_by
                    LEFT JOIN offices bookedOffice ON bookedOffice.id = booked.office_id";
    // A reset booking is kept visible (with an Undo Reset button) instead of
    // vanishing, so staff always have a clear place to undo their own reset.
    $activeOrResettable = "(trip_passengers.payment_status != 'failed' OR trip_passengers.reset_backup IS NOT NULL)";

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
                 {$selectJoins}
                 WHERE trip_passengers.trip_id = :trip_id AND {$activeOrResettable}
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
             {$selectJoins}
             WHERE {$activeOrResettable} {$officeFilter}
               AND (trip_passengers.passenger_name LIKE :q1 OR trip_passengers.phone LIKE :q2
                    OR trip_passengers.receipt_number LIKE :q3 OR trip_passengers.pnr LIKE :q4)
             ORDER BY trips.travel_date DESC, trips.departure_time DESC
             LIMIT 300"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } else {
        $officeFilter = ($role !== 'superadmin' && $officeId) ? 'AND (trips.office_id = :office_id OR trips.office_id IS NULL)' : '';
        $params = ['from' => $from, 'to' => $to];
        if ($officeFilter) {
            $params['office_id'] = $officeId;
        }

        // A bus still marked 'scheduled' from the day before `from` hasn't
        // departed yet, so staff keep booking it as if it were still "today's"
        // bus — it must stay visible here even though its own travel_date is
        // yesterday's.
        $stmt = $pdo->prepare(
            "SELECT {$selectCols}
             FROM trip_passengers
             JOIN trips ON trips.id = trip_passengers.trip_id
             LEFT JOIN offices ON offices.id = trips.office_id
             {$selectJoins}
             WHERE {$activeOrResettable}
               AND (trips.travel_date BETWEEN :from AND :to
                    OR (trips.travel_date = DATE_SUB(:from, INTERVAL 1 DAY) AND trips.status = 'scheduled'))
               {$officeFilter}
             ORDER BY trips.travel_date ASC, trips.departure_time ASC, trip_passengers.seat_number ASC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    }

    $activeRows = array_values(array_filter($rows, fn($r) => $r['payment_status'] !== 'failed'));
    $tripSummary = ($mode === 'trip' && $trip) ? \App\Services\TripSummary::build($trip, $activeRows) : null;
    $destinationBreakdown = \App\Services\TripSummary::destinationBreakdown($activeRows);

    return View::render('admin/bookings/travel-list-search', [
        'pageTitle' => 'Travel List — Ambasa Liner Admin',
        'activeNav' => 'travel-list',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'q' => $q,
        'rows' => $rows,
        'trip' => $trip,
        'mode' => $mode,
        'from' => $from,
        'to' => $to,
        'tripSummary' => $tripSummary,
        'destinationBreakdown' => $destinationBreakdown,
    ], 'admin');
});

// Excel download of a single trip's Travel List — same columns as the
// on-screen "Booked Customers" table, in the same order, minus the Action
// column (which only makes sense as clickable buttons on screen).
$router->get('/admin/travel-list/trip.xlsx', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();
    $tripId = (int) $request->input('trip_id', 0);
    if (!$tripId) { http_response_code(422); exit('A trip ID is required.'); }

    $tripStmt = $pdo->prepare('SELECT trips.*, offices.name AS office_name FROM trips LEFT JOIN offices ON offices.id = trips.office_id WHERE trips.id = :id');
    $tripStmt->execute(['id' => $tripId]);
    $trip = $tripStmt->fetch();
    if (!$trip) { http_response_code(404); exit('Trip not found.'); }

    $stmt = $pdo->prepare(
        "SELECT trip_passengers.* FROM trip_passengers
         WHERE trip_passengers.trip_id = :trip_id AND (trip_passengers.payment_status != 'failed' OR trip_passengers.reset_backup IS NOT NULL)
         ORDER BY trip_passengers.seat_number ASC"
    );
    $stmt->execute(['trip_id' => $tripId]);
    $passengers = $stmt->fetchAll();

    $rows = [];
    foreach ($passengers as $i => $r) {
        $original = (float) ($r['amount'] ?? 0);
        $final = (float) ($r['amount_paid'] ?? 0);
        $topUp = $final - $original > 0 ? $final - $original : 0;
        $checkIn = $r['payment_status'] === 'failed' ? 'Reset' : ($r['boarded'] ? 'Checked In' : 'Yet To Check In');
        $onboarded = $r['payment_status'] === 'failed' ? '' : ($r['boarded'] ? 'Onboarded' : 'Yet to onboard');
        $rows[] = [
            $i + 1, date('M j, Y', strtotime($r['created_at'])), $r['receipt_number'] ?: '—',
            $r['pickup_point'] ?: $trip['origin'], $r['dropoff_point'] ?: $trip['destination'],
            $r['seat_label'] ?: $r['seat_number'], $r['passenger_name'], $r['phone'] ?: '—',
            $r['id_number'] ?: '—', $r['pnr'] ?: '—',
            !empty($r['has_parcel']) && $r['parcel_price'] !== null ? 'KES ' . number_format((float) $r['parcel_price'], 2) : '—',
            $checkIn, $onboarded, number_format($original, 2), number_format($topUp, 2), number_format($final, 2),
            $r['payment_status'] === 'failed' ? '—' : ucfirst($r['payment_method'] ?: 'pending'),
        ];
    }

    $title = 'AMBASA LINER — Travel List';
    $subtitle = $trip['origin'] . ' to ' . $trip['destination'] . ' | ' . date('d M Y', strtotime($trip['travel_date']))
        . ' at ' . date('H:i', strtotime($trip['departure_time'])) . ' | ' . ($trip['office_name'] ?? 'All offices');

    $bytes = SimpleXlsx::build($title, $subtitle, [
        '#', 'Booking Date', 'Booking ID', 'Pickup', 'Dropoff', 'Seat', 'Name', 'Phone', 'National ID',
        'Parcel PNR', 'Parcel Price', 'Check In Status', 'Onboarded', 'Original Amount', 'Top-up', 'Final Amount', 'Pay',
    ], $rows);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="travel-list-trip-' . $tripId . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

// CSV download of the Travel List — same filters (trip_id / q / from+to) as
// the page itself, so "Download CSV" just re-submits the current view as CSV.
$router->get('/admin/travel-list.csv', function ($request) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $q = trim((string) $request->input('q', ''));
    $tripId = (int) $request->input('trip_id', 0);
    $from = (string) $request->input('from', $request->input('date', date('Y-m-d')));
    $to = (string) $request->input('to', $request->input('date', date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from)) $from = date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) $to = date('Y-m-d');
    if ($from > $to) [$from, $to] = [$to, $from];

    $selectCols = "trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                   booked.name AS booked_by_name";
    $selectJoins = "LEFT JOIN admin_users booked ON booked.id = trip_passengers.created_by";
    $activeOrResettable = "(trip_passengers.payment_status != 'failed' OR trip_passengers.reset_backup IS NOT NULL)";

    if ($tripId) {
        $stmt = $pdo->prepare(
            "SELECT {$selectCols} FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
             {$selectJoins} WHERE trip_passengers.trip_id = :trip_id AND {$activeOrResettable}
             ORDER BY trip_passengers.seat_number ASC"
        );
        $stmt->execute(['trip_id' => $tripId]);
    } elseif ($q !== '') {
        $officeFilter = ($role !== 'superadmin' && $officeId) ? 'AND (trips.office_id = :office_id OR trips.office_id IS NULL)' : '';
        $params = ['q1' => '%' . $q . '%', 'q2' => '%' . $q . '%', 'q3' => '%' . $q . '%', 'q4' => '%' . $q . '%'];
        if ($officeFilter) $params['office_id'] = $officeId;
        $stmt = $pdo->prepare(
            "SELECT {$selectCols} FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
             {$selectJoins} WHERE {$activeOrResettable} {$officeFilter}
               AND (trip_passengers.passenger_name LIKE :q1 OR trip_passengers.phone LIKE :q2
                    OR trip_passengers.receipt_number LIKE :q3 OR trip_passengers.pnr LIKE :q4)
             ORDER BY trips.travel_date DESC, trips.departure_time DESC LIMIT 300"
        );
        $stmt->execute($params);
    } else {
        $officeFilter = ($role !== 'superadmin' && $officeId) ? 'AND (trips.office_id = :office_id OR trips.office_id IS NULL)' : '';
        $params = ['from' => $from, 'to' => $to];
        if ($officeFilter) $params['office_id'] = $officeId;
        $stmt = $pdo->prepare(
            "SELECT {$selectCols} FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
             {$selectJoins} WHERE {$activeOrResettable}
               AND (trips.travel_date BETWEEN :from AND :to
                    OR (trips.travel_date = DATE_SUB(:from, INTERVAL 1 DAY) AND trips.status = 'scheduled'))
               {$officeFilter}
             ORDER BY trips.travel_date ASC, trips.departure_time ASC, trip_passengers.seat_number ASC"
        );
        $stmt->execute($params);
    }
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="travel-list-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Receipt', 'PNR', 'Passenger', 'Phone', 'Seat', 'Pickup', 'Dropoff', 'Travel Date', 'Departure', 'Channel', 'Payment Method', 'Payment Status', 'Amount Paid', 'Booked By']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['receipt_number'], $r['pnr'], $r['passenger_name'], $r['phone'], $r['seat_label'] ?? $r['seat_number'],
            $r['pickup_point'] ?: $r['origin'], $r['dropoff_point'] ?: $r['destination'],
            $r['travel_date'], $r['departure_time'], $r['channel'], $r['payment_method'], $r['payment_status'],
            $r['amount_paid'], $r['booked_by_name'] ?: ($r['channel'] === 'online' ? 'Online' : ''),
        ]);
    }
    fclose($out);
    exit;
});

// Printable thermal/A4 ticket slip, reprintable from the Travel List history.
// Ticket management page — the booking's details plus Swap/Cancel/Complete
// payment actions, as opposed to /admin/receipt/ticket which prints the
// thermal slip. This is what "View" from the booking list opens.
$router->get('/admin/bookings/ticket/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                trips.status AS trip_status, booked.name AS booked_by_name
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

    $group = $pdo->prepare(
        "SELECT trip_passengers.* FROM trip_passengers
         WHERE group_token = :token AND trip_id = :trip_id ORDER BY seat_number"
    );
    $group->execute(['token' => $p['group_token'], 'trip_id' => $p['trip_id']]);
    $passengers = $group->fetchAll() ?: [$p];

    $trip = $pdo->prepare('SELECT bus_id, seat_layout, total_seats FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
    $trip->execute(['id' => $p['trip_id']]);
    $busRow = $trip->fetch();
    $layout = \App\Support\BusLayout::decode($busRow['seat_layout'] ?? null, (int) ($busRow['total_seats'] ?: 49));
    $labels = \App\Support\BusLayout::labels($layout);
    $takenStmt = $pdo->prepare("SELECT seat_number FROM trip_passengers WHERE trip_id = :trip AND payment_status != 'failed'");
    $takenStmt->execute(['trip' => $p['trip_id']]);
    $taken = $takenStmt->fetchAll(PDO::FETCH_COLUMN);
    $availableSeats = [];
    foreach (array_filter($layout['seats'], fn($seat) => empty($seat['staff'])) as $seat) {
        if (!in_array($seat['number'], $taken, true)) {
            $availableSeats[$seat['number']] = $labels[$seat['number']] ?? (string) $seat['number'];
        }
    }

    return View::render('admin/bookings/ticket', [
        'pageTitle' => 'Booking details',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Booking list', 'url' => '/admin/bookings'], ['label' => 'Booking details', 'url' => null]],
        'ticket' => $p,
        'passengers' => $passengers,
        'canCancel' => ($_SESSION['admin_account_type'] ?? '') !== 'frontdesk',
        'canTransfer' => \App\Services\SeatTransfer::allowed($_SESSION, ['status' => $p['trip_status']], $p),
        'availableSeats' => $availableSeats,
    ], 'admin');
});

// Swap ticket seat — moves a passenger to a different seat on a different
// trip entirely (a different travel date/route), not just another seat on
// the same bus. Reuses FrontdeskBooking::schedule (the same schedule
// builder the walk-in booking flow uses) and the shared seat-bus component
// so the schedule table and bus layout look identical everywhere.
$router->get('/admin/bookings/passenger/{id}/swap', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                trips.status AS trip_status, trips.office_id, trips.route_id
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.id = :id"
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $p = $stmt->fetch();
    if (!$p) { http_response_code(404); exit('Not found'); }

    if (!\App\Services\SeatTransfer::allowed($_SESSION, ['status' => $p['trip_status']], $p)) {
        http_response_code(403);
        exit('This booking cannot be swapped.');
    }

    $dateProvided = $request->input('date') !== null && $request->input('date') !== '';
    $date = (string) $request->input('date', $p['travel_date']);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = $p['travel_date'];

    // Locked to this passenger's own route (e.g. Nairobi–Moyale) — every bus
    // running that route on the chosen date, not a free pickup/dropoff
    // search across the whole network.
    $runsStmt = $pdo->prepare(
        "SELECT trips.id, trips.departure_time, trips.bus_id, buses.name AS bus_name, buses.seat_layout,
                COALESCE(buses.total_seats, 49) AS total_seats
         FROM trips LEFT JOIN buses ON buses.id = trips.bus_id
         WHERE trips.route_id = :route AND trips.travel_date = :date AND trips.status = 'scheduled'
         ORDER BY trips.departure_time"
    );
    $runsStmt->execute(['route' => $p['route_id'], 'date' => $date]);
    $runs = [];
    foreach ($runsStmt->fetchAll() as $run) {
        $layout = BusLayout::decode($run['seat_layout'] ?? null, (int) $run['total_seats']);
        $takenStmt = $pdo->prepare("SELECT seat_number FROM trip_passengers WHERE trip_id = :trip AND payment_status != 'failed'");
        $takenStmt->execute(['trip' => $run['id']]);
        $taken = $takenStmt->fetchAll(PDO::FETCH_COLUMN);
        $open = count(array_diff(array_keys(BusLayout::labels($layout)), $taken));
        $runs[(int) $run['id']] = [
            'id' => (int) $run['id'], 'route' => $p['origin'] . '-' . $p['destination'],
            'bus_name' => $run['bus_name'] ?: 'Unassigned', 'time' => $run['departure_time'], 'available' => $open,
        ];
    }

    $routeStops = RouteStops::list($pdo, (int) $p['route_id']);

    $toTripId = (int) $request->input('to_trip_id', 0);
    $seatPanel = null;
    if ($toTripId && isset($runs[$toTripId])) {
        $tripRow = $pdo->prepare('SELECT bus_id, seat_layout, total_seats FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
        $tripRow->execute(['id' => $toTripId]);
        $busRow = $tripRow->fetch();
        $layout = BusLayout::decode($busRow['seat_layout'] ?? null, (int) ($busRow['total_seats'] ?: 49));
        $takenStmt = $pdo->prepare("SELECT seat_number, payment_status FROM trip_passengers WHERE trip_id = :trip AND payment_status != 'failed'");
        $takenStmt->execute(['trip' => $toTripId]);
        $booked = $reserved = [];
        foreach ($takenStmt->fetchAll() as $row) {
            if ($row['payment_status'] === 'paid') $booked[] = (int) $row['seat_number'];
            else $reserved[] = (int) $row['seat_number'];
        }
        $seatPanel = ['layout' => $layout, 'booked' => $booked, 'reserved' => $reserved];
    }

    return View::render('admin/bookings/swap-seat', [
        'pageTitle' => 'Swap ticket seat',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Booking list', 'url' => '/admin/bookings'],
            ['label' => 'Booking details', 'url' => '/admin/bookings/ticket/' . (int) $p['id']], ['label' => 'Swap seat', 'url' => null]],
        'ticket' => $p,
        'date' => $date,
        'dateProvided' => $dateProvided,
        'runs' => $runs,
        'routeStops' => $routeStops,
        'toTripId' => $toTripId,
        'seatPanel' => $seatPanel,
    ], 'admin');
});

$router->post('/admin/bookings/passenger/{id}/swap', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    $pdo = Database::connection();
    $toTripId = (int) $request->input('to_trip_id');
    $seatNumber = (int) $request->input('seat_number');
    $pickupPoint = trim((string) $request->input('pickup_point'));
    $dropoffPoint = trim((string) $request->input('dropoff_point'));
    $chargePenalty = $request->input('charge_penalty') ? 1 : 0;

    if (!$toTripId || !$seatNumber) {
        $_SESSION['flash_error'] = 'Choose a trip and a seat before confirming the swap.';
        header('Location: /admin/bookings/passenger/' . (int) $params['id'] . '/swap');
        exit;
    }

    try {
        $result = SeatTransfer::transferToTrip($pdo, $_SESSION, (int) $params['id'], $toTripId, $seatNumber);
        if ($pickupPoint !== '' || $dropoffPoint !== '') {
            $update = $pdo->prepare('UPDATE trip_passengers SET pickup_point = COALESCE(NULLIF(:pickup, \'\'), pickup_point), dropoff_point = COALESCE(NULLIF(:dropoff, \'\'), dropoff_point) WHERE id = :id');
            $update->execute(['pickup' => $pickupPoint, 'dropoff' => $dropoffPoint, 'id' => (int) $params['id']]);
        }
        \App\Services\ActivityLog::record(Database::connection(), (int) $_SESSION['admin_id'], $_SESSION['admin_name'] ?? null,
            $_SESSION['admin_account_type'] ?? null, 'POST', $request->path,
            "Swapped {$result['passenger_name']} from trip {$result['from_trip_id']} to trip {$result['to_trip_id']}, seat {$seatNumber}" . ($chargePenalty ? ' (penalty charged)' : ''));

        $trip = $pdo->prepare('SELECT travel_date, departure_time, origin, destination FROM trips WHERE id = :id');
        $trip->execute(['id' => $toTripId]);
        $toTrip = $trip->fetch();
        $phone = $pdo->prepare('SELECT phone FROM trip_passengers WHERE id = :id');
        $phone->execute(['id' => (int) $params['id']]);
        $passengerPhone = $phone->fetchColumn();
        if ($passengerPhone && $toTrip) {
            $seatLabel = $pdo->prepare('SELECT seat_label FROM trip_passengers WHERE id = :id');
            $seatLabel->execute(['id' => (int) $params['id']]);
            Sms::send($passengerPhone, "Ambasa Liner: your ticket has been swapped to " . date('M j, Y', strtotime($toTrip['travel_date']))
                . " at " . date('H:i', strtotime($toTrip['departure_time'])) . ", {$toTrip['origin']} to {$toTrip['destination']}, seat "
                . ($seatLabel->fetchColumn() ?: $seatNumber) . ".");
        }
        header('Location: /admin/bookings/ticket/' . (int) $params['id'] . '?swapped=1');
    } catch (DomainException $error) {
        http_response_code(422);
        exit(e($error->getMessage()) . ' Go back and try again.');
    }
    exit;
});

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
    if ($isReprint) {
        $pdo->prepare(
            'UPDATE trip_passengers SET reprint_count = reprint_count + 1, last_reprinted_at = NOW(), last_reprinted_by = :admin_id WHERE id = :id'
        )->execute(['admin_id' => $adminId, 'id' => $p['id']]);
    }

    $paperSize = $_SESSION['admin_printer_paper_size'] ?? 'thermal80';
    $autoPrint = ($_SESSION['admin_printer_auto_print'] ?? '1') === '1';
    $tickets = [$p];
    $desk = ($_SESSION['admin_account_type'] ?? '') === 'frontdesk';
    $sale = $desk && $request->input('sale') === '1' && !$isReprint;
    $printJob = $_SESSION['ticket_print'][$p['id']] ?? null;
    if ($sale && $p['group_token'] && $request->input('group') === '1') {
        $group = $pdo->prepare("SELECT tp.*, t.origin, t.destination, t.travel_date, t.departure_time,
                u.name AS booked_by_name
            FROM trip_passengers tp JOIN trips t ON t.id=tp.trip_id LEFT JOIN admin_users u ON u.id=tp.created_by
            WHERE tp.group_token=? AND tp.trip_id=? AND tp.created_by=? AND tp.channel='office' ORDER BY tp.id");
        $group->execute([$p['group_token'],$p['trip_id'],$adminId]);
        $tickets = $group->fetchAll();
    }
    // Only the just-completed-sale flow needs to pause on an unpaid status
    // (the M-Pesa prompt might still be in flight) — reprinting an older
    // ticket must always show the real receipt, whatever its current status,
    // same as it already does for every other account type.
    if ($sale && array_diff(array_column($tickets, 'payment_status'), ['paid'])) {
        header('Cache-Control: no-store');
        return View::render('frontdesk/payment-status', [
            'tripId'=>(int)$p['trip_id'],
            'failed'=>in_array('failed', array_column($tickets,'payment_status'), true),
            'waiting'=>!empty($p['mpesa_checkout_id']) && ($printJob['expires'] ?? 0) > time(),
        ], null);
    }
    if ($sale) {
        $autoPrint = ($printJob['expires'] ?? 0) > time();
        unset($_SESSION['ticket_print'][$p['id']]);
        header('Cache-Control: no-store');
    }
    $slips = array_map(fn($ticket) => ticket_slip($ticket, $isReprint), $tickets);
    $preview = $request->input('preview') === '1';
    return View::render('admin/receipt-slip', [
        'slips'=>$slips, 'paperSize'=>$paperSize, 'autoPrint'=>$preview ? false : $autoPrint, 'hidePrintButton'=>$preview,
        'nextTrip'=>$desk ? (int)$p['trip_id'] : null,
        'smsFailed'=>$sale && !empty($printJob['smsFailed']),
    ] + $slips[0], null);
});

function ticket_slip(array $p, bool $isReprint): array
{
    $p['origin'] = $p['pickup_point'] ?: $p['origin'];
    $p['destination'] = $p['dropoff_point'] ?: $p['destination'];
    $servedBy = $p['booked_by_name'] ?: 'Online booking';

    return [
        'docType' => 'Ticket',
        'docNoLabel' => 'Ticket No.',
        'docNo' => $p['receipt_number'],
        'scheduleNote' => 'Schedule ' . date('g a', strtotime($p['departure_time'])),
        'parcelNo' => null,
        'fields' => [
            ['label' => 'Passenger Name', 'value' => $p['passenger_name'], 'bold' => true],
            ...($p['payment_method']==='mpesa' && !empty($p['payment_reference'])
                ? [['label'=>'M-Pesa (manual)','value'=>$p['payment_reference']]] : []),
            ...(!empty($p['pnr']) ? [['label' => 'Parcel PNR', 'value' => $p['pnr']]] : []),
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
        'servedBy' => $isReprint ? ($_SESSION['admin_name'] ?? $servedBy) : $servedBy,
        'servedAt' => date('n/j/Y g:i a'),
        'reprinted' => $isReprint,
        'reprintedAt' => date('n/j/Y g:i a'),
        'logoPath' => setting('receipt_logo_path', '/assets/img/logo-ambasa-liner.png'),
    ];
}

function open_ticket_sale(int $id, bool $group, bool $smsFailed): never
{
    $_SESSION['ticket_print'] = array_filter($_SESSION['ticket_print'] ?? [], fn($job) => $job['expires'] > time());
    $_SESSION['ticket_print'][$id] = ['expires'=>time()+180, 'smsFailed'=>$smsFailed];
    header('Location: /admin/receipt/ticket/'.$id.'?sale=1'.($group ? '&group=1' : ''), true, 303);
    exit;
}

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

    return View::render('admin/receipt-slip', [
        'docType' => 'Parcel',
        'docNoLabel' => 'Parcel No.',
        'docNo' => $p['parcel_code'],
        'parcelPinNo' => setting('receipt_pin', '0000'),
        'parcelCode' => $p['parcel_code'],
        'waybillNo' => $p['waybill_number'] ?: $p['receipt_number'],
        'totalItems' => (int) $p['quantity'],
        'senderName' => $p['sender_name'],
        'senderPhone' => $p['sender_phone'],
        'origin' => strtoupper($p['origin']),
        'recipientName' => $p['recipient_name'],
        'recipientPhone' => $p['recipient_phone'],
        'destination' => strtoupper($p['destination']),
        'priorityText' => $p['at_owners_risk'] ? "Owner's risk" : 'None',
        'deliveredTo' => $p['delivered_at_office'] ?: 'Office',
        'content' => $p['item_name'] . ($p['packaging_type'] ? ' ' . $p['packaging_type'] : ''),
        'qty' => (int) $p['quantity'],
        'itemCode' => $p['receipt_number'],
        'weight' => $p['weight'] !== null ? rtrim(rtrim(number_format((float)$p['weight'],2), '0'), '.') : '0',
        'paymentType' => strtoupper($p['payment_method']),
        'amountText' => number_format($p['cost'], 0),
        'createdOn' => date('M j, Y, g:i a', strtotime($p['created_at'])),
        'servedBy' => $servedBy,
        'servedAt' => date('n/j/Y g:i a'),
        'reprinted' => $isReprint,
        'reprintedAt' => date('n/j/Y g:i a'),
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
                $destPath = PUBLIC_PATH . '/assets/img/' . $destName;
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
require __DIR__.'/profile.php';

// Lets admin/superadmin/manager pick between the current sidebar layout and
// the frontdesk-style top-nav layout — purely a display preference.
$router->get('/admin/layout-preference', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $_SESSION['admin_layout'] = $request->input('set') === 'classic' ? 'classic' : 'modern';
    $back = (string) $request->input('back', '/admin/dashboard');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) $back = '/admin/dashboard';
    header('Location: ' . $back);
    exit;
});

$router->get('/admin/notifications', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $db = Database::connection();
    $role = $_SESSION['admin_account_type'] ?? '';
    $offices = in_array($role,['superadmin','admin'],true)
        ? $db->query('SELECT id,name,main_location FROM offices ORDER BY main_location,name')->fetchAll() : [];
    $inbox = Inbox::open($db,(int)$_SESSION['admin_id'],max(0,(int)$request->input('before',0)));
    return View::render('admin/notifications',$inbox+compact('role','offices')+[
        'pageTitle'=>'Notifications','activeNav'=>'notifications','adminName'=>$_SESSION['admin_name'],
    ],'admin');
});

$router->post('/admin/notifications/delete',function ($request) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->body['_token'] ?? null)) {
        http_response_code(419);
        exit('Session expired.');
    }
    Inbox::dismiss(Database::connection(),(int)$_SESSION['admin_id'],(int)($request->body['id'] ?? 0));
    header('Location: /admin/notifications',true,303);
    exit;
});

$requireBroadcast = function () use ($requireSuperadmin) {
    $requireSuperadmin();
    if (!StaffBroadcast::allowed(Database::connection(),(int)$_SESSION['admin_id'])) {
        http_response_code(403);
        exit('An active superadmin account is required.');
    }
};

$router->post('/admin/notifications/send', function ($request) use ($requireAdmin,$requireBroadcast) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $role = $_SESSION['admin_account_type'] ?? '';
    $message = trim((string) $request->input('message'));
    $target = (string) $request->input('target');
    $officeId = (int) $request->input('office_id', 0) ?: null;

    if ($message === '' || mb_strlen($message)>500) {
        header('Location: /admin/notifications?error=empty');
        exit;
    }

    if ($target==='all_staff') {
        $requireBroadcast();
        $count = StaffBroadcast::notify($pdo,(int)$_SESSION['admin_id'],$message);
        header('Location: /admin/notifications?broadcast='.$count,true,303);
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

$router->get('/admin/notifications/poll',function ($request) use ($requireAdmin) {
    $requireAdmin();
    header('Content-Type: application/json');
    header('Cache-Control: private, no-store');
    $user = (int)$_SESSION['admin_id'];
    session_write_close();
    echo json_encode(['account'=>$user]+Inbox::poll(Database::connection(),$user,(int)$request->input('since',-1)));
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
    $busId = (int) $request->input('bus_id', 0) ?: null;
    $routeId = (int) $request->input('route_id');
    $date = (string) $request->input('travel_date');
    $time = (string) $request->input('departure_time');
    $routeStmt = $pdo->prepare('SELECT * FROM routes WHERE id = :id AND is_active = 1');
    $routeStmt->execute(['id' => $routeId]);
    $route = $routeStmt->fetch();

    $errors = [];
    if (!$route) $errors[] = 'Choose a valid scheduled route.';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $errors[] = 'Choose a valid travel date.';
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) $errors[] = 'Choose a valid departure time.';
    if ($route) {
        $dupe = $pdo->prepare('SELECT 1 FROM trips WHERE route_id = :route_id AND travel_date = :date LIMIT 1');
        $dupe->execute(['route_id' => $route['id'], 'date' => $date]);
        if ($dupe->fetchColumn()) $errors[] = 'This route already has a scheduled trip on that date.';
    }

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
        $pdo = Database::connection();
        $current = $pdo->prepare('SELECT bus_id FROM trips WHERE id = :id');
        $current->execute(['id' => (int) $params['id']]);
        $currentBusId = (int) $current->fetchColumn();

        // Swapping the bus after people are already seated silently reshuffles
        // every seat letter on screen (each bus has its own layout), even though
        // nobody actually moved seats — that has caused real confusion with
        // passengers and conductors. So once a REAL bus is already running the
        // trip, swapping it for a different real bus is locked; move individual
        // passengers with Switch Seat instead. This does not apply the first
        // time a bus is assigned to a trip that had none yet — bookings made
        // on the generic placeholder layout are expected and get flagged by
        // Seat Issues (/admin/seat-issues) for manual reconciliation instead.
        if ($currentBusId) {
            $check = $pdo->prepare("SELECT 1 FROM trip_passengers WHERE trip_id = :id AND payment_status != 'failed' LIMIT 1");
            $check->execute(['id' => (int) $params['id']]);
            if ($busId !== $currentBusId && $check->fetch()) {
                http_response_code(422);
                exit('This trip already has booked passengers, so its bus can no longer be changed — that would silently reshuffle every seat letter. Use Switch Seat to move individual passengers if a different bus is truly needed.');
            }
        }

        $pdo->prepare('UPDATE trips SET bus_id = :bus_id WHERE id = :id')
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
        $pdo = Database::connection();
        $current = $pdo->prepare('SELECT bus_id FROM trips WHERE id = :id');
        $current->execute(['id' => (int) $params['id']]);
        $currentBusId = (int) $current->fetchColumn();

        // Same rule as /assign-bus: a bus swap on a trip that already has
        // passengers silently reshuffles every seat letter, without anyone
        // actually moving seats — so it's blocked once anyone is booked. Not
        // enforced when there was no real bus yet (see /assign-bus comment).
        if ($currentBusId) {
            $check = $pdo->prepare("SELECT 1 FROM trip_passengers WHERE trip_id = :id AND payment_status != 'failed' LIMIT 1");
            $check->execute(['id' => (int) $params['id']]);
            if ($busId !== $currentBusId && $check->fetch()) {
                http_response_code(422);
                exit('This trip already has booked passengers, so its bus can no longer be changed — that would silently reshuffle every seat letter. Use Switch Seat to move individual passengers if a different bus is truly needed.');
            }
        }

        $pdo->prepare(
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
    $stmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name, COALESCE(buses.total_seats,49) AS total_seats, buses.seat_layout FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $trip = $stmt->fetch();

    if (!$trip) {
        http_response_code(404);
        exit('Trip not found.');
    }
    if (!$trip['bus_id']) {
        $trip['bus_name'] = 'No vehicle assigned yet';
        $trip['total_seats'] = 49;
        $trip['seat_layout'] = null;
    }

    // A trip whose travel date has already passed is browsed read-only —
    // every passenger who rode it, not just the viewing staff member's own
    // sales, and no selling controls on the seat map.
    $isPast = $trip['travel_date'] < date('Y-m-d');

    // Free up seats whose online booking was never paid for (abandoned 15+ minutes ago).
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :id AND payment_status = 'pending' AND channel = 'online'
           AND payment_method != 'manual' AND created_at < NOW() - INTERVAL 15 MINUTE"
    )->execute(['id' => $trip['id']]);

    // A manual-Paybill online booking waits on frontdesk approval instead —
    // give it 6 hours before releasing the seat if nobody approves/rejects it.
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :id AND payment_status = 'pending' AND channel = 'online'
           AND payment_method = 'manual' AND created_at < NOW() - INTERVAL 6 HOUR"
    )->execute(['id' => $trip['id']]);

    // Office-reserved seats that are still unpaid by 3pm on travel day (buses
    // depart 7pm) are released back to vacant so another customer, or staff
    // on behalf of one, can take them.
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed'
         WHERE trip_id = :id AND payment_status = 'pending' AND channel = 'office'
           AND CONCAT(:travel_date, ' 15:00:00') <= NOW()"
    )->execute(['id' => $trip['id'], 'travel_date' => $trip['travel_date']]);

    if (Frontdesk::active() && !$isPast) {
        // Needs every column TripSummary::build() reads (amount_paid,
        // payment_method, channel, pickup/dropoff points, boarded), not just
        // seat_number/payment_status — this feeds the trip summary totals
        // shown on this page, same as the admin branch below.
        // A reset booking (payment_status failed, but reset_backup still set)
        // stays visible here too, with its own Undo Reset button, instead of
        // silently vanishing from the trip's own passenger list.
        $stmt = $pdo->prepare("SELECT * FROM trip_passengers WHERE trip_id = :id AND (payment_status != 'failed' OR reset_backup IS NOT NULL) ORDER BY seat_number ASC");
        $stmt->execute(['id' => $trip['id']]);
    } else {
        // Also used for a past trip even on a frontdesk account: browsing
        // history shows who booked each seat (booked_by_name/office), not
        // just the viewing staff's own sales.
        // booked_by_office_name identifies, for an office booking, exactly which
        // office's staff made it — a trip can be booked from more than one office
        // along the route, so "OFFICE" alone isn't enough for a superadmin to verify.
        $stmt = $pdo->prepare(
            "SELECT tp.*, booked.name AS booked_by_name, bookedOffice.name AS booked_by_office_name
             FROM trip_passengers tp
             LEFT JOIN admin_users booked ON booked.id = tp.created_by
             LEFT JOIN offices bookedOffice ON bookedOffice.id = booked.office_id
             WHERE tp.trip_id = :id AND (tp.payment_status != 'failed' OR tp.reset_backup IS NOT NULL) ORDER BY tp.seat_number ASC"
        );
        $stmt->execute(['id' => $trip['id']]);
    }
    $passengers = $stmt->fetchAll();
    // Kept unrestricted (before the frontdesk-own-sales filter below) so the
    // destination/fare summary always reflects the whole trip, not just one
    // seller's own tickets — it's aggregate numbers only, no passenger names.
    $allPassengersForSummary = $passengers;

    // Show all seat states before restricting front desk passenger details to their own sales.
    $bookedSeats = [];
    $reservedSeats = [];
    foreach ($passengers as $p) {
        if ($p['payment_status'] === 'paid') {
            $bookedSeats[] = (int) $p['seat_number'];
        } else {
            $reservedSeats[] = (int) $p['seat_number'];
        }
    }
    // Resets that can still be undone (not yet overtaken by a new booking
    // on that same seat) — superadmin/admin/manager only, since only they
    // can cancel a reservation in the first place.
    $undoableResets = [];
    if (!Frontdesk::active()) {
        $resetStmt = $pdo->prepare("SELECT * FROM trip_passengers WHERE trip_id = :id AND payment_status = 'failed' ORDER BY seat_number ASC");
        $resetStmt->execute(['id' => $trip['id']]);
        $undoableResets = $resetStmt->fetchAll();
    }

    if (Frontdesk::active() && !$isPast) {
        $mine = $pdo->prepare("SELECT * FROM trip_passengers WHERE trip_id=? AND created_by=?
            AND channel='office' AND payment_status!='failed' ORDER BY seat_number");
        $mine->execute([$trip['id'], $_SESSION['admin_id']]);
        $passengers = $mine->fetchAll();
    }
    $layout = BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']);
    $lockedSeats = array_values(array_filter(array_map('intval', explode(',', (string) $trip['locked_seats']))));

    $routeId = (int)$trip['route_id'];
    $routeStops = RouteStops::list($pdo, $routeId);
    $stopOffices = [];
    foreach ($routeStops as $item) {
        if ($item['office_id']) $stopOffices[] = ['id'=>$item['office_id']] + $item;
    }

    // Per-stop arrival/departure ticks for this specific run, plus how many
    // in-transit parcels are destined for each stop (so staff there know to
    // expect them and can bulk-mark them arrived once the bus pulls in).
    if (!Frontdesk::active()) {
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
    }

    $schedule = null;
    if (Frontdesk::active() && $trip['status'] === 'scheduled') {
        $schedule = FrontdeskBooking::schedule($pdo, $trip['travel_date'], (int)($_SESSION['admin_office_id'] ?? 0),
            $request->query, $trip);
        if (!isset($schedule['runs'][$trip['id']])) {
            header('Location: /admin/bookings?date='.$trip['travel_date'].'&unavailable=1');
            exit;
        }
    }

    $tripSummary = \App\Services\TripSummary::build($trip, $allPassengersForSummary);

    // Pending cancel requests for the passengers on this page — keyed by
    // passenger_id so the view can show a warning badge and request count
    // next to each affected row regardless of who raised it.
    $pendingCancelRequests = [];
    if ($passengers) {
        $ids = array_column($passengers, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $cr = $pdo->prepare("SELECT * FROM cancel_requests WHERE passenger_id IN ($in) ORDER BY id ASC");
        $cr->execute($ids);
        foreach ($cr->fetchAll() as $row) {
            $pendingCancelRequests[(int) $row['passenger_id']][] = $row;
        }
    }

    return View::render(Frontdesk::active() ? 'frontdesk/trip' : 'admin/bookings/travel-list', [
        'schedule' => $schedule,
        'tripSummary' => $tripSummary,
        'pageTitle' => Frontdesk::active() ? 'New booking' : 'Travel List — Ambasa Liner Admin',
        'activeNav' => 'bookings',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'trip' => $trip,
        'passengers' => $passengers,
        'undoableResets' => $undoableResets,
        'layout' => $layout,
        'seatLabels' => BusLayout::labels($layout),
        'booked' => $bookedSeats,
        'reserved' => $reservedSeats,
        'locked' => $lockedSeats,
        'lockedComment' => $trip['locked_seats_comment'],
        'mpesaEnabled' => Daraja::isConfigured(),
        'stopOffices' => $stopOffices,
        'routeStops' => $routeStops,
        'pendingCancelRequests' => $pendingCancelRequests,
        'isPast' => $isPast,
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

    if (!TripSeats::canLock()) {
        http_response_code(403);
        exit('Seat locking is unavailable for this account.');
    }
    if (mb_strlen((string)$comment) > 255) {
        http_response_code(422);
        exit('Keep the lock note within 255 characters.');
    }
    if ($seats && $comment === null) {
        http_response_code(422);
        exit('Add a comment explaining why these seats are locked.');
    }
    $journey = '';
    if (Frontdesk::active() && is_string($request->body['pickup'] ?? null) && is_string($request->body['dropoff'] ?? null)) {
        $journey = '&'.http_build_query(['pickup'=>$request->body['pickup'],'dropoff'=>$request->body['dropoff']]);
    }
    $pdo = Database::connection();
    $pdo->beginTransaction();
    if (!TripSeats::available($pdo, $tripId, $seats, (string)$request->input('lock_version'))) {
        $pdo->rollBack();
        header('Location: /admin/bookings/trip/' . $tripId . '?error=seat_changed'.$journey.'#seatMap');
        exit;
    }

    // Seats stay grouped by the comment they were locked under — so locking
    // a fresh batch of seats with a different reason shows as its own row
    // on Staff Seats, instead of merging into one combined comment/list.
    // This endpoint only ever adds locks, never removes one: unlocking a
    // staff-locked seat is a deliberate action restricted to Staff Seats,
    // so a seat can't be freed and immediately rebooked from this same page.
    $groupsStmt = $pdo->prepare('SELECT locked_seats_groups FROM trips WHERE id = :id');
    $groupsStmt->execute(['id' => $tripId]);
    $groups = json_decode((string) $groupsStmt->fetchColumn(), true) ?: [];

    $existingSeats = [];
    foreach ($groups as $g) $existingSeats = array_merge($existingSeats, $g['seats']);
    $newSeats = array_values(array_diff($seats, $existingSeats));
    if ($newSeats) {
        $groups[] = ['seats' => $newSeats, 'comment' => $comment, 'by' => (int) $_SESSION['admin_id'], 'at' => date('Y-m-d H:i:s')];
    }

    $allSeats = [];
    foreach ($groups as $g) $allSeats = array_merge($allSeats, $g['seats']);

    $pdo->prepare('UPDATE trips SET locked_seats = :seats, locked_seats_comment = :comment,
            locked_seats_by = :by, locked_seats_at = :at, locked_seats_groups = :groups WHERE id = :id')
        ->execute([
            'seats' => $allSeats ? implode(',', $allSeats) : null,
            'comment' => $groups ? (end($groups)['comment'] ?? null) : null,
            'by' => $groups ? (int) $_SESSION['admin_id'] : null,
            'at' => $groups ? date('Y-m-d H:i:s') : null,
            'groups' => $groups ? json_encode(array_values($groups)) : null,
            'id' => $tripId,
        ]);
    $pdo->commit();

    header('Location: /admin/bookings/trip/' . $tripId . '?locks_saved=1'.$journey.'#seatMap', true, 303);
    exit;
});

// Report of every upcoming trip with seats office staff have locked from
// sale, and why — lets managers review locks made across the desk instead
// of checking each trip's booking page one by one.
$router->get('/admin/staff-seats', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!TripSeats::canLock()) {
        http_response_code(403);
        exit('Staff seats is unavailable for this account.');
    }

    $role = $_SESSION['admin_role'] ?? 'admin';
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $where = ["trips.locked_seats IS NOT NULL", "trips.locked_seats != ''",
        "trips.travel_date >= CURDATE()", "trips.status = 'scheduled'"];
    $params = [];

    if ($role !== 'superadmin' && $officeId) {
        $where[] = '(trips.office_id = :office_id OR trips.office_id IS NULL)';
        $params['office_id'] = $officeId;
    }
    $date = (string) $request->input('date', '');
    if ($date !== '') {
        $where[] = 'trips.travel_date = :date';
        $params['date'] = $date;
    }
    $route = (string) $request->input('route', '');
    if ($route !== '' && str_contains($route, '|')) {
        [$origin, $destination] = explode('|', $route, 2);
        $where[] = 'trips.origin = :origin AND trips.destination = :destination';
        $params['origin'] = $origin;
        $params['destination'] = $destination;
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT trips.id, trips.origin, trips.destination, trips.travel_date, trips.departure_time,
                trips.locked_seats_groups, buses.seat_layout, COALESCE(buses.total_seats,49) AS total_seats
         FROM trips
         LEFT JOIN buses ON buses.id = trips.bus_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY trips.travel_date, trips.departure_time"
    );
    $stmt->execute($params);

    $trips = $stmt->fetchAll();
    $byIds = [];
    foreach ($trips as $trip) {
        foreach (json_decode((string) $trip['locked_seats_groups'], true) ?: [] as $g) {
            if (!empty($g['by'])) $byIds[(int) $g['by']] = true;
        }
    }
    $byNames = [];
    if ($byIds) {
        $ids = implode(',', array_map('intval', array_keys($byIds)));
        foreach ($pdo->query("SELECT id, name FROM admin_users WHERE id IN ($ids)") as $u) {
            $byNames[(int) $u['id']] = $u['name'];
        }
    }

    $rows = [];
    foreach ($trips as $trip) {
        $layout = BusLayout::decode($trip['seat_layout'], (int) $trip['total_seats']);
        $labels = BusLayout::labels($layout);
        $groups = json_decode((string) $trip['locked_seats_groups'], true) ?: [];
        foreach ($groups as $index => $g) {
            $seatLabels = [];
            foreach ($g['seats'] ?? [] as $seat) $seatLabels[] = $labels[(int) $seat] ?? $seat;
            $rows[] = $trip + [
                'group_index' => $index,
                'seat_labels' => $seatLabels,
                'locked_seats_comment' => $g['comment'] ?? null,
                'locked_seats_at' => $g['at'] ?? null,
                'locked_by_name' => $byNames[(int) ($g['by'] ?? 0)] ?? null,
            ];
        }
    }

    $routes = $pdo->query('SELECT DISTINCT origin, destination FROM trips ORDER BY origin, destination')->fetchAll();

    return View::render('admin/staff-seats', [
        'pageTitle' => 'Staff Seats — Ambasa Liner Admin',
        'activeNav' => 'staff-seats',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'rows' => $rows,
        'routes' => $routes,
        'date' => $date,
        'route' => $route,
    ], 'admin');
});

// Unlock just one locked-seats group (one row on the Staff Seats report) —
// its seats become sellable again immediately; other groups on the same
// trip, locked under a different comment, are left untouched.
$router->post('/admin/staff-seats/{id}/delete', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    if (!TripSeats::canLock()) {
        http_response_code(403);
        exit('Seat locking is unavailable for this account.');
    }

    $tripId = (int) $params['id'];
    $groupIndex = (int) $request->input('group_index', -1);
    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT locked_seats_groups FROM trips WHERE id = :id');
    $stmt->execute(['id' => $tripId]);
    $groups = json_decode((string) $stmt->fetchColumn(), true) ?: [];
    unset($groups[$groupIndex]);
    $groups = array_values($groups);

    $allSeats = [];
    foreach ($groups as $g) $allSeats = array_merge($allSeats, $g['seats'] ?? []);

    $pdo->prepare('UPDATE trips SET locked_seats = :seats, locked_seats_comment = :comment,
            locked_seats_by = :by, locked_seats_at = :at, locked_seats_groups = :groups WHERE id = :id')
        ->execute([
            'seats' => $allSeats ? implode(',', $allSeats) : null,
            'comment' => $groups ? (end($groups)['comment'] ?? null) : null,
            'by' => $groups ? (int) ($groups[array_key_last($groups)]['by'] ?? 0) : null,
            'at' => $groups ? (end($groups)['at'] ?? null) : null,
            'groups' => $groups ? json_encode($groups) : null,
            'id' => $tripId,
        ]);

    header('Location: /admin/staff-seats', true, 303);
    exit;
});

// Branded Excel travel manifest — who's on this bus before it departs: seat,
// name, phone, whether they're alighting at a stop along the way or riding
// to the final destination, and luggage.
$router->get('/admin/bookings/trip/{id}/manifest.xlsx', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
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
    $stmt = $pdo->prepare('SELECT trips.*, buses.name AS bus_name FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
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

    $pdo->beginTransaction();
    $stmt = $pdo->prepare("SELECT t.*,b.plate_number FROM trips t LEFT JOIN buses b ON b.id=t.bus_id
        WHERE t.id=? AND t.status='scheduled' FOR UPDATE");
    $stmt->execute([$tripId]);
    $trip = $stmt->fetch();
    $targets = [];
    if ($trip) {
        $pdo->prepare("UPDATE trips SET status='departed',actual_departure_at=NOW() WHERE id=?")->execute([$tripId]);
        $message = "Bus {$trip['plate_number']} departed {$trip['origin']} for {$trip['destination']} at "
            .date('H:i')." (trip #$tripId).";
        $targets = array_column(RouteStops::list($pdo,(int)$trip['route_id']),'office_id');
        $targets[] = $trip['arrival_office_id'];
        $targets = array_diff(array_unique(array_filter($targets)),[$trip['office_id']]);
        foreach ($targets as $office) Inbox::post($pdo,(int)$_SESSION['admin_id'],(int)$office,'departure',$message);
    }
    $pdo->commit();
    foreach ($targets as $office) $notifyOfficeStaffSms((int)$office,$message);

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
            if (!StaffRecords::receive($pdo,(int)$parcel['id'],(int)$_SESSION['admin_id'])) continue;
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
    $tripId = (int)$params['id'];
    $stopId = (int)$params['officeId'];
    $pdo->beginTransaction();
    $event = $pdo->prepare("SELECT t.route_id,t.arrival_office_id,t.destination,b.plate_number,o.name
        FROM trip_stop_events e JOIN trips t ON t.id=e.trip_id LEFT JOIN buses b ON b.id=t.bus_id
        JOIN offices o ON o.id=e.office_id WHERE e.trip_id=? AND e.office_id=?
        AND e.arrived_at IS NOT NULL AND e.departed_at IS NULL AND t.status IN ('scheduled','departed') FOR UPDATE");
    $event->execute([$tripId,$stopId]);
    if ($trip = $event->fetch()) {
        $stops = array_column(RouteStops::list($pdo,(int)$trip['route_id']),'office_id');
        $position = array_search($stopId,$stops);
        if ($position!==false) {
            $pdo->prepare("UPDATE trip_stop_events SET departed_at=NOW() WHERE trip_id=? AND office_id=?")
                ->execute([$tripId,$stopId]);
            $remaining = array_slice($stops,$position+1);
            $remaining[] = $trip['arrival_office_id'];
            $message = "Bus {$trip['plate_number']} left {$trip['name']} for {$trip['destination']} at "
                .date('H:i')." (trip #$tripId).";
            foreach (array_unique(array_filter($remaining)) as $office) {
                Inbox::post($pdo,(int)$_SESSION['admin_id'],(int)$office,'departure',$message);
            }
        }
    }
    $pdo->commit();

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
            if (!StaffRecords::receive($pdo,(int)$parcel['id'],(int)$_SESSION['admin_id'])) continue;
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
    try {
        $result = \App\Services\OfficeBooking::create(Database::connection(),$request,(int)$params['id'],$_SESSION);
    } catch (DomainException $error) {
        http_response_code($error->getCode() ?: 422);
        exit(e($error->getMessage()));
    }
    if (!empty($result['open_sale'])) {
        open_ticket_sale($result['rows'][0]['id'],count($result['rows'])>1,$result['sms_failed']);
    }
    header('Location: '.$result['redirect'],true,($_SESSION['admin_account_type'] ?? '')==='frontdesk' && $result['saved'] ? 303 : 302);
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
    $stmt = $pdo->prepare("SELECT trip_id, channel, payment_status, amount_paid, mpesa_checkout_id, boarded FROM trip_passengers WHERE id = :id");
    $stmt->execute(['id' => (int) $params['id']]);
    $passenger = $stmt->fetch();
    $tripId = $passenger['trip_id'] ?? null;

    // Only manager/admin/superadmin may reset a booking directly. Frontdesk
    // must instead send a cancel request, which keeps the seat occupied
    // until approved — see /admin/bookings/passenger/{id}/cancel-request.
    if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk') {
        http_response_code(403);
        exit('Only a manager, admin or superadmin can reset a booking. Send a cancel request instead.');
    }

    // Snapshot the pre-reset state so this can be undone — overwritten on
    // every reset, so only the most recent reset of a booking can be undone.
    $backup = $passenger ? json_encode([
        'payment_status' => $passenger['payment_status'],
        'amount_paid' => $passenger['amount_paid'],
        'mpesa_checkout_id' => $passenger['mpesa_checkout_id'],
        'boarded' => $passenger['boarded'],
    ]) : null;

    $pdo->prepare(
        "UPDATE trip_passengers
         SET payment_status = 'failed', amount_paid = 0, mpesa_checkout_id = NULL, boarded = 0, reset_backup = :backup
         WHERE id = :id"
    )->execute(['backup' => $backup, 'id' => (int) $params['id']]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . ($tripId ?: '')));
    exit;
});

$router->post('/admin/bookings/passenger/{id}/undo-reset', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $passenger = $stmt->fetch();
    $tripId = $passenger['trip_id'] ?? null;

    if (!$passenger || $passenger['payment_status'] !== 'failed') {
        http_response_code(422);
        exit('There is nothing to undo for this booking.');
    }

    // Someone else may have taken this seat since it was freed — never
    // silently double-book it, refuse the undo instead.
    $conflict = $pdo->prepare(
        "SELECT id FROM trip_passengers WHERE trip_id = :trip AND seat_number = :seat AND id != :id AND payment_status != 'failed'"
    );
    $conflict->execute(['trip' => $passenger['trip_id'], 'seat' => $passenger['seat_number'], 'id' => $passenger['id']]);
    if ($conflict->fetch()) {
        http_response_code(409);
        exit('That seat has since been booked by someone else — this reset can no longer be undone.');
    }

    // Prefer the exact pre-reset snapshot when one was saved; otherwise
    // this reset predates that feature, so fall back to the receipt's own
    // stored amount (the booking's name, phone, seat and receipt number
    // are never touched by a reset, so this is still the right amount).
    $backup = $passenger['reset_backup'] !== null ? json_decode($passenger['reset_backup'], true) : null;
    $status = $backup['payment_status'] ?? 'paid';
    $amount = $backup['amount_paid'] ?? $passenger['amount'];
    $checkout = $backup['mpesa_checkout_id'] ?? $passenger['mpesa_checkout_id'];
    $boarded = $backup['boarded'] ?? 0;

    $pdo->prepare(
        "UPDATE trip_passengers
         SET payment_status = :status, amount_paid = :amount, mpesa_checkout_id = :checkout, boarded = :boarded, reset_backup = NULL
         WHERE id = :id"
    )->execute([
        'status' => $status, 'amount' => $amount,
        'checkout' => $checkout, 'boarded' => $boarded,
        'id' => (int) $params['id'],
    ]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . ($tripId ?: '')));
    exit;
});

// Frontdesk can no longer reset a booking directly — this submits a cancel
// request instead. The seat stays fully occupied (trip_passengers is never
// touched) until a manager/admin/superadmin approves it. At most two
// requests may be raised per passenger, regardless of outcome.
$router->post('/admin/bookings/passenger/{id}/cancel-request', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare('SELECT * FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $passenger = $stmt->fetch();
    if (!$passenger) {
        http_response_code(404);
        exit('Booking not found.');
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM cancel_requests WHERE passenger_id = :id');
    $countStmt->execute(['id' => $passenger['id']]);
    if ((int) $countStmt->fetchColumn() >= 2) {
        http_response_code(422);
        exit('A cancel request has already been sent twice for this booking.');
    }

    $reason = trim((string) $request->input('reason', ''));
    $pdo->prepare(
        'INSERT INTO cancel_requests (passenger_id, trip_id, passenger_name, seat_label, requested_by, reason)
         VALUES (:passenger_id, :trip_id, :passenger_name, :seat_label, :requested_by, :reason)'
    )->execute([
        'passenger_id' => $passenger['id'],
        'trip_id' => $passenger['trip_id'],
        'passenger_name' => $passenger['passenger_name'],
        'seat_label' => $passenger['seat_label'] ?: $passenger['seat_number'],
        'requested_by' => (int) ($_SESSION['admin_id'] ?? 0),
        'reason' => $reason !== '' ? $reason : null,
    ]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . $passenger['trip_id']));
    exit;
});

// Manager/admin/superadmin approves a pending cancel request — this is what
// actually resets the booking and frees the seat; a request on its own
// never touches trip_passengers.
$router->post('/admin/cancel-requests/{id}/approve', function ($request, $params) use ($requireManagerTier) {
    $requireManagerTier();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare("SELECT * FROM cancel_requests WHERE id = :id AND status = 'pending'");
    $stmt->execute(['id' => (int) $params['id']]);
    $cancelRequest = $stmt->fetch();
    if (!$cancelRequest) {
        http_response_code(404);
        exit('That cancel request is no longer pending.');
    }

    $pStmt = $pdo->prepare('SELECT * FROM trip_passengers WHERE id = :id');
    $pStmt->execute(['id' => $cancelRequest['passenger_id']]);
    $passenger = $pStmt->fetch();

    if ($passenger) {
        // Unlike a direct admin reset, an approved cancel request is final —
        // no reset_backup is kept, so there is nothing to undo and the seat
        // is permanently freed: this booking disappears from the travel
        // list, passenger manifest and every "active" query (they all filter
        // on payment_status != 'failed' OR reset_backup IS NOT NULL), and the
        // seat can never be double-booked by a stale "undo".
        $pdo->prepare(
            "UPDATE trip_passengers
             SET payment_status = 'failed', amount_paid = 0, mpesa_checkout_id = NULL, boarded = 0, reset_backup = NULL
             WHERE id = :id"
        )->execute(['id' => $passenger['id']]);
    }

    $pdo->prepare(
        "UPDATE cancel_requests SET status = 'approved', reviewed_by = :by, reviewed_at = NOW() WHERE id = :id"
    )->execute(['by' => (int) ($_SESSION['admin_id'] ?? 0), 'id' => $cancelRequest['id']]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . $cancelRequest['trip_id']));
    exit;
});

$router->post('/admin/cancel-requests/{id}/reject', function ($request, $params) use ($requireManagerTier) {
    $requireManagerTier();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $stmt = $pdo->prepare("SELECT * FROM cancel_requests WHERE id = :id AND status = 'pending'");
    $stmt->execute(['id' => (int) $params['id']]);
    $cancelRequest = $stmt->fetch();
    if (!$cancelRequest) {
        http_response_code(404);
        exit('That cancel request is no longer pending.');
    }

    $pdo->prepare(
        "UPDATE cancel_requests SET status = 'rejected', reviewed_by = :by, reviewed_at = NOW() WHERE id = :id"
    )->execute(['by' => (int) ($_SESSION['admin_id'] ?? 0), 'id' => $cancelRequest['id']]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . $cancelRequest['trip_id']));
    exit;
});

// Polled by the superadmin portal to pop up new pending cancel requests.
$router->get('/admin/cancel-requests/pending.json', function () use ($requireManagerTier) {
    $requireManagerTier();
    header('Content-Type: application/json');

    $pdo = Database::connection();
    $stmt = $pdo->query(
        "SELECT cr.*, t.travel_date, t.departure_time FROM cancel_requests cr
         LEFT JOIN trips t ON t.id = cr.trip_id
         WHERE cr.status = 'pending' ORDER BY cr.id DESC LIMIT 20"
    );
    $items = $stmt->fetchAll();
    echo json_encode(['count' => count($items), 'items' => $items]);
    exit;
});

// Full review page for cancel requests — shows each pending request with the
// requesting frontdesk's own details, the booked passenger's details, and a
// read-only bus seat map with the requested seat highlighted, so a manager/
// admin/superadmin can see exactly which seat they'd be freeing before they
// approve or reject it. Approving here reuses the same approve route as the
// Travel List page, so behaviour (seat freed, no undo) is identical.
$router->get('/admin/cancel-requests', function () use ($requireManagerTier) {
    $requireManagerTier();

    $pdo = Database::connection();
    $stmt = $pdo->query(
        "SELECT cr.*, t.id AS trip_id, t.travel_date, t.departure_time, t.bus_id,
                r.origin, r.destination,
                req.name AS requested_by_name, req.account_type AS requested_by_type, reqOffice.name AS requested_by_office,
                tp.phone, tp.payment_status, tp.amount_paid, tp.seat_number, tp.channel, tp.receipt_number
         FROM cancel_requests cr
         LEFT JOIN trips t ON t.id = cr.trip_id
         LEFT JOIN routes r ON r.id = t.route_id
         LEFT JOIN admin_users req ON req.id = cr.requested_by
         LEFT JOIN offices reqOffice ON reqOffice.id = req.office_id
         LEFT JOIN trip_passengers tp ON tp.id = cr.passenger_id
         WHERE cr.status = 'pending'
         ORDER BY cr.id DESC"
    );
    $requests = $stmt->fetchAll();

    // Build one seat map per distinct trip referenced above, with its full
    // booked/reserved/locked state, so each request's map is accurate even
    // if other seats on the same trip have since changed.
    $seatMaps = [];
    foreach ($requests as $r) {
        $tripId = (int) $r['trip_id'];
        if (isset($seatMaps[$tripId]) || !$tripId) continue;

        $busStmt = $pdo->prepare('SELECT buses.total_seats, buses.seat_layout FROM trips LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id');
        $busStmt->execute(['id' => $tripId]);
        $bus = $busStmt->fetch();
        $layout = BusLayout::decode($bus['seat_layout'] ?? null, (int) ($bus['total_seats'] ?? 49));

        $pStmt = $pdo->prepare("SELECT seat_number, payment_status FROM trip_passengers WHERE trip_id = :id AND payment_status != 'failed'");
        $pStmt->execute(['id' => $tripId]);
        $booked = [];
        $reserved = [];
        foreach ($pStmt->fetchAll() as $p) {
            if ($p['payment_status'] === 'paid') { $booked[] = (int) $p['seat_number']; }
            else { $reserved[] = (int) $p['seat_number']; }
        }

        $seatMaps[$tripId] = ['layout' => $layout, 'booked' => $booked, 'reserved' => $reserved];
    }

    return View::render('admin/cancel-requests', [
        'pageTitle' => 'Cancel Requests — Ambasa Liner Admin',
        'activeNav' => 'cancel-requests',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'requests' => $requests,
        'seatMaps' => $seatMaps,
    ], 'admin');
});

// Switch Seat — its own page, not buried inside the Travel List, so a
// superadmin/admin can move a paid passenger to a different seat, or onto
// a completely different trip (a different date, time or destination),
// without having to open the trip the passenger is currently on.
$router->get('/admin/switch-seat', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $role = $_SESSION['admin_account_type'] ?? '';
    if (!in_array($role, ['admin', 'superadmin'], true)) {
        http_response_code(403);
        exit('This page is only available to admin and superadmin accounts.');
    }

    $pdo = Database::connection();

    // Every seat map this page needs comes from the same lookup: the bus
    // layout, who (if anyone) is sitting in each non-staff seat, and the
    // trip's own details — so a passenger can be dragged straight off their
    // seat button onto an empty one, with nothing to search for first.
    $loadSeatMap = function (int $tripId) use ($pdo): ?array {
        if ($tripId <= 0) return null;
        $stmt = $pdo->prepare(
            "SELECT trips.*, buses.seat_layout, COALESCE(buses.total_seats,49) AS total_seats FROM trips
             LEFT JOIN buses ON buses.id = trips.bus_id WHERE trips.id = :id"
        );
        $stmt->execute(['id' => $tripId]);
        $trip = $stmt->fetch();
        if (!$trip) return null;

        $layout = BusLayout::decode($trip['seat_layout'] ?? null, (int) $trip['total_seats']);
        $seatLabels = BusLayout::labels($layout);

        $pax = $pdo->prepare(
            "SELECT id, seat_number, passenger_name, phone, receipt_number, payment_status, boarded
             FROM trip_passengers WHERE trip_id = :id AND payment_status != 'failed'"
        );
        $pax->execute(['id' => $tripId]);
        $bySeat = [];
        foreach ($pax->fetchAll() as $p) {
            $bySeat[(int) $p['seat_number']] = $p;
        }

        $seats = [];
        foreach ($layout['seats'] ?? [] as $s) {
            $num = (int) $s['number'];
            $occupant = empty($s['staff']) ? ($bySeat[$num] ?? null) : null;
            $seats[] = [
                'number' => $num,
                'label' => $seatLabels[$num] ?? (string) $num,
                'row' => (int) ($s['row'] ?? 0),
                'col' => (int) ($s['col'] ?? 0),
                'staff' => !empty($s['staff']),
                'vip' => !empty($s['vip']),
                'occupant' => $occupant ? [
                    'id' => (int) $occupant['id'],
                    'name' => $occupant['passenger_name'],
                    'phone' => $occupant['phone'],
                    'receipt' => $occupant['receipt_number'],
                    'movable' => $occupant['payment_status'] === 'paid' && !$occupant['boarded'],
                ] : null,
            ];
        }

        return ['trip' => $trip, 'seats' => $seats, 'rows' => (int) $layout['rows'], 'cols' => (int) $layout['cols']];
    };

    $trips = $pdo->query(
        "SELECT trips.id, trips.travel_date, trips.departure_time, trips.origin, trips.destination
         FROM trips WHERE trips.status = 'scheduled' AND trips.travel_date >= CURDATE()
         ORDER BY trips.travel_date ASC, trips.departure_time ASC LIMIT 200"
    )->fetchAll();

    $fromTripId = (int) $request->input('from_trip', $trips[0]['id'] ?? 0);
    $toTripId = (int) $request->input('to_trip', $fromTripId);

    $fromMap = $loadSeatMap($fromTripId);
    $toMap = $toTripId === $fromTripId ? $fromMap : $loadSeatMap($toTripId);

    return View::render('admin/bookings/switch-seat', [
        'pageTitle' => 'Switch Seat — Ambasa Liner Admin',
        'activeNav' => 'switch-seat',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'trips' => $trips, 'fromTripId' => $fromTripId, 'toTripId' => $toTripId,
        'fromMap' => $fromMap, 'toMap' => $toMap,
    ], 'admin');
});

$router->post('/admin/switch-seat/{id}', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    $role = $_SESSION['admin_account_type'] ?? '';
    if (!in_array($role, ['admin', 'superadmin'], true)) {
        http_response_code(403);
        exit('This page is only available to admin and superadmin accounts.');
    }
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $toTripId = (int) $request->input('to_trip_id');
    $seatNumber = (int) $request->input('seat_number');
    $fromTripId = (int) $request->input('from_trip_id', $toTripId);

    try {
        $result = SeatTransfer::transferToTrip(Database::connection(), $_SESSION, (int) $params['id'], $toTripId, $seatNumber);
        \App\Services\ActivityLog::record(Database::connection(), (int) $_SESSION['admin_id'], $_SESSION['admin_name'] ?? null,
            $_SESSION['admin_account_type'] ?? null, 'POST', $request->path,
            "Switched {$result['passenger_name']} from trip {$result['from_trip_id']} to trip {$result['to_trip_id']}, seat {$seatNumber}");
        header('Location: /admin/switch-seat?from_trip=' . $fromTripId . '&to_trip=' . $toTripId . '&switched=1');
    } catch (DomainException $error) {
        http_response_code(422);
        exit(e($error->getMessage()) . ' Go back and try again.');
    }
    exit;
});

// Seat Issues — superadmin-only list of passengers who, right now, don't
// actually hold a real seat (their seat_number is staff-only or shared with
// someone else, almost always from a bus being swapped on a trip that
// already had passengers). Superadmin either gives them a real seat or
// removes them — removal never deletes the row, it only marks it removed,
// so the full original booking stays on file permanently.
$router->get('/admin/seat-issues', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();
    $pdo = Database::connection();
    $problems = SeatIntegrity::findProblems($pdo);

    return View::render('admin/bookings/seat-issues', [
        'pageTitle' => 'Seat Issues — Ambasa Liner Admin',
        'activeNav' => 'seat-issues',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'problems' => $problems,
    ], 'admin');
});

$router->post('/admin/seat-issues/{id}/assign', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $seatNumber = (int) $request->input('seat_number');
    $stmt = $pdo->prepare(
        'SELECT trip_passengers.*, trips.bus_id FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id WHERE trip_passengers.id = :id'
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $passenger = $stmt->fetch();
    if (!$passenger) {
        http_response_code(404);
        exit('Booking not found.');
    }

    $bus = $pdo->prepare('SELECT seat_layout, COALESCE(total_seats,49) AS total_seats FROM buses WHERE id = :id');
    $bus->execute(['id' => $passenger['bus_id']]);
    $busRow = $bus->fetch();
    $layout = BusLayout::decode($busRow['seat_layout'] ?? null, (int) $busRow['total_seats']);
    $valid = array_column(array_filter($layout['seats'] ?? [], fn($s) => empty($s['staff'])), 'number');
    if (!in_array($seatNumber, $valid, true)) {
        http_response_code(422);
        exit('That is not a real passenger seat on this bus.');
    }

    $conflict = $pdo->prepare(
        "SELECT id FROM trip_passengers WHERE trip_id = :trip AND seat_number = :seat AND id != :id AND payment_status != 'failed'"
    );
    $conflict->execute(['trip' => $passenger['trip_id'], 'seat' => $seatNumber, 'id' => $passenger['id']]);
    if ($conflict->fetch()) {
        http_response_code(409);
        exit('That seat is already taken by someone else.');
    }

    $newLabel = BusLayout::labels($layout)[$seatNumber] ?? (string) $seatNumber;
    $pdo->prepare('UPDATE trip_passengers SET seat_number = :seat, seat_label = :label WHERE id = :id')
        ->execute(['seat' => $seatNumber, 'label' => $newLabel, 'id' => $passenger['id']]);

    \App\Services\ActivityLog::record($pdo, (int) $_SESSION['admin_id'], $_SESSION['admin_name'] ?? null,
        $_SESSION['admin_account_type'] ?? null, 'POST', $request->path,
        "Gave {$passenger['passenger_name']} (receipt {$passenger['receipt_number']}) a real seat: {$newLabel}");

    header('Location: /admin/seat-issues?fixed=1');
    exit;
});

$router->post('/admin/seat-issues/{id}/remove', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $reason = trim((string) $request->input('reason', ''));
    $stmt = $pdo->prepare('SELECT passenger_name, receipt_number FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $passenger = $stmt->fetch();
    if (!$passenger) {
        http_response_code(404);
        exit('Booking not found.');
    }

    // Never a real delete — the row and every detail on it (name, phone,
    // receipt, amount paid) stays in the database forever. Only its active
    // status changes, and removed_at/removed_by/removed_reason record why.
    $pdo->prepare(
        "UPDATE trip_passengers SET payment_status = 'failed', removed_at = NOW(), removed_by = :by, removed_reason = :reason WHERE id = :id"
    )->execute(['by' => $_SESSION['admin_id'], 'reason' => $reason !== '' ? $reason : null, 'id' => (int) $params['id']]);

    \App\Services\ActivityLog::record($pdo, (int) $_SESSION['admin_id'], $_SESSION['admin_name'] ?? null,
        $_SESSION['admin_account_type'] ?? null, 'POST', $request->path,
        "Removed {$passenger['passenger_name']} (receipt {$passenger['receipt_number']}) from their trip — no valid seat" . ($reason !== '' ? ": {$reason}" : ''));

    header('Location: /admin/seat-issues?removed=1');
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
         LEFT JOIN buses ON buses.id = trips.bus_id
         WHERE trip_passengers.id = :id'
    );
    $stmt->execute(['id' => (int) $params['id']]);
    $p = $stmt->fetch();

    if ($p && $p['payment_status'] === 'pending'
        && ($_SESSION['admin_account_type'] ?? '') === 'frontdesk'
        && $p['travel_date'] === date('Y-m-d')
        && \App\Services\ExpenseLedger::dayLocked($pdo, $p['travel_date'])) {
        http_response_code(423);
        exit('Today’s cash has already been collected, so today’s till is closed — this payment can no longer be taken. A manager or admin can still collect it if needed.');
    }

    if ($p && $p['payment_status'] === 'pending') {
        $collect = $pdo->prepare("UPDATE trip_passengers SET payment_status = 'paid', amount_paid = amount
            WHERE id = :id AND payment_status = 'pending'");
        $collect->execute(['id' => $p['id']]);

        if (!$collect->rowCount()) {
            header('Location: /admin/bookings/trip/'.$p['trip_id'], true, 303);
            exit;
        }
        $sent = false;
        if ($p['phone']) {
            $sent = Sms::sendTemplate('ticket_cash_paid', $p['phone'], [
                'receipt' => $p['receipt_number'] ?? $p['group_token'],
                'name' => $p['passenger_name'],
                'seat' => $p['seat_label'],
                'origin' => $p['pickup_point'] ?: $p['origin'],
                'destination' => $p['dropoff_point'] ?: $p['destination'],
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
        if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk') {
            open_ticket_sale((int)$p['id'], false, !$sent);
        }
    }

    header('Location: /admin/bookings/trip/' . ($p['trip_id'] ?? ''));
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

$router->post('/admin/bookings/passenger/{id}/transfer', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired. Please reload the travel list.');
    }
    try {
        $tripId = SeatTransfer::transfer(
            Database::connection(), $_SESSION, (int) $params['id'],
            (string) $request->input('previous_name'),
            (int) $request->input('seat_number')
        );
        header('Location: /admin/bookings/trip/' . $tripId . '?transferred=1');
    } catch (DomainException $error) {
        http_response_code(422);
        exit(e($error->getMessage()) . ' Go back to the travel list to try again.');
    }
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
    $phone = Sms::localMobile((string) $request->input('phone'));

    if ($name !== '') {
        $pdo->prepare('UPDATE trip_passengers SET passenger_name = :name, phone = :phone WHERE id = :id')
            ->execute(['name' => $name, 'phone' => $phone ?: null, 'id' => (int) $params['id']]);
    }

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/trip/' . ($tripId ?: '')));
    exit;
});

// Lets staff correct the pickup/drop-off points typed at booking time without
// touching the seat, fare or payment — e.g. the passenger asked for a
// different stop after the ticket was issued.
$router->post('/admin/bookings/passenger/{id}/edit-pickup', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $pdo->prepare('UPDATE trip_passengers SET pickup_point = :pickup, dropoff_point = :dropoff WHERE id = :id')
        ->execute([
            'pickup' => trim((string) $request->input('pickup_point')) ?: null,
            'dropoff' => trim((string) $request->input('dropoff_point')) ?: null,
            'id' => (int) $params['id'],
        ]);

    $redirect = (string) $request->input('redirect', '');
    header('Location: ' . ($redirect !== '' ? $redirect : '/admin/bookings/ticket/' . (int) $params['id']));
    exit;
});

// --- Customers: a dedicated directory of everyone who has travelled or sent/
// received a parcel with us — not buried inside Reports. --------------------

// Shared by the page and the Excel export, so the "who counts as a
// customer" definition only lives in one place.
$fetchCustomers = function (PDO $pdo, string $search): array {
    $ticketCutoff = (int)setting('cleanup_customers_trip_passengers','0');
    $parcelCutoff = (int)setting('cleanup_customers_parcels','0');
    $sql = "SELECT DATE(activity) activity_date, name, phone,
                   SUM(trips) trips, SUM(parcels_sent) parcels_sent, SUM(parcels_received) parcels_received,
                   SUM(paid) total_spent, MAX(activity) last_activity,
                   DENSE_RANK() OVER (ORDER BY name, phone) customer_number
            FROM (
                SELECT created_at activity, passenger_name name, phone, 1 trips, 0 parcels_sent,
                       0 parcels_received, amount_paid paid
                FROM trip_passengers WHERE id>$ticketCutoff AND payment_status!='failed'
                UNION ALL
                SELECT created_at, sender_name, sender_phone, 0, 1, 0, amount_paid FROM parcels WHERE id>$parcelCutoff
                UNION ALL
                SELECT created_at, recipient_name, recipient_phone, 0, 0, 1, 0 FROM parcels WHERE id>$parcelCutoff
                UNION ALL
                SELECT last_activity, passenger_name, phone, 0, 0, 0, 0 FROM retained_contacts
            ) activity_rows"
        . ($search !== '' ? ' WHERE name LIKE ? OR phone LIKE ?' : '')
        . ' GROUP BY DATE(activity), name, phone ORDER BY activity_date DESC, last_activity DESC, name, phone';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($search !== '' ? ['%'.$search.'%', '%'.$search.'%'] : []);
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
            $c['activity_date'], $c['name'], $c['phone'] ?: '—', (int) $c['trips'], (int) $c['parcels_sent'], (int) $c['parcels_received'],
            number_format((float) $c['total_spent'], 2),
        ];
        $totals['trips'] += (int) $c['trips'];
        $totals['parcels_sent'] += (int) $c['parcels_sent'];
        $totals['parcels_received'] += (int) $c['parcels_received'];
        $totals['total_spent'] += (float) $c['total_spent'];
    }
    $rows[] = ['TOTAL', '', '', $totals['trips'], $totals['parcels_sent'], $totals['parcels_received'], number_format($totals['total_spent'], 2)];

    $bytes = SimpleXlsx::build(
        'AMBASA LINER — Customers Report',
        $search !== '' ? 'Filtered: "' . $search . '" | Generated ' . date('d M Y H:i') : 'Generated ' . date('d M Y H:i'),
        ['Activity Date', 'Name', 'Phone', 'Trips', 'Parcels Sent', 'Parcels Received', 'Daily Spend (KES)'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="customers-report.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

// --- Reports: customer lists for everyone, full revenue gated by permission -

$router->get('/admin/finances', function ($request) use ($requireAdmin, $requirePermission) {
    // A frontdesk account reaches this through the Reports menu tile, gated
    // by Frontdesk::allows()'s whitelist (checked for every request), not by
    // the 'reports' admin permission — that permission is only ever granted
    // to office admins/managers, never to frontdesk accounts.
    if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk') {
        $requireAdmin();
    } else {
        $requirePermission('reports');
    }
    $db = Database::connection();
    $today = ExpenseLedger::today();
    $from = (string) $request->input('from', $today);
    $to = (string) $request->input('to', $today);
    if (!ExpenseLedger::validDay($from) || !ExpenseLedger::validDay($to) || $from > $to) {
        $from = $to = $today;
    }
    $dataset = (string) $request->input('dataset', 'finances');
    if (!isset(\App\Services\TransactionRegister::DATASETS[$dataset])) $dataset = 'finances';

    $isFrontdesk = ($_SESSION['admin_account_type'] ?? '') === 'frontdesk';
    if ($isFrontdesk) {
        // A frontdesk account sees only their own office and their own sales
        // — not another office, and not another agent's figures.
        $isScopedOffice = true;
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $agentId = (int) $_SESSION['admin_id'];
    } else {
        $scope = ExpenseLedger::reviewerScope($db, (int) $_SESSION['admin_id']);
        $isScopedOffice = (bool) $scope;
        $officeId = $scope ?: (int) $request->input('office', 0);
        $agentId = (int) $request->input('agent', 0);
    }
    $offices = $db->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();
    $agents = \App\Services\FrontdeskReport::frontdeskAgents($db, $officeId);
    if (!$isFrontdesk && $agentId && !in_array($agentId, array_column($agents, 'id'), true)) $agentId = 0;

    $result = \App\Services\TransactionRegister::report($db, $dataset, $from, $to, $officeId, $agentId);

    return View::render('admin/finances', $result + [
        'dataset' => $dataset, 'from' => $from, 'to' => $to, 'today' => $today,
        'officeId' => $officeId, 'agentId' => $agentId, 'offices' => $offices, 'agents' => $agents,
        'isScopedOffice' => $isScopedOffice, 'isFrontdesk' => $isFrontdesk,
        'pageTitle' => 'Finance report — Ambasa Liner', 'activeNav' => 'finances',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
    ], 'admin');
});

// Excel download of the Finance report — same dataset/office/agent/date
// scoping as the page itself (frontdesk forced to their own office and own
// sales; everyone else can choose, same as /admin/finances). Used by both
// the page's own "Download Excel" button and the Ambasa AI export tool.
$router->get('/admin/finances/export.xlsx', function ($request) use ($requireAdmin, $requirePermission) {
    if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk') {
        $requireAdmin();
    } else {
        $requirePermission('reports');
    }
    $db = Database::connection();
    $today = ExpenseLedger::today();
    $from = (string) $request->input('from', $today);
    $to = (string) $request->input('to', $today);
    if (!ExpenseLedger::validDay($from) || !ExpenseLedger::validDay($to) || $from > $to) {
        $from = $to = $today;
    }
    $dataset = (string) $request->input('dataset', 'finances');
    if (!isset(\App\Services\TransactionRegister::DATASETS[$dataset])) $dataset = 'finances';

    $isFrontdesk = ($_SESSION['admin_account_type'] ?? '') === 'frontdesk';
    if ($isFrontdesk) {
        $officeId = (int) ($_SESSION['admin_office_id'] ?? 0);
        $agentId = (int) $_SESSION['admin_id'];
    } else {
        $scope = ExpenseLedger::reviewerScope($db, (int) $_SESSION['admin_id']);
        $officeId = $scope ?: (int) $request->input('office', 0);
        $agentId = (int) $request->input('agent', 0);
        if ($agentId) {
            $agents = \App\Services\FrontdeskReport::frontdeskAgents($db, $officeId);
            if (!in_array($agentId, array_column($agents, 'id'), true)) $agentId = 0;
        }
    }

    $result = \App\Services\TransactionRegister::report($db, $dataset, $from, $to, $officeId, $agentId);
    $rows = [];
    foreach ($result['rows'] as $r) {
        $rows[] = [
            $r['id'], date('d M Y', strtotime($r['date'])), $r['office'], $r['department'], $r['type'],
            $r['category'], number_format($r['amount'], 2), $r['method'], $r['approval'], $r['person'],
            ($r['sign'] >= 0 ? '+' : '-') . number_format(abs($r['sign']), 2), $r['notes'],
        ];
    }
    $o = $result['breakdown']['overall'];
    $rows[] = ['TOTAL', '', '', '', '', '', '', '', '', '',
        number_format($o['revenue'] - $o['expenses'], 2) . ' net', (int) $o['transactions'] . ' transactions'];

    $label = \App\Services\TransactionRegister::DATASETS[$dataset];
    $bytes = \App\Support\SimpleXlsx::build(
        'AMBASA LINER — ' . $label,
        $period = date('d M Y', strtotime($from)) . ($from === $to ? '' : ' to ' . date('d M Y', strtotime($to))),
        ['Transaction ID', 'Date', 'Office', 'Department', 'Type', 'Category', 'Amount (KES)', 'Payment Method', 'Approval Status', 'Responsible Person', 'Amount with Sign', 'Reference / Notes'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="finance-report-' . $dataset . '-' . date('Y-m-d') . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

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

    try {
        $scope = ExpenseLedger::reviewerScope($pdo,(int)$_SESSION['admin_id']);
    } catch (DomainException $error) {
        http_response_code(403);
        exit($error->getMessage());
    }
    $branches = $pdo->prepare("SELECT id,CONCAT_WS(' · ',main_location,name) AS name FROM offices
        WHERE ?=0 OR id=? ORDER BY main_location, offices.name, id");
    $branches->execute([$scope,$scope]);
    $majorOffices = $branches->fetchAll();
    if (!$majorOffices) {
        http_response_code(403);
        exit('No assigned office available.');
    }
    $officeIds = array_column($majorOffices, 'id');
    $officeNames = array_column($majorOffices, 'name');

    // Revenue, by office and payment method (bookings collected via that office's trips).
    $ticketMoney = RecordCleanup::TICKETS;
    $byMethodStmt = $pdo->prepare(
        "SELECT IF(trip_passengers.channel='online',-1,trips.office_id) AS branch, trip_passengers.payment_method, COALESCE(SUM(trip_passengers.amount_paid),0) collected
         FROM $ticketMoney trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trip_passengers.payment_status = 'paid' AND DATE(trip_passengers.created_at) = ?
         AND (? = 0 OR trips.office_id = ?) GROUP BY branch, trip_passengers.payment_method"
    );
    $byMethodStmt->execute([$date,$scope,$scope]);
    $bookingsByOfficeMethod = [];
    foreach ($byMethodStmt->fetchAll() as $row) {
        $bookingsByOfficeMethod[$row['branch']][$row['payment_method']] = (float) $row['collected'];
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
    $ledger = ExpenseLedger::records($pdo,$scope,0,$date,$date);
    if (isset($ledger['groups'][0])) {
        $officeIds[] = 0;
        $officeNames[] = 'General';
    }
    $officeIds[] = -1;
    $officeNames[] = 'Online';
    $costs = [];
    foreach ($ledger['groups'] as $office=>$group) {
        foreach ($group['rows'] as $expense) {
            $amount = &$costs[$expense['approval_status']][$expense['category']][$office];
            $amount = ($amount ?? 0) + (int)round($expense['amount']*100);
            unset($amount);
        }
    }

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

    $expenseSections = [];
    foreach (['pending','rejected','approved'] as $status) {
        if (empty($costs[$status]) && $status!=='approved') continue;
        $expenseRows = [];
        $expenseTotals = array_fill(0,count($officeIds),0.0);
        foreach ($costs[$status] ?? [] as $category=>$byOffice) {
            $values = [];
            foreach ($officeIds as $i=>$id) {
                $values[$i] = ($byOffice[$id] ?? 0)/100;
                $expenseTotals[$i] += $values[$i];
            }
            $expenseRows[] = [$category,$values];
        }
        $expenseSections[] = ['expense'=>true,'heading'=>ucfirst($status).' expenses',
            'rows'=>$expenseRows,'total_label'=>'Total '.$status,'total_values'=>$expenseTotals];
        if ($status==='approved') $approvedTotals = $expenseTotals;
    }

    $netValues = [];
    foreach ($officeIds as $i => $id) {
        $netValues[] = $revenueTotals[$i] - $approvedTotals[$i];
    }

    $bytes = SimpleXlsx::buildStatement(
        'AMBASA LINER',
        date('l, j F Y', strtotime($date)),
        $officeNames,
        [
            ['heading' => 'Revenue', 'rows' => $revenueRows, 'total_label' => 'Total Revenue', 'total_values' => $revenueTotals],
            ...$expenseSections,
        ],
        [['Net Profit (Loss)', $netValues]]
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="finance-report-' . $date . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

$router->get('/admin/reports/daily.csv', function ($request) use ($requireAdmin, $requirePermission) {
    $requireAdmin();
    $office = (int) ($_SESSION['admin_office_id'] ?? 0);
    if (!$office || in_array($_SESSION['admin_account_type'] ?? '', ['admin','superadmin'], true)) {
        $requirePermission('reports');
        $office = (int) $request->input('office_id', 0);
    }
    $from = (string) $request->input('from', date('Y-m-d'));
    $to = (string) $request->input('to', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $to)) {
        http_response_code(400);
        exit('Invalid date range.');
    }
    $report = UserSales::report(Database::connection(), $from, $to, (int) $request->input('staff_id', 0), $office, $request->input('channel') === 'online', $request->input('tab') !== 'finance');
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="daily-user-sales-' . $from . '-to-' . $to . '.csv"');
    UserSales::csv($report, $request->input('view') === 'payments');
    exit;
});

$router->get('/admin/reports', function ($request) use ($requireAdmin, $requirePermission) {
    $accountType = $_SESSION['admin_account_type'] ?? '';
    $role = $_SESSION['admin_role'] ?? 'admin';
    $permissions = $_SESSION['admin_permissions'] ?? [];
    $officeId = (int) ($_SESSION['admin_office_id'] ?? 0) ?: null;
    $isScopedOffice = $officeId && !in_array($accountType, ['admin', 'superadmin'], true);

    if ($request->input('tab') === 'expenses') {
        $requireAdmin();
        $pdo = Database::connection();
        try {
            $scope = ExpenseLedger::reviewerScope($pdo,(int)$_SESSION['admin_id']);
        } catch (DomainException $error) {
            http_response_code(403);
            exit($error->getMessage());
        }
        $super = !$scope;
        $today = ExpenseLedger::today();
        $fromDate = (string)$request->input('from',substr($today,0,8).'01');
        $toDate = (string)$request->input('to',$today);
        foreach ([$fromDate,$toDate] as $day) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day) || date('Y-m-d',strtotime($day))!==$day || $fromDate>$toDate) {
                http_response_code(422);
                exit('Choose a valid date range.');
            }
        }
        $branch = $super ? (int)$request->input('office_id',0) : $scope;
        return View::render('admin/reports',[
            'tab'=>'expenses','pageTitle'=>'Expenses','activeNav'=>'reports',
            'adminName'=>$_SESSION['admin_name'] ?? 'Admin','canViewOfficeReports'=>!$super,
            'canSeeRevenue'=>$super || in_array('reports',$permissions,true),
            'ledger'=>ExpenseLedger::records($pdo,$branch,0,$fromDate,$toDate),
            'fromDate'=>$fromDate,'toDate'=>$toDate,'branch'=>$branch,'super'=>$super,
            'officeList'=>$super ? $pdo->query('SELECT id,name,main_location FROM offices ORDER BY main_location,name')->fetchAll() : [],
        ],'admin');
    }

    if (in_array($request->input('tab'), ['finance','sales_collection'],true)) {
        $requireAdmin();
        try {
            $officeId = ExpenseLedger::reviewerScope(Database::connection(),(int)$_SESSION['admin_id']);
            $isScopedOffice = $officeId > 0;
        } catch (DomainException $error) {
            http_response_code(403);
            exit($error->getMessage());
        }
    }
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

    $defaultFrom = in_array($tab, ['daily','finance'], true) ? date('Y-m-d') : date('Y-m-01');
    $fromDate = (string) $request->input('from', $defaultFrom);
    $toDate = (string) $request->input('to', date('Y-m-d'));
    $reportStaffId = (int) $request->input('staff_id_report', 0);
    $reportOfficeId = (int) $request->input('office_id_report', 0);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) $fromDate = $defaultFrom;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) $toDate = date('Y-m-d');
    if ($tab === 'sales_collection') {
        $fromDate = $toDate = (string)$request->input('sale_date',ExpenseLedger::today());
        if (!ExpenseLedger::validDay($toDate)) {
            http_response_code(422);
            exit('Invalid collection date.');
        }
    }
    if ($isScopedOffice) {
        $reportOfficeId = $officeId;
    }

    $ledger = null;
    if ($tab==='finance' && $canSeeRevenue && $request->input('office_id_report')!=='online') {
        $ledger = ExpenseLedger::records($pdo,$reportOfficeId,$reportStaffId,$fromDate,$toDate);
    }

    if ($tab === 'daily' || ($tab === 'finance' && $canSeeRevenue)) {
        $onlineOnly = $request->input('office_id_report') === 'online';
        $scope = $isScopedOffice ? $officeId : 0;
        $branches = $pdo->prepare('SELECT id, name, main_location FROM offices WHERE (?=0 OR id=?) ORDER BY main_location, name');
        $branches->execute([$scope, $scope]);
        $users = $pdo->prepare("SELECT id, name FROM admin_users
            WHERE account_type IN ('frontdesk', 'admin', 'superadmin', 'manager')
              AND (? = 0 OR office_id = ?) ORDER BY name");
        $users->execute([$scope, $scope]);
        $dailyData = [
            'pageTitle' => 'Daily User Sales — Ambasa Liner Admin',
            'activeNav' => 'reports',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'tab' => $tab,
            'canSeeRevenue' => $canSeeRevenue,
            'canViewOfficeReports' => (bool) $isScopedOffice,
            'staffReport' => $users->fetchAll(),
            'officeList' => $branches->fetchAll(),
            'onlineOnly' => $onlineOnly,
            'payments' => $request->input('view') === 'payments',
            'fromDate' => $fromDate,
            'toDate' => $toDate,
            'reportStaffId' => $reportStaffId,
            'reportOfficeId' => $reportOfficeId,
            'userSales' => UserSales::report($pdo, $fromDate, $toDate, $reportStaffId, $reportOfficeId, $onlineOnly, $tab === 'daily'),
        ];
        if ($tab === 'daily') {
            // The totals table above answers "how much" — this answers "which
            // tickets" behind that number: every individual booking in range,
            // split the same way staff think about it — by office then by the
            // frontdesk agent who sold it, with online sales broken out
            // separately by route since there's no agent to group those under.
            $bookingWhere = ["tp.payment_status != 'failed'", 'trips.travel_date BETWEEN :from AND :to'];
            $bookingParams = ['from' => $fromDate, 'to' => $toDate];
            if ($onlineOnly) {
                $bookingWhere[] = "tp.channel = 'online'";
            } else {
                $bookingWhere[] = "tp.channel = 'office'";
                if ($reportStaffId) {
                    $bookingWhere[] = 'tp.created_by = :staff_id';
                    $bookingParams['staff_id'] = $reportStaffId;
                }
            }
            if ($scope) {
                $bookingWhere[] = 'trips.office_id = :office_id';
                $bookingParams['office_id'] = $scope;
            } elseif ($reportOfficeId && !$onlineOnly) {
                $bookingWhere[] = 'trips.office_id = :office_id';
                $bookingParams['office_id'] = $reportOfficeId;
            }
            $bookingStmt = $pdo->prepare(
                "SELECT tp.id, tp.passenger_name, tp.seat_label, tp.seat_number, tp.channel, tp.amount_paid,
                        tp.payment_status, trips.origin, trips.destination, trips.travel_date,
                        COALESCE(NULLIF(tp.pickup_point,''),trips.origin) AS pickup_point,
                        COALESCE(NULLIF(tp.dropoff_point,''),trips.destination) AS dropoff_point,
                        buses.name AS bus_name, offices.name AS office_name, booked.name AS booked_by_name
                 FROM trip_passengers tp
                 JOIN trips ON trips.id = tp.trip_id
                 LEFT JOIN buses ON buses.id = trips.bus_id
                 LEFT JOIN offices ON offices.id = trips.office_id
                 LEFT JOIN admin_users booked ON booked.id = tp.created_by
                 WHERE " . implode(' AND ', $bookingWhere) . "
                 ORDER BY trips.travel_date DESC, trips.departure_time DESC"
            );
            $bookingStmt->execute($bookingParams);
            $dailyBookings = ['office' => [], 'online' => []];
            foreach ($bookingStmt->fetchAll() as $row) {
                if ($row['channel'] === 'online') {
                    $route = $row['origin'] . ' › ' . $row['destination'];
                    $dailyBookings['online'][$route][] = $row;
                } else {
                    $office = $row['office_name'] ?: 'No office';
                    $agent = $row['booked_by_name'] ?: 'Unknown';
                    $dailyBookings['office'][$office][$agent][] = $row;
                }
            }
            $dailyData['dailyBookings'] = $dailyBookings;
            return View::render('admin/reports', $dailyData, 'admin');
        }
    }

    if ($tab === 'sales_collection') {
        $collection=ExpenseLedger::collectionData($pdo,$reportOfficeId,$reportStaffId,$toDate);
        return View::render('admin/reports',compact('tab','fromDate','toDate','canSeeRevenue')+$collection+[
            'pageTitle'=>'Sales Collection','activeNav'=>'reports','adminName'=>$_SESSION['admin_name'] ?? 'Admin',
            'canViewOfficeReports'=>(bool)$isScopedOffice,
        ],'admin');
    }

    $passengerScope = $isScopedOffice ? 'AND trips.office_id = :office_id' : '';
    $passengersStmt = $pdo->prepare(
        "SELECT trip_passengers.*, trips.origin, trips.destination, trips.travel_date, trips.departure_time, buses.name AS bus_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         LEFT JOIN buses ON buses.id = trips.bus_id
         WHERE trip_passengers.payment_status != 'failed'
           {$passengerScope}
         ORDER BY trips.travel_date DESC, trips.departure_time DESC"
    );
    $passengersStmt->execute($isScopedOffice ? ['office_id' => $officeId] : []);
    $passengers = $passengersStmt->fetchAll();

    $ticketMoney = RecordCleanup::TICKETS;
    $tripCutoff = (int)setting('cleanup_reports_trips','0');
    $ticketCutoff = (int)setting('cleanup_customers_trip_passengers','0');
    // Visible to every admin: cash/M-Pesa actually collected (confirmed paid only).
    if ($isScopedOffice) {
        $collectedStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(tp.amount_paid),0) FROM $ticketMoney tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status = 'paid' AND t.office_id = :office_id"
        );
        $collectedStmt->execute(['office_id' => $officeId]);
        $collected = $collectedStmt->fetchColumn();

        $collectedOnlineStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(tp.amount_paid),0) FROM $ticketMoney tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status = 'paid' AND tp.channel = 'online' AND t.office_id = :office_id"
        );
        $collectedOnlineStmt->execute(['office_id' => $officeId]);
        $collectedOnline = $collectedOnlineStmt->fetchColumn();

        $collectedOfficeStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(tp.amount_paid),0) FROM $ticketMoney tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status = 'paid' AND tp.channel = 'office' AND t.office_id = :office_id"
        );
        $collectedOfficeStmt->execute(['office_id' => $officeId]);
        $collectedOffice = $collectedOfficeStmt->fetchColumn();
    } else {
        $collected = $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM $ticketMoney sales WHERE amount_paid>0 AND payment_status = 'paid'")->fetchColumn();
        $collectedOnline = $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM $ticketMoney sales WHERE amount_paid>0 AND payment_status = 'paid' AND channel = 'online'")->fetchColumn();
        $collectedOffice = $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM $ticketMoney sales WHERE amount_paid>0 AND payment_status = 'paid' AND channel = 'office'")->fetchColumn();
    }

    $revenue = null;
    $customers = [];
    $offices = [];
    $staffReport = [];
    $busReport = [];
    $routeReport = [];
    $parcelManifest = [];

    if ($canSeeRevenue || $isScopedOffice) {
        $revenue = [
            'total_booked' => (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM $ticketMoney sales WHERE payment_status != 'failed'")->fetchColumn(),
            'outstanding' => (float) $pdo->query("SELECT COALESCE(SUM(amount - amount_paid),0) FROM $ticketMoney sales WHERE payment_status = 'pending'")->fetchColumn(),
            'by_method' => $pdo->query(
                "SELECT payment_method, COUNT(*) count, COALESCE(SUM(amount_paid),0) collected
                 FROM $ticketMoney sales WHERE amount_paid>0 AND payment_status = 'paid' GROUP BY payment_method"
            )->fetchAll(),
        ];

        $customers = $pdo->query(
            "SELECT passenger_name, phone, COUNT(*) trips, COALESCE(SUM(amount_paid),0) total_spent, MAX(created_at) last_trip
             FROM trip_passengers WHERE id>$ticketCutoff AND payment_status != 'failed'
             GROUP BY passenger_name, phone
             ORDER BY total_spent DESC LIMIT 200"
        )->fetchAll();

        // Each customer row above is a combined total across every booking they've
        // ever made — on its own that hides that someone with "5 trips" actually
        // travelled on five different dates. Fetch the individual bookings behind
        // each customer so the page can show a per-date breakdown with a link to
        // that specific booking's receipt, instead of just the lifetime totals.
        $customerBookings = [];
        if ($customers) {
            $bookingStmt = $pdo->prepare(
                "SELECT trip_passengers.id, trip_passengers.passenger_name, trip_passengers.phone,
                        trip_passengers.seat_label, trip_passengers.seat_number, trip_passengers.amount_paid,
                        trip_passengers.receipt_number, trips.origin, trips.destination, trips.travel_date
                 FROM trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
                 WHERE trip_passengers.passenger_name = :name AND trip_passengers.phone <=> :phone
                   AND trip_passengers.id>$ticketCutoff AND trip_passengers.payment_status != 'failed'
                 ORDER BY trips.travel_date DESC, trips.departure_time DESC"
            );
            foreach ($customers as $c) {
                $bookingStmt->execute(['name' => $c['passenger_name'], 'phone' => $c['phone']]);
                $customerBookings[$c['passenger_name'] . '|' . $c['phone']] = $bookingStmt->fetchAll();
            }
        }

        $expenseScope = $role === 'superadmin' ? 0 : (int)(ExpenseLedger::office($pdo,(int)$_SESSION['admin_id'])['id'] ?? -1);
        if ($tab === 'offices') {
            $offices = MainLocations::officeReport($pdo, $expenseScope);
        }

        $staffReport = $pdo->query(
            "SELECT admin_users.id, admin_users.name,
                    offices.name AS office_name, offices.id AS branch_id, offices.main_location,
                    COUNT(trip_passengers.id) bookings,
                    COALESCE(SUM(trip_passengers.amount_paid),0) collected
             FROM admin_users
             JOIN offices ON offices.id = admin_users.office_id
             LEFT JOIN trip_passengers ON trip_passengers.created_by = admin_users.id
                 AND trip_passengers.channel = 'office'
                 AND trip_passengers.payment_status != 'failed'
             WHERE admin_users.account_type = 'frontdesk'
             GROUP BY admin_users.id, admin_users.name, offices.id, offices.name, offices.main_location
             ORDER BY offices.main_location, offices.name, offices.id, collected DESC, admin_users.name ASC"
        )->fetchAll();

        $busReport = $pdo->query(
            "SELECT buses.id, buses.name, buses.plate_number,
                    COUNT(DISTINCT IF(trips.id>$tripCutoff OR trip_passengers.id IS NOT NULL,trips.id,NULL)) trips,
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
            $staffReportStmt = $pdo->prepare(
                "SELECT admin_users.id, admin_users.name, offices.name AS office_name, offices.id AS branch_id, offices.main_location,
                        COUNT(trip_passengers.id) bookings,
                        COALESCE(SUM(trip_passengers.amount_paid),0) collected
                 FROM admin_users
                 JOIN offices ON offices.id = admin_users.office_id
                 LEFT JOIN trip_passengers ON trip_passengers.created_by = admin_users.id
                     AND trip_passengers.channel = 'office'
                     AND trip_passengers.payment_status != 'failed'
                 WHERE admin_users.office_id = :office_id
                    AND admin_users.account_type = 'frontdesk'
                 GROUP BY admin_users.id, admin_users.name, offices.id, offices.name, offices.main_location
                 ORDER BY offices.main_location, offices.name, offices.id, collected DESC, admin_users.name ASC"
            );
            $staffReportStmt->execute(['office_id' => $officeId]);
            $staffReport = $staffReportStmt->fetchAll();

            $busReportStmt = $pdo->prepare(
                "SELECT buses.id, buses.name, buses.plate_number,
                        COUNT(DISTINCT IF(trips.id>$tripCutoff OR trip_passengers.id IS NOT NULL,trips.id,NULL)) trips,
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

    if ($staffReport) RecordCleanup::staffHistory($pdo, $staffReport);
    $officeList = $canSeeRevenue ? $pdo->query('SELECT * FROM offices ORDER BY name ASC')->fetchAll() : [];
    $selectedStaffId = (int) $request->input('staff_id', 0);
    $selectedStaff = null;
    $staffSales = [];
    if ($tab === 'staff' && $selectedStaffId) {
        $staffStmt = $pdo->prepare(
            'SELECT admin_users.id, admin_users.name, admin_users.office_id, offices.name AS office_name, offices.main_location
             FROM admin_users LEFT JOIN offices ON offices.id = admin_users.office_id
             WHERE admin_users.id = :id AND admin_users.account_type = "frontdesk"'
        );
        $staffStmt->execute(['id' => $selectedStaffId]);
        $selectedStaff = $staffStmt->fetch() ?: null;

        if ($isScopedOffice && (int)($selectedStaff['office_id'] ?? 0) !== $officeId) $selectedStaff = null;
        if ($selectedStaff) {
            $salesStmt = $pdo->prepare(
                'SELECT trip_passengers.id, trip_passengers.passenger_name,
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

    $parcelCutoff = (int)setting('cleanup_reports_parcels','0');
    $parcelSql = "SELECT parcels.*, offices.name AS origin_office_name,
                         recorder.name AS recorded_by_name
                  FROM parcels
                  LEFT JOIN offices ON offices.id = parcels.origin_office_id
                  LEFT JOIN admin_users recorder ON recorder.id = parcels.recorded_by
                  WHERE parcels.id>$parcelCutoff AND DATE(parcels.created_at) BETWEEN :from_date AND :to_date";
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
    $destinationBreakdown = \App\Services\TripSummary::destinationBreakdown($passengers);

    return View::render('admin/reports', [
        'pageTitle' => 'Reports — Ambasa Liner Admin',
        'activeNav' => 'reports',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'tab' => $tab,
        'passengers' => $passengers,
        'destinationBreakdown' => $destinationBreakdown,
        'collected' => (float) $collected,
        'collectedOnline' => (float) $collectedOnline,
        'collectedOffice' => (float) $collectedOffice,
        'canSeeRevenue' => $canSeeRevenue,
        'canViewOfficeReports' => (bool) $isScopedOffice,
        'revenue' => $revenue,
        'ledger' => $ledger,
        'financeDaily' => $dailyData ?? [],
        'customers' => $customers,
        'customerBookings' => $customerBookings ?? [],
        'offices' => $offices,
        'officeList' => $officeList,
        'staffReport' => $staffReport,
        'selectedStaff' => $selectedStaff,
        'staffIdRequested' => $selectedStaffId,
        'staffSales' => $staffSales,
        'parcelManifest' => $parcelManifest,
        'fromDate' => $fromDate,
        'toDate' => $toDate,
        'reportStaffId' => $reportStaffId,
        'reportOfficeId' => $reportOfficeId,
        'busReport' => $busReport,
        'routeReport' => $routeReport,
    ], 'admin');
});

// What conductors recorded at the door — who actually travelled and who was
// ticked "not on bus" with a reason — kept separate from the main Reports
// tab so a trip's outcome is as easy to audit as its bookings are.
$router->get('/admin/reports/travel', function ($request) use ($requireAdmin, $requirePermission) {
    $accountType = $_SESSION['admin_account_type'] ?? '';
    // Global: every account sees every office's travel report, not just
    // their own — no more scoping a frontdesk/manager down to one office.
    $isScopedOffice = false;
    if (in_array($accountType, ['frontdesk', 'manager'], true)) {
        $requireAdmin();
    } else {
        $requirePermission('reports');
    }

    $pdo = Database::connection();
    $from = (string) $request->input('from', date('Y-m-d', strtotime('-6 days')));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from, $to] as $day) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || date('Y-m-d', strtotime($day)) !== $day || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }

    $officeScope = $isScopedOffice ? 'AND trips.office_id = :office_id' : '';
    $stmt = $pdo->prepare(
        "SELECT trip_passengers.id, trip_passengers.passenger_name, trip_passengers.seat_label, trip_passengers.seat_number,
                trip_passengers.phone, trip_passengers.boarded, trip_passengers.absent_reason,
                trips.id AS trip_id, trips.origin, trips.destination, trips.travel_date, trips.departure_time, buses.name AS bus_name
         FROM trip_passengers
         JOIN trips ON trips.id = trip_passengers.trip_id
         LEFT JOIN buses ON buses.id = trips.bus_id
         WHERE trip_passengers.payment_status != 'failed'
           AND trips.travel_date BETWEEN :from AND :to
           AND (trip_passengers.boarded = 1 OR trip_passengers.absent_reason IS NOT NULL)
           {$officeScope}
         ORDER BY trips.travel_date DESC, trips.departure_time DESC, trip_passengers.seat_number ASC"
    );
    $params = ['from' => $from, 'to' => $to];
    if ($isScopedOffice) $params['office_id'] = $officeId;
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $trips = [];
    foreach ($rows as $r) {
        if (!isset($trips[$r['trip_id']])) {
            $trips[$r['trip_id']] = [
                'origin' => $r['origin'], 'destination' => $r['destination'], 'travel_date' => $r['travel_date'],
                'departure_time' => $r['departure_time'], 'bus_name' => $r['bus_name'], 'passengers' => [],
            ];
        }
        $trips[$r['trip_id']]['passengers'][] = $r;
    }

    return View::render('admin/reports-travel', [
        'pageTitle' => 'Passengers Travel Report — Ambasa Liner Admin',
        'activeNav' => 'reports-travel',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'from' => $from,
        'to' => $to,
        'trips' => $trips,
        'totalTraveled' => count(array_filter($rows, fn($r) => (int) $r['boarded'] === 1)),
        'totalAbsent' => count(array_filter($rows, fn($r) => !empty($r['absent_reason']))),
    ], 'admin');
});

$router->get('/admin/reports/parcel-manifest', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();

    // Global: every account sees every office's parcels on this report, not
    // just their own office's — the origin/destination filters below are
    // still there for anyone who wants to narrow it down themselves.
    $from = (string) $request->input('from', date('Y-m-d', strtotime('-6 days')));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from, $to] as $day) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || date('Y-m-d', strtotime($day)) !== $day || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }
    $originOfficeId = (int) $request->input('origin_office_id', 0) ?: null;
    $destOfficeId = (int) $request->input('destination_office_id', 0) ?: null;
    $packagingType = trim((string) $request->input('packaging_type', ''));
    $routeId = (int) $request->input('route_id', 0) ?: null;

    $where = ['DATE(parcels.created_at) BETWEEN :from AND :to'];
    $params = ['from' => $from, 'to' => $to];
    if ($originOfficeId) { $where[] = 'parcels.origin_office_id = :origin_office_id'; $params['origin_office_id'] = $originOfficeId; }
    if ($destOfficeId) { $where[] = 'parcels.destination_office_id = :destination_office_id'; $params['destination_office_id'] = $destOfficeId; }
    if ($packagingType !== '') { $where[] = 'parcels.packaging_type = :packaging_type'; $params['packaging_type'] = $packagingType; }

    $routes = $pdo->query('SELECT id,origin,destination FROM routes ORDER BY origin,destination')->fetchAll();
    if ($routeId) {
        $selectedRoute = array_values(array_filter($routes, fn($r) => (int) $r['id'] === $routeId))[0] ?? null;
        if ($selectedRoute) {
            $where[] = 'parcels.origin = :route_origin AND parcels.destination = :route_destination';
            $params['route_origin'] = $selectedRoute['origin'];
            $params['route_destination'] = $selectedRoute['destination'];
        }
    }

    $stmt = $pdo->prepare(
        "SELECT parcels.*, oo.name AS origin_office_name, do.name AS destination_office_name
         FROM parcels
         LEFT JOIN offices oo ON oo.id = parcels.origin_office_id
         LEFT JOIN offices do ON do.id = parcels.destination_office_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY parcels.created_at DESC"
    );
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

    return View::render('admin/reports-parcel-manifest', [
        'pageTitle' => 'Parcel Manifest Report — Ambasa Liner Admin',
        'activeNav' => 'reports-parcel-manifest',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'from' => $from, 'to' => $to,
        'originOfficeId' => $originOfficeId, 'destinationOfficeId' => $destOfficeId, 'packagingType' => $packagingType,
        'routeId' => $routeId, 'routes' => $routes,
        'offices' => $pdo->query('SELECT id,name FROM offices ORDER BY name')->fetchAll(),
        'packagingTypes' => $pdo->query('SELECT DISTINCT packaging_type FROM parcels WHERE packaging_type IS NOT NULL AND packaging_type <> \'\' ORDER BY packaging_type')->fetchAll(PDO::FETCH_COLUMN),
        'parcels' => $parcels,
        'totalAmount' => array_sum(array_column($parcels, 'cost')),
    ], 'admin');
});

// Excel download of the Parcel Manifest Report — same filters as the page,
// same columns as the on-screen table (minus the blank Signature column,
// which only makes sense as a physical, printed tick box).
$router->get('/admin/reports/parcel-manifest.xlsx', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();

    $from = (string) $request->input('from', date('Y-m-d', strtotime('-6 days')));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from, $to] as $day) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || date('Y-m-d', strtotime($day)) !== $day || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }
    $originOfficeId = (int) $request->input('origin_office_id', 0) ?: null;
    $destOfficeId = (int) $request->input('destination_office_id', 0) ?: null;
    $packagingType = trim((string) $request->input('packaging_type', ''));
    $routeId = (int) $request->input('route_id', 0) ?: null;

    $where = ['DATE(parcels.created_at) BETWEEN :from AND :to'];
    $params = ['from' => $from, 'to' => $to];
    if ($originOfficeId) { $where[] = 'parcels.origin_office_id = :origin_office_id'; $params['origin_office_id'] = $originOfficeId; }
    if ($destOfficeId) { $where[] = 'parcels.destination_office_id = :destination_office_id'; $params['destination_office_id'] = $destOfficeId; }
    if ($packagingType !== '') { $where[] = 'parcels.packaging_type = :packaging_type'; $params['packaging_type'] = $packagingType; }

    $routes = $pdo->query('SELECT id,origin,destination FROM routes ORDER BY origin,destination')->fetchAll();
    if ($routeId) {
        $selectedRoute = array_values(array_filter($routes, fn($r) => (int) $r['id'] === $routeId))[0] ?? null;
        if ($selectedRoute) {
            $where[] = 'parcels.origin = :route_origin AND parcels.destination = :route_destination';
            $params['route_origin'] = $selectedRoute['origin'];
            $params['route_destination'] = $selectedRoute['destination'];
        }
    }

    $stmt = $pdo->prepare(
        "SELECT parcels.*
         FROM parcels
         WHERE " . implode(' AND ', $where) . "
         ORDER BY parcels.created_at DESC"
    );
    $stmt->execute($params);
    $parcels = $stmt->fetchAll();

    $rows = [];
    foreach ($parcels as $i => $p) {
        $rows[] = [
            $i + 1, $p['parcel_code'], $p['waybill_number'] ?? '', $p['sender_name'], $p['recipient_name'],
            $p['packaging_type'] ?? '', (int) ($p['quantity'] ?? 1), $p['description'] ?? $p['item_name'],
            $p['weight'] ?? '', number_format((float) $p['cost'], 2),
        ];
    }

    $title = 'AMBASA LINER — Parcel Manifest Report';
    $subtitle = date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ' | ' . count($parcels) . ' parcel(s), KES ' . number_format(array_sum(array_column($parcels, 'cost')), 2);

    $bytes = SimpleXlsx::build($title, $subtitle,
        ['#', 'Parcel Code', 'Waybill No', 'Sender', 'Receiver', 'Parcel Type', 'NOI', 'Description', 'Weight', 'Amount'],
        $rows
    );

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="parcel-manifest-' . $from . '-to-' . $to . '.xlsx"');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
    exit;
});

$router->get('/admin/reports/parcel-items', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();

    // Global: every account sees every office's parcels here too.
    $from = (string) $request->input('from', date('Y-m-d', strtotime('-6 days')));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from, $to] as $day) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || date('Y-m-d', strtotime($day)) !== $day || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }
    $status = trim((string) $request->input('status', ''));
    $receivingOfficeId = (int) $request->input('receiving_office_id', 0) ?: null;
    $isBranch = $request->input('is_branch') === '1';
    $isHeadoffice = $request->input('is_headoffice') === '1';

    $where = ['DATE(parcels.created_at) BETWEEN :from AND :to'];
    $params = ['from' => $from, 'to' => $to];
    if ($status !== '') { $where[] = 'parcels.status = :status'; $params['status'] = $status; }
    if ($receivingOfficeId) { $where[] = 'parcels.destination_office_id = :receiving_office_id'; $params['receiving_office_id'] = $receivingOfficeId; }
    if ($isHeadoffice) { $where[] = 'do.is_major = 1'; }
    elseif ($isBranch) { $where[] = 'do.is_major = 0'; }

    $stmt = $pdo->prepare(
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
        'pageTitle' => 'Parcel Items Report — Ambasa Liner Admin',
        'activeNav' => 'reports-parcel-items',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'from' => $from, 'to' => $to,
        'status' => $status, 'receivingOfficeId' => $receivingOfficeId,
        'isProjects' => $request->input('is_projects') === '1',
        'isBranch' => $isBranch, 'isHeadoffice' => $isHeadoffice,
        'offices' => $pdo->query('SELECT id,name FROM offices ORDER BY name')->fetchAll(),
        'statuses' => $pdo->query('SELECT DISTINCT status FROM parcels WHERE status IS NOT NULL AND status <> \'\' ORDER BY status')->fetchAll(PDO::FETCH_COLUMN),
        'parcels' => $parcels,
        'totalAmount' => array_sum(array_column($parcels, 'amount_paid')),
    ], 'admin');
});

// Admin/superadmin/manager version of Parcel Agent Sales — frontdesk gets the
// same report, scoped to just themselves, via app/Routes/frontdesk.php.
$router->get('/admin/reports/parcel-agent-sales', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();

    $accountType = $_SESSION['admin_account_type'] ?? '';
    $officeId = (int) ($_SESSION['admin_office_id'] ?? 0) ?: null;
    $isScopedOffice = $officeId && !in_array($accountType, ['admin', 'superadmin'], true);

    // Daily by default, same as every other sales report (Daily User Sales,
    // My Sales) — a fixed -6 days window made "today" silently include the
    // last week's parcels, which read as sales carrying forward day to day.
    $from = (string) $request->input('from', date('Y-m-d'));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from, $to] as $day) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $day) || date('Y-m-d', strtotime($day)) !== $day || $from > $to) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }

    // An office filter, so one office's agents are never listed alongside
    // another's — a non-scoped admin/superadmin may pick a specific office
    // ('all' by default), a scoped account is always locked to its own.
    // $officeExplicit tracks whether the office dropdown was actually
    // submitted (even as "All offices") — only then is a combined, every-
    // office view something the admin genuinely asked for.
    $officeExplicit = $isScopedOffice ? true : $request->input('office_id', null) !== null;
    $officeFilter = $isScopedOffice ? $officeId : (int) $request->input('office_id', 0);
    $offices = $pdo->query('SELECT id, name FROM offices ORDER BY name')->fetchAll();

    $agents = \App\Services\FrontdeskReport::parcelAgents($pdo, $officeFilter);
    $defaultAgent = $isScopedOffice ? (int) ($_SESSION['admin_id'] ?? 0) : 0;
    $agentId = (int) $request->input('agent_id', $defaultAgent ?: ($agents[0]['id'] ?? 0));
    // Never let a selected agent escape the chosen office filter.
    if ($officeFilter && !in_array($agentId, array_column($agents, 'id'), true)) $agentId = $agents[0]['id'] ?? 0;

    // Until the admin explicitly asks for "All offices", a selected (or
    // default) agent locks the whole page — summary included — to that
    // agent's own office, so picking one frontdesk account never pulls
    // another office's totals in alongside it.
    if (!$officeExplicit && $agentId) {
        $agentOffice = $pdo->prepare('SELECT office_id FROM admin_users WHERE id = ?');
        $agentOffice->execute([$agentId]);
        $officeFilter = (int) $agentOffice->fetchColumn();
    }

    $rows = $agentId ? \App\Services\FrontdeskReport::parcelAgentSalesDetail($pdo, $from, $to, $agentId, $officeFilter) : [];

    // Per-office, per-agent totals for the whole scope (not limited to the
    // one agent picked above) — a combined summary for each office so
    // Nairobi's parcel sales are never folded into Moyale's, or any other
    // office's, in the same figure.
    $summary = \App\Services\FrontdeskReport::parcelAgentSales($pdo, $from, $to, $officeFilter, 0);
    $officeSummaries = [];
    foreach ($summary as $row) {
        $office = $row['office_name'] ?: 'Unassigned';
        $officeSummaries[$office]['agents'][] = $row;
        $officeSummaries[$office]['parcel_count'] = ($officeSummaries[$office]['parcel_count'] ?? 0) + (int) $row['parcel_count'];
        $officeSummaries[$office]['total_cost'] = ($officeSummaries[$office]['total_cost'] ?? 0) + (float) $row['total_cost'];
        $officeSummaries[$office]['total_paid'] = ($officeSummaries[$office]['total_paid'] ?? 0) + (float) $row['total_paid'];
    }

    return View::render('admin/reports-parcel-agent-sales', [
        'pageTitle' => 'Parcel agent sales',
        'activeNav' => 'reports-parcel-agent-sales',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Parcel agent sales report', 'url' => null]],
        'from' => $from, 'to' => $to,
        'offices' => $offices, 'officeFilter' => $officeFilter, 'isScopedOffice' => $isScopedOffice,
        'agents' => $agents, 'agentId' => $agentId,
        'rows' => $rows,
        'officeSummaries' => $officeSummaries,
        'totalPaid' => array_sum(array_column($rows, 'amount_paid')),
    ], 'admin');
});

$router->get('/admin/reports/parcel-agent-sales.csv', function ($request) use ($requireAdmin) {
    $requireAdmin();
    $pdo = Database::connection();
    $accountType = $_SESSION['admin_account_type'] ?? '';
    $officeId = (int) ($_SESSION['admin_office_id'] ?? 0) ?: null;
    $isScopedOffice = $officeId && !in_array($accountType, ['admin', 'superadmin'], true);

    $from = (string) $request->input('from', date('Y-m-d'));
    $to = (string) $request->input('to', date('Y-m-d'));
    $agentId = (int) $request->input('agent_id', 0);
    $rows = $agentId ? \App\Services\FrontdeskReport::parcelAgentSalesDetail($pdo, $from, $to, $agentId, $isScopedOffice ? $officeId : 0) : [];

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="parcel-agent-sales.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['#', 'Parcel Code', 'Cno.', 'Sender', 'Receiver', 'From', 'To', 'No. of Items', 'Amount Charged', 'Discount', 'Paid Amount', 'Payment Type', 'Created By', 'Created On']);
    foreach ($rows as $i => $r) {
        fputcsv($out, [
            $i + 1, $r['parcel_code'], $r['waybill_number'] ?: 'None', $r['sender_name'], $r['recipient_name'],
            mb_strtoupper($r['origin_office_name'] ?: $r['origin']), mb_strtoupper($r['destination_office_name'] ?: $r['destination']),
            $r['quantity'], number_format((float) $r['cost'], 2, '.', ''), '0.0',
            number_format((float) $r['amount_paid'], 2, '.', ''), ucfirst($r['payment_method'] ?: ''), $r['agent_name'],
            date('M j, Y, g:i a', strtotime($r['created_at'])),
        ]);
    }
    fclose($out);
    exit;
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

    $pdo->beginTransaction();
    $seller = $pdo->prepare("SELECT office_id,account_type FROM admin_users WHERE id=? AND status='active' FOR UPDATE");
    $seller->execute([$staffId]);
    $account = $seller->fetch();
    $officeId = (int)($account['office_id'] ?? 0);
    $existing = $pdo->prepare('SELECT status,grand_total FROM frontdesk_sales_confirmations WHERE staff_id=? AND sale_date=? FOR UPDATE');
    $existing->execute([$staffId,$saleDate]);
    $previous = $existing->fetch();
    $summary = UserSales::report($pdo, $saleDate, $saleDate, $staffId, 0)['totals'];
    $ticketSales = $summary['tickets'];
    $parcelSales = $summary['parcels'];
    $grandTotal = $summary['sales'];
    $pdo->prepare(
        "INSERT INTO frontdesk_sales_confirmations
         (staff_id, office_id, sale_date, ticket_sales, parcel_sales, grand_total, confirmed_at, status)
         VALUES (:staff_id, :office_id, :sale_date, :ticket_sales, :parcel_sales, :grand_total, NOW(), 'pending_collection')
         ON DUPLICATE KEY UPDATE ticket_sales = IF(status='collected',ticket_sales,VALUES(ticket_sales)),
         parcel_sales = IF(status='collected',parcel_sales,VALUES(parcel_sales)),
         grand_total = IF(status='collected',grand_total,VALUES(grand_total)), confirmed_at = IF(status='collected',confirmed_at,NOW()),
         status = IF(status = 'collected', 'collected', 'pending_collection')"
    )->execute([
        'staff_id' => $staffId, 'office_id' => $officeId, 'sale_date' => $saleDate,
        'ticket_sales' => $ticketSales, 'parcel_sales' => $parcelSales, 'grand_total' => $grandTotal,
    ]);

    if ($officeId && $account['account_type']==='frontdesk' && $grandTotal>0 &&
        (!$previous || ($previous['status']!=='collected' && (float)$previous['grand_total']!=(float)$grandTotal))) {
        Inbox::sales($pdo,$staffId,$staffId,$officeId,$saleDate,$grandTotal,false);
    }
    $pdo->commit();
    header('Location: /admin/reports?tab=daily&confirmed=1&from=' . $saleDate . '&to=' . $saleDate);
    exit;
});

$settleSales = function ($request,$params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->body['_token'] ?? null)) {
        http_response_code(419);
        exit('Session expired.');
    }
    $day = (string)($request->body['sale_date'] ?? '');
    if (!ExpenseLedger::validDay($day)) {
        http_response_code(422);
        exit('Invalid collection date.');
    }
    $db = Database::connection();
    $actor = (int)$_SESSION['admin_id'];
    try {
        if (isset($params['staffId'])) {
            ExpenseLedger::collect($db,$actor,(int)$params['staffId'],$day,(int)($request->body['net_cents'] ?? -1));
        } else {
            ExpenseLedger::review($db,$actor,(int)$params['id'],$day,
                (string)($request->body['decision'] ?? ''),(string)($request->body['note'] ?? ''));
        }
    } catch (DomainException $error) {
        $_SESSION['flash_error'] = $error->getMessage();
    }
    $redirect = (string)($request->body['redirect'] ?? '') ?: '/admin/reports?tab=sales_collection&sale_date='.$day;
    header('Location: '.$redirect,true,303);
    exit;
};
$router->post('/admin/reports/sales/staff/{staffId}/collect',$settleSales);
$router->post('/admin/expenses/{id}/review',$settleSales);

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

    if ($category !== '' && $amount > 0 && ExpenseLedger::validDay($date)) {
        Database::connection()->prepare(
            'INSERT INTO expenses (office_id, category, description, amount, expense_date, recorded_by)
             VALUES (:office_id, :category, :description, :amount, :date, :recorded_by)'
        )->execute([
            'office_id' => $officeId, 'category' => $category, 'description' => $description,
            'amount' => $amount, 'date' => $date, 'recorded_by' => $_SESSION['admin_id'],
        ]);
    }

    if (!ExpenseLedger::validDay($date)) $_SESSION['flash_error'] = 'Choose today or an earlier expense date.';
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
    $ticketMoney = RecordCleanup::TICKETS;
    $rows = $pdo->query(
        "SELECT trips.travel_date AS d, COALESCE(SUM(trip_passengers.amount_paid),0) rev
         FROM $ticketMoney trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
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
    $totalRevenue = (float) $pdo->query("SELECT COALESCE(SUM(amount_paid),0) FROM $ticketMoney sales WHERE payment_status = 'paid'")->fetchColumn();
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
    $ticketMoney = RecordCleanup::TICKETS;
    $offices = $pdo->query(
        "SELECT offices.*,
                (SELECT COUNT(*) FROM staff_members WHERE staff_members.office_id = offices.id) AS staff_count,
                (SELECT COUNT(*) FROM admin_users WHERE admin_users.office_id = offices.id) AS admin_count,
                (SELECT COUNT(*) FROM trip_passengers
                   JOIN trips ON trips.id = trip_passengers.trip_id
                   WHERE trips.office_id = offices.id AND trip_passengers.payment_status != 'failed') AS passengers,
                (SELECT COALESCE(SUM(trip_passengers.amount_paid),0) FROM $ticketMoney trip_passengers
                   JOIN trips ON trips.id = trip_passengers.trip_id
                   WHERE trips.office_id = offices.id AND trip_passengers.payment_status = 'paid') AS collected,
                (SELECT COALESCE(SUM(amount),0) FROM expenses WHERE approval_status = 'approved' AND expenses.office_id = offices.id) AS expenses
         FROM offices
         ORDER BY offices.main_location, offices.name ASC"
    )->fetchAll();

    return View::render('admin/offices/index', [
        'towns' => MainLocations::names($pdo),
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
    $sessionOfficeId = ExpenseLedger::office(Database::connection(),(int)$_SESSION['admin_id'])['id'] ?? null;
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

    $ticketMoney = RecordCleanup::TICKETS;
    $stmt = $pdo->prepare(
        "SELECT COUNT(IF(trip_passengers.is_current,1,NULL)) passengers, COALESCE(SUM(trip_passengers.amount_paid),0) collected
         FROM $ticketMoney trip_passengers JOIN trips ON trips.id = trip_passengers.trip_id
         WHERE trips.office_id = :office_id AND trip_passengers.payment_status != 'failed'"
    );
    $stmt->execute(['office_id' => $officeId]);
    $totals = $stmt->fetch();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM expenses WHERE approval_status = "approved" AND office_id = :office_id');
    $stmt->execute(['office_id' => $officeId]);
    $officeExpenses = (float) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT trips.*, buses.name AS bus_name,
                (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS seats_taken
         FROM trips LEFT JOIN buses ON buses.id = trips.bus_id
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
        'towns' => $role === 'superadmin' ? MainLocations::names($pdo) : [],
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
        // Passenger seats only — the staff seat is implicit everywhere else
        // (generateDefault() adds it on top of this count), so counting it
        // here too would silently inflate every bus by one seat each time
        // its layout is rebuilt from this stored number.
        'total_seats' => count(array_filter($seatLayout['seats'], static fn($s) => !BusLayout::isStaffSeat($s))),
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
        'total_seats' => count(array_filter($seatLayout['seats'], static fn($s) => !BusLayout::isStaffSeat($s))),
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
            + (SELECT COUNT(*) FROM trips WHERE bus_id = :id3 AND travel_date >= CURDATE())'
    );
    $inUse->execute(['id1' => $id, 'id3' => $id]);

    if ((int) $inUse->fetchColumn() > 0) {
        $_SESSION['flash_error'] = 'This bus is used by a route or an upcoming trip — remove it from those first.';
        header('Location: /admin/fleet');
        exit;
    }

    $pdo->prepare('DELETE FROM buses WHERE id = :id')->execute(['id' => $id]);

    header('Location: /admin/fleet');
    exit;
});

// --- Online approvals: manual-Paybill online bookings waiting for a human
// to confirm the money landed, then approve (SMS the ticket) or reject -----

$router->get('/admin/online-approvals', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    \App\Services\OnlineApprovalReminder::sweep($pdo);
    $officeId = $_SESSION['admin_office_id'] ?? null;

    $sql = "SELECT tp.*, t.origin AS trip_origin, t.destination AS trip_destination, t.travel_date, t.departure_time,
                b.name AS bus_name, o.name AS office_name
            FROM trip_passengers tp
            JOIN trips t ON t.id = tp.trip_id
            LEFT JOIN buses b ON b.id = t.bus_id
            LEFT JOIN offices o ON o.id = t.office_id
            WHERE tp.channel = 'online' AND tp.payment_status = 'pending'"
        . ($officeId ? ' AND t.office_id = :office' : '')
        . " ORDER BY tp.created_at ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($officeId ? ['office' => $officeId] : []);

    $groups = [];
    foreach ($stmt->fetchAll() as $row) {
        $groups[$row['group_token']]['passengers'][] = $row;
        $groups[$row['group_token']]['trip'] = $row;
    }

    return View::render('admin/online-approvals/index', [
        'pageTitle' => 'Online Approvals — Ambasa Liner Admin',
        'activeNav' => 'online-approvals',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'groups' => $groups,
    ], 'admin');
});

$router->post('/admin/online-approvals/{token}/approve', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    \App\Services\OnlineApproval::decide(Database::connection(), (int)$_SESSION['admin_id'], $params['token'], true);
    header('Location: ' . ($request->input('redirect') ?: '/admin/online-approvals'));
    exit;
});

$router->post('/admin/online-approvals/{token}/reject', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    \App\Services\OnlineApproval::decide(Database::connection(), (int)$_SESSION['admin_id'], $params['token'], false);
    header('Location: ' . ($request->input('redirect') ?: '/admin/online-approvals'));
    exit;
});

// --- Manifest: assign bus(es) + driver + visibility to a route/date --------
// A route can run with more than one bus on the same date (e.g. an extra
// coach on a busy day) — each assignment here is its own trips row, with its
// own driver (auto-picked from the bus, overridable) and its own visibility
// (online-only / office-only / both, default both).

$router->get('/admin/manifest', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $date = (string) $request->input('date', date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

    $routes = $pdo->query(
        "SELECT routes.*, offices.name AS office_name
         FROM routes JOIN offices ON offices.id = routes.office_id
         WHERE routes.is_active = 1
         ORDER BY routes.origin ASC, routes.destination ASC"
    )->fetchAll();

    $buses = $pdo->query(
        "SELECT buses.*, TRIM(CONCAT(s.first_name,' ',COALESCE(s.last_name,''))) AS driver_name
         FROM buses LEFT JOIN staff_members s ON s.id = buses.driver_staff_id
         ORDER BY buses.name ASC"
    )->fetchAll();

    $drivers = $pdo->query(
        "SELECT * FROM staff_members WHERE profession = 'driver' AND status = 'active' ORDER BY first_name ASC"
    )->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT t.*, b.name AS bus_name, b.plate_number,
                TRIM(CONCAT(s.first_name,' ',COALESCE(s.last_name,''))) AS driver_name
         FROM trips t LEFT JOIN buses b ON b.id = t.bus_id
         LEFT JOIN staff_members s ON s.id = t.driver_staff_id
         WHERE t.travel_date = :date AND t.route_id IS NOT NULL AND t.status != 'cancelled'
         ORDER BY t.route_id, t.departure_time"
    );
    $stmt->execute(['date' => $date]);
    $assignments = [];
    foreach ($stmt->fetchAll() as $row) {
        $assignments[(int) $row['route_id']][] = $row;
    }

    return View::render('admin/manifest/index', [
        'pageTitle' => 'Manifest — Ambasa Liner Admin',
        'activeNav' => 'manifest',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'date' => $date,
        'routes' => $routes,
        'buses' => $buses,
        'drivers' => $drivers,
        'assignments' => $assignments,
    ], 'admin');
});

$router->post('/admin/manifest/assign', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $routeId = (int) $request->input('route_id');
    $busId = (int) $request->input('bus_id');
    $date = (string) $request->input('date');
    $visibility = (string) $request->input('visibility', 'both');
    if (!in_array($visibility, ['both', 'online', 'office'], true)) $visibility = 'both';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        header('Location: /admin/manifest');
        exit;
    }

    $route = $pdo->prepare('SELECT * FROM routes WHERE id = :id AND is_active = 1');
    $route->execute(['id' => $routeId]);
    $route = $route->fetch();
    $bus = $pdo->prepare('SELECT * FROM buses WHERE id = :id');
    $bus->execute(['id' => $busId]);
    $bus = $bus->fetch();
    if (!$route || !$bus) {
        $_SESSION['flash_error'] = 'Pick a valid route and bus.';
        header('Location: /admin/manifest?date=' . urlencode($date));
        exit;
    }

    // Same bus already assigned to this route on this date — don't duplicate it.
    $dup = $pdo->prepare('SELECT 1 FROM trips WHERE route_id = :route AND bus_id = :bus AND travel_date = :date');
    $dup->execute(['route' => $routeId, 'bus' => $busId, 'date' => $date]);
    if ($dup->fetchColumn()) {
        $_SESSION['flash_error'] = 'That bus is already assigned to this route on this date.';
        header('Location: /admin/manifest?date=' . urlencode($date));
        exit;
    }

    // A bus's own saved driver/crew is its usual default elsewhere in the app,
    // but is never auto-applied here — a driver or conductor is assigned to a
    // trip only when picked explicitly, never inherited just from the bus.
    $driverId = $request->input('driver_staff_id');
    $driverId = $driverId !== '' && $driverId !== null ? (int) $driverId : null;
    $conductorId = $request->input('conductor_staff_id');
    $conductorId = $conductorId !== '' && $conductorId !== null ? (int) $conductorId : null;

    // The day's default (no-vehicle) trip for this route may already exist — put the
    // bus on that one instead of inserting a duplicate trip for the same route/date.
    $existing = $pdo->prepare('SELECT id FROM trips WHERE route_id = :route AND travel_date = :date AND bus_id IS NULL LIMIT 1');
    $existing->execute(['route' => $routeId, 'date' => $date]);
    $existingId = $existing->fetchColumn();

    if ($existingId) {
        $pdo->prepare(
            'UPDATE trips SET bus_id = :bus, driver_staff_id = :driver, conductor_staff_id = :conductor, visibility = :visibility WHERE id = :id'
        )->execute(['bus' => $busId, 'driver' => $driverId, 'conductor' => $conductorId, 'visibility' => $visibility, 'id' => $existingId]);
    } else {
        $pdo->prepare(
            'INSERT INTO trips (bus_id, driver_staff_id, conductor_staff_id, office_id, arrival_office_id, route_id, origin, destination,
                travel_date, departure_time, price, status, visibility)
             VALUES (:bus, :driver, :conductor, :office, :arrival, :route, :origin, :destination, :date, :time, :price, "scheduled", :visibility)'
        )->execute([
            'bus' => $busId, 'driver' => $driverId, 'conductor' => $conductorId, 'office' => $route['office_id'], 'arrival' => $route['arrival_office_id'],
            'route' => $routeId, 'origin' => $route['origin'], 'destination' => $route['destination'],
            'date' => $date, 'time' => $route['departure_time'], 'price' => $route['price'], 'visibility' => $visibility,
        ]);
    }

    header('Location: /admin/manifest?date=' . urlencode($date));
    exit;
});

// Lets frontdesk (their own office only) or superadmin (any office) assign a
// bus/driver/conductor to that office's route+date directly from the
// Passenger Manifest page, instead of only from the superadmin-only
// /admin/manifest screen — each office has exactly one active outbound
// route, so the route is resolved from the office, not picked explicitly.
$router->post('/admin/manifest/assign-vehicle', function ($request) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $accountType = $_SESSION['admin_account_type'] ?? '';
    $isFrontdesk = in_array($accountType, ['frontdesk', 'conductor'], true);
    $officeId = $isFrontdesk
        ? (int) ($_SESSION['admin_office_id'] ?? 0)
        : (int) $request->input('office_id', (string) ($_SESSION['admin_office_id'] ?? 0));
    $date = (string) $request->input('date');
    $busId = (int) $request->input('bus_id');
    $driverId = $request->input('driver_staff_id');
    $driverId = $driverId !== '' && $driverId !== null ? (int) $driverId : null;
    $conductorId = $request->input('conductor_staff_id');
    $conductorId = $conductorId !== '' && $conductorId !== null ? (int) $conductorId : null;
    $back = $request->input('return') ?: '/admin/reports/manifest-trips?date=' . urlencode($date) . '&office_id=' . $officeId;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$officeId || !$busId) {
        $_SESSION['flash_error'] = 'Pick a date, office and vehicle.';
        header('Location: ' . $back);
        exit;
    }

    $route = $pdo->prepare('SELECT * FROM routes WHERE office_id = :office AND is_active = 1 LIMIT 1');
    $route->execute(['office' => $officeId]);
    $route = $route->fetch();
    $bus = $pdo->prepare('SELECT * FROM buses WHERE id = :id');
    $bus->execute(['id' => $busId]);
    $bus = $bus->fetch();
    if (!$route || !$bus) {
        $_SESSION['flash_error'] = 'No active route for this office, or invalid vehicle.';
        header('Location: ' . $back);
        exit;
    }
    // A bus's own saved driver/crew is never auto-applied here — a driver or
    // conductor is assigned to a trip only when picked explicitly in this
    // form, never inherited just from picking the bus.

    // A bus's saved driver/crew can point at a staff record that was since
    // removed (buses.driver_staff_id/crew_staff_id carry no FK of their own,
    // so that's gone unnoticed) — trips.driver_staff_id/conductor_staff_id
    // do enforce one, so silently drop any id that no longer exists instead
    // of hard-failing the whole assignment over stale bus data.
    $validStaff = array_map('intval', $pdo->query('SELECT id FROM staff_members')->fetchAll(PDO::FETCH_COLUMN));
    if ($driverId && !in_array($driverId, $validStaff, true)) $driverId = null;
    if ($conductorId && !in_array($conductorId, $validStaff, true)) $conductorId = null;

    // One trip per route per day — so this same endpoint both assigns a
    // vehicle the first time (no trip yet, or a bus-less default trip) and
    // reassigns it later (a trip already has some other bus/driver/conductor
    // on it): either way, that one trip just gets its vehicle fields updated.
    $existing = $pdo->prepare('SELECT id FROM trips WHERE route_id = :route AND travel_date = :date ORDER BY bus_id IS NULL DESC LIMIT 1');
    $existing->execute(['route' => $route['id'], 'date' => $date]);
    $existingId = $existing->fetchColumn();

    if ($existingId) {
        $pdo->prepare(
            'UPDATE trips SET bus_id = :bus, driver_staff_id = :driver, conductor_staff_id = :conductor WHERE id = :id'
        )->execute(['bus' => $busId, 'driver' => $driverId, 'conductor' => $conductorId, 'id' => $existingId]);
    } else {
        $pdo->prepare(
            'INSERT INTO trips (bus_id, driver_staff_id, conductor_staff_id, office_id, arrival_office_id, route_id, origin, destination,
                travel_date, departure_time, price, status, visibility)
             VALUES (:bus, :driver, :conductor, :office, :arrival, :route, :origin, :destination, :date, :time, :price, "scheduled", "both")'
        )->execute([
            'bus' => $busId, 'driver' => $driverId, 'conductor' => $conductorId, 'office' => $route['office_id'], 'arrival' => $route['arrival_office_id'],
            'route' => $route['id'], 'origin' => $route['origin'], 'destination' => $route['destination'],
            'date' => $date, 'time' => $route['departure_time'], 'price' => $route['price'],
        ]);
    }

    header('Location: ' . $back);
    exit;
});

// Per-trip assign, scoped to a trip the caller already has open (the
// Passenger Manifest page) instead of resolved by office+date like
// assign-vehicle above. A blank field here means "leave that role as it
// is" — so a conductor can be set alone, without re-picking the fleet or
// driver — never "clear it"; clearing is Unassign below.
$router->post('/admin/manifest/trip/{id}/assign', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $tripId = (int) $params['id'];
    $back = $request->input('return') ?: '/admin/reports/manifest/' . $tripId;

    $trip = $pdo->prepare('SELECT * FROM trips WHERE id = :id');
    $trip->execute(['id' => $tripId]);
    $trip = $trip->fetch();
    if (!$trip) {
        http_response_code(404);
        exit('Trip not found.');
    }

    $busRaw = (string) $request->input('bus_id', '');
    $driverRaw = (string) $request->input('driver_staff_id', '');
    $conductorRaw = (string) $request->input('conductor_staff_id', '');

    if ($busRaw === '' && $driverRaw === '' && $conductorRaw === '') {
        $_SESSION['flash_error'] = 'Pick at least a fleet, driver or conductor to assign.';
        header('Location: ' . $back);
        exit;
    }

    $busId = $busRaw !== '' ? (int) $busRaw : $trip['bus_id'];
    $driverId = $driverRaw !== '' ? (int) $driverRaw : $trip['driver_staff_id'];
    $conductorId = $conductorRaw !== '' ? (int) $conductorRaw : $trip['conductor_staff_id'];

    if ($busId) {
        $busExists = $pdo->prepare('SELECT 1 FROM buses WHERE id = :id');
        $busExists->execute(['id' => $busId]);
        if (!$busExists->fetchColumn()) {
            $_SESSION['flash_error'] = 'Invalid vehicle.';
            header('Location: ' . $back);
            exit;
        }
    }
    $validStaff = array_map('intval', $pdo->query('SELECT id FROM staff_members')->fetchAll(PDO::FETCH_COLUMN));
    if ($driverId && !in_array((int) $driverId, $validStaff, true)) $driverId = null;
    if ($conductorId && !in_array((int) $conductorId, $validStaff, true)) $conductorId = null;

    $pdo->prepare('UPDATE trips SET bus_id = :bus, driver_staff_id = :driver, conductor_staff_id = :conductor WHERE id = :id')
        ->execute(['bus' => $busId ?: null, 'driver' => $driverId ?: null, 'conductor' => $conductorId ?: null, 'id' => $tripId]);

    header('Location: ' . $back);
    exit;
});

// Clears fleet, driver and conductor off a trip in one go — the "never
// assigned until someone does it by hand" reset, for when the wrong
// vehicle/crew was picked or a trip needs to go back to unassigned.
$router->post('/admin/manifest/trip/{id}/unassign', function ($request, $params) use ($requireAdmin) {
    $requireAdmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $tripId = (int) $params['id'];
    $back = $request->input('return') ?: '/admin/reports/manifest/' . $tripId;

    $pdo->prepare('UPDATE trips SET bus_id = NULL, driver_staff_id = NULL, conductor_staff_id = NULL WHERE id = :id')
        ->execute(['id' => $tripId]);

    header('Location: ' . $back);
    exit;
});

$router->post('/admin/manifest/trip/{id}/visibility', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $visibility = (string) $request->input('visibility', 'both');
    if (!in_array($visibility, ['both', 'online', 'office'], true)) $visibility = 'both';

    $pdo = Database::connection();
    $pdo->prepare('UPDATE trips SET visibility = :v WHERE id = :id')
        ->execute(['v' => $visibility, 'id' => (int) $params['id']]);

    header('Location: ' . ($request->input('return') ?: '/admin/manifest'));
    exit;
});

// --- Route phone numbers: shown to an online customer after payment, as a
// tap-to-call link for the office handling their route (superadmin only) ---

$router->get('/admin/route-phones', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    $routes = $pdo->query(
        "SELECT routes.*, offices.name AS office_name
         FROM routes JOIN offices ON offices.id = routes.office_id
         WHERE routes.is_active = 1
         ORDER BY routes.origin ASC, routes.destination ASC"
    )->fetchAll();

    $stmt = $pdo->query('SELECT * FROM route_phones ORDER BY id ASC');
    $phones = [];
    foreach ($stmt->fetchAll() as $row) {
        $phones[(int) $row['route_id']][] = $row;
    }

    return View::render('admin/route-phones/index', [
        'pageTitle' => 'Frontdesk Phone Numbers — Ambasa Liner Admin',
        'activeNav' => 'route-phones',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'routes' => $routes,
        'phones' => $phones,
        'paybill' => setting('online_paybill', ''),
        'paybillAccount' => setting('online_paybill_account', ''),
    ], 'admin');
});

$router->post('/admin/route-phones/payment-settings', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    set_setting('online_paybill', trim((string) $request->input('paybill')));
    set_setting('online_paybill_account', trim((string) $request->input('account')));

    header('Location: /admin/route-phones');
    exit;
});

$router->post('/admin/route-phones', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $routeId = (int) $request->input('route_id');
    $phone = trim((string) $request->input('phone'));
    $label = trim((string) $request->input('label')) ?: null;

    if ($routeId && $phone !== '') {
        Database::connection()->prepare(
            'INSERT INTO route_phones (route_id, phone, label) VALUES (:route, :phone, :label)'
        )->execute(['route' => $routeId, 'phone' => $phone, 'label' => $label]);
    }

    header('Location: /admin/route-phones');
    exit;
});

$router->post('/admin/route-phones/{id}/delete', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    Database::connection()->prepare('DELETE FROM route_phones WHERE id = :id')->execute(['id' => (int) $params['id']]);

    header('Location: /admin/route-phones');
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
         FROM routes JOIN offices ON offices.id = routes.office_id LEFT JOIN buses ON buses.id = routes.bus_id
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
                COALESCE(offices.name, pickup_points.name, route_stops.stop_name) AS stop_display_name
         FROM route_stops
         LEFT JOIN offices ON offices.id = route_stops.office_id
         LEFT JOIN pickup_points ON pickup_points.id = route_stops.pickup_point_id
         ORDER BY route_stops.route_id ASC, route_stops.stop_order ASC"
    )->fetchAll();
    $stopsByRoute = [];
    foreach ($stopRows as $stop) {
        $stopsByRoute[$stop['route_id']][] = $stop;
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
        'schedules' => PointFares::schedules($pdo),
        'errors' => [],
    ], 'admin');
});

$router->post('/admin/main-locations', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired.');
    }
    try {
        MainLocations::create(Database::connection(), (string)$request->input('name'));
        $_SESSION['flash_success'] = 'Main location added. It is now available when creating or editing an office.';
    } catch (DomainException $error) {
        $_SESSION['flash_error'] = $error->getMessage();
    }
    header('Location: /admin/offices', true, 303);
    exit;
});

$router->post('/admin/offices', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $location = trim((string) $request->input('location')) ?: null;
    $town = MainLocations::selected(Database::connection(), $request->input('main_location'));
    if ($town === '') {
        $_SESSION['flash_error'] = 'Choose a saved main location.';
        header('Location: /admin/offices');
        exit;
    }
    $isMajor = $request->input('is_major') ? 1 : 0;

    if ($name !== '') {
        Database::connection()->prepare('INSERT INTO offices (name, main_location, location, is_major) VALUES (:name, :town, :location, :is_major)')
            ->execute(['name' => $name, 'town' => $town, 'location' => $location, 'is_major' => $isMajor]);
    }

    header('Location: /admin/offices');
    exit;
});

$router->post('/admin/routes', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $officeId = (int) $request->input('office_id');
    $arrivalOfficeId = (int) $request->input('arrival_office_id', 0) ?: null;
    $busId = (int) $request->input('bus_id', 0) ?: null;
    $departureTime = trim((string) $request->input('departure_time'));
    $price = (float) $request->input('price');

    $pdo = Database::connection();
    $pdo->beginTransaction();
    try {
        [$origin,$destination] = RouteStops::endpoints($pdo, $officeId, (int)$arrivalOfficeId);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $departureTime) || $price <= 0) {
            throw new DomainException('Set a departure time and positive direct fare.');
        }
        $pdo->prepare(
            'INSERT INTO routes (office_id, arrival_office_id, bus_id, origin, destination, departure_time, price, is_active)
             VALUES (:office_id, :arrival_office_id, :bus_id, :origin, :destination, :departure_time, :price, 1)'
        )->execute([
            'office_id' => $officeId, 'arrival_office_id' => $arrivalOfficeId, 'bus_id' => $busId,
            'origin' => $origin, 'destination' => $destination,
            'departure_time' => $departureTime, 'price' => $price,
        ]);

        $newRouteId = (int) $pdo->lastInsertId();
        RouteStops::replace($pdo, $newRouteId, (array) $request->input('stop_office_id', []), (array) $request->input('stop_price', []), (array) $request->input('stop_onward', []));
        PointFares::sync($pdo, $newRouteId, $officeId, (int)$arrivalOfficeId);
        require_once BASE_PATH . '/database/generate_trips.php';
        $created = $pdo->prepare('SELECT * FROM routes WHERE id=?');
        $created->execute([$newRouteId]);
        $route = $created->fetch();
        for ($day=0; $day<3; $day++) {
            create_trip_for_route_date($pdo,$route,date('Y-m-d',strtotime("+$day days")));
        }
        $pdo->commit();
        $_SESSION['flash_success'] = 'Route saved.';
    } catch (Throwable $error) {
        $pdo->rollBack();
        if (!$error instanceof DomainException) throw $error;
        $_SESSION['flash_error'] = $error->getMessage();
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

    $pdo = Database::connection();
    $route = $pdo->prepare('SELECT * FROM routes WHERE id=? AND is_active=0');
    $route->execute([(int)$params['id']]);
    if ($paused = $route->fetch()) {
        try {
            RouteStops::endpoints($pdo,(int)$paused['office_id'],(int)$paused['arrival_office_id']);
        } catch (DomainException $error) {
            $_SESSION['flash_error'] = $error->getMessage();
            header('Location: /admin/routes');
            exit;
        }
    }
    $pdo->prepare('UPDATE routes SET is_active = NOT is_active WHERE id = :id')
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

$router->post('/admin/routes/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $officeId = (int) $request->input('office_id');
    $arrivalOfficeId = (int) $request->input('arrival_office_id', 0) ?: null;
    $busId = (int) $request->input('bus_id', 0) ?: null;
    $departureTime = trim((string) $request->input('departure_time'));
    $price = (float) $request->input('price');
    $routeId = (int) $params['id'];

    $pdo = Database::connection();
    $pdo->beginTransaction();
    try {
        [$origin,$destination] = RouteStops::endpoints($pdo, $officeId, (int)$arrivalOfficeId);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $departureTime) || $price <= 0) {
            throw new DomainException('Set a departure time and positive direct fare.');
        }
        $pdo->prepare(
            'UPDATE routes SET office_id = :office_id, arrival_office_id = :arrival_office_id, bus_id = :bus_id,
                origin = :origin, destination = :destination, departure_time = :departure_time, price = :price
             WHERE id = :id'
        )->execute([
            'office_id' => $officeId, 'arrival_office_id' => $arrivalOfficeId, 'bus_id' => $busId,
            'origin' => $origin, 'destination' => $destination, 'departure_time' => $departureTime,
            'price' => $price, 'id' => $routeId,
        ]);

        RouteStops::replace($pdo, $routeId, (array) $request->input('stop_office_id', []), (array) $request->input('stop_price', []), (array) $request->input('stop_onward', []));
        PointFares::sync($pdo, $routeId, $officeId, (int)$arrivalOfficeId);
        $pdo->commit();
        $_SESSION['flash_success'] = 'Route saved.';
    } catch (Throwable $error) {
        $pdo->rollBack();
        if (!$error instanceof DomainException) throw $error;
        $_SESSION['flash_error'] = $error->getMessage();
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

$removeOffices = function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();
    if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
        http_response_code(419);
        exit('Session expired.');
    }
    $ids = isset($params['id']) ? [$params['id']] : (array)($request->body['office_ids'] ?? []);
    [$count,$kept] = OfficeRemoval::remove(Database::connection(),$ids);
    $_SESSION['flash_success'] = "Offices deleted: $count.";
    if ($kept) $_SESSION['flash_error'] = 'These offices are still in use and were kept: ' . implode(', ', $kept);
    header('Location: /admin/offices', true, 303);
    exit;
};
$router->post('/admin/offices/bulk-delete', $removeOffices);
$router->post('/admin/offices/{id}/delete', $removeOffices);

$router->post('/admin/offices/{id}', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $location = trim((string) $request->input('location')) ?: null;
    $town = MainLocations::selected(Database::connection(), $request->input('main_location'));
    if ($town === '') {
        $_SESSION['flash_error'] = 'Choose a saved main location.';
        header('Location: /admin/offices');
        exit;
    }
    $isMajor = $request->input('is_major') ? 1 : 0;

    if ($name !== '') {
        $pdo = Database::connection();
        $id = (int)$params['id'];
        $linked = $pdo->prepare($isMajor
            ? 'SELECT 1 FROM route_stops s LEFT JOIN pickup_points p ON p.id=s.pickup_point_id
               JOIN offices o ON o.id=? WHERE s.office_id=o.id OR p.name=o.name LIMIT 1'
            : 'SELECT 1 FROM routes WHERE office_id=? OR arrival_office_id=?
               UNION ALL SELECT 1 FROM point_fares WHERE first_office_id=? OR second_office_id=? LIMIT 1');
        $linked->execute($isMajor ? [$id] : [$id,$id,$id,$id]);
        if ($linked->fetchColumn()) {
            $_SESSION['flash_error'] = 'Remove this office from its routes and stop fares before changing its type.';
            header('Location: /admin/offices/'.$id);
            exit;
        }
        $pdo->prepare('UPDATE offices SET name = :name, main_location = :town, location = :location, is_major = :is_major WHERE id = :id')
            ->execute(['name' => $name, 'town' => $town, 'location' => $location, 'is_major' => $isMajor, 'id' => (int) $params['id']]);
    }

    header('Location: /admin/offices/' . (int) $params['id']);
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
        $type = $row['role']==='superadmin' ? 'superadmin' : ($row['account_type'] ?? ($row['has_pin']?'frontdesk':'admin'));
        $tiers[$type][] = $row;
    }

    return $tiers;
};

$router->get('/admin/users', function ($request) use ($requireSuperadmin, $allPermissions, $fetchAdminTiers) {
    $requireSuperadmin();

    $tiers = $fetchAdminTiers(Database::connection(), $allPermissions);

    $type = $request->input('type', '');
    $type = in_array($type, ['frontdesk', 'manager', 'admin', 'superadmin', 'conductor'], true) ? $type : null;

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

    $tierLabels = ['conductor'=>'Conductors', 'frontdesk' => 'Frontdesk', 'manager' => 'Managers', 'admin' => 'Admins', 'superadmin' => 'Superadmin'];
    $type = $request->input('type', '');
    $type = in_array($type, ['frontdesk', 'manager', 'admin', 'superadmin', 'conductor'], true) ? $type : null;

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

$router->get('/admin/preview', function ($request) use ($requireAdminTier) {
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true)) {
        // Already inside a live staff account — opened from a previous
        // preview, or reached again via the browser's back button — so send
        // them back to their own dashboard instead of a hard "unavailable"
        // wall of text that looks like being thrown out of the app.
        header('Location: /admin/dashboard');
        exit;
    }
    $requireAdminTier();
    $role = $request->input('role', 'frontdesk');
    if (!is_string($role) || !isset(DashboardPreview::roles($_SESSION)[$role])) {
        http_response_code(403);
        exit('This dashboard is unavailable to your account.');
    }
    // Remembered for the duration of this demo preview so that clicking a
    // real nav link elsewhere in the app still renders under the frontdesk/
    // conductor layout instead of falling back to the admin "modern" one.
    $_SESSION['demo_preview_role'] = $role;

    $pdo = Database::connection();
    return DashboardPreview::render($role, DashboardPreview::accounts($pdo, $_SESSION, $role), $pdo);
});

// Superadmin/admin/manager's own "Passenger Manifest" page — the exact same
// Daily Schedule + per-trip manifest flow as frontdesk, reusing its views
// and FrontdeskReport::manifestTrips() unchanged, except every office (not
// just one desk's own) is offered in the office dropdown. Also doubles as
// the page the sample frontdesk dashboard's "Passenger Manifest" link opens
// while just browsing it, before a real account has been picked. Only
// reachable when NOT already a real frontdesk/conductor session — those get
// the real route from frontdesk.php, registered first and so matched before
// this one ever would be.
$router->get('/admin/reports/manifest-trips', function ($request) use ($requirePermission) {
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true)) {
        header('Location: /admin/dashboard');
        exit;
    }
    $requirePermission('reports');

    $db = Database::connection();
    $offices = $db->query(
        'SELECT DISTINCT o.id, o.name FROM trips t JOIN offices o ON o.id = t.office_id ORDER BY o.name'
    )->fetchAll();
    $officeId = (int) $request->input('office_id', 0);
    $date = (string) $request->input('date', '');
    $trips = $date && $officeId ? \App\Services\FrontdeskReport::manifestTrips($db, $officeId, $date) : [];
    $buses = $db->query('SELECT id, name, plate_number FROM buses ORDER BY name')->fetchAll();
    $driverStaff = $db->query("SELECT id, first_name, last_name FROM staff_members WHERE profession = 'driver' AND status = 'active' ORDER BY first_name")->fetchAll();
    $crewStaff = $db->query("SELECT id, first_name, last_name FROM staff_members WHERE status = 'active' ORDER BY first_name")->fetchAll();
    return View::render('frontdesk/manifest-trips', compact('date', 'trips', 'offices', 'officeId', 'buses', 'driverStaff', 'crewStaff') + [
        'pageTitle' => 'Passenger Manifest — Ambasa Liner Admin', 'activeNav' => 'manifest-trips',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Passenger Manifest', 'url' => null]],
    ], 'admin');
});

// Resolves the Passenger Manifest search form (route + date) to a trip id
// and redirects to its manifest — the admin-tier counterpart of frontdesk's
// own "/admin/reports/manifest/find" handler in frontdesk.php, which only
// fires for real frontdesk/conductor sessions. Without this, an admin's
// search fell through to the {id} route below with "find" read as the id,
// 404ing as "Trip not found." Registered before {id} for the same reason
// compare is below.
$router->get('/admin/reports/manifest/find', function ($request) use ($requirePermission) {
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true)) {
        header('Location: /admin/dashboard');
        exit;
    }
    $requirePermission('reports');

    $db = Database::connection();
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
});

// Compares two travel-date ranges: total bookings/revenue, the best-selling
// office and the best-selling day within each range, so an admin can judge
// e.g. "last week" against "this week" from the Merge Manifest button.
$router->get('/admin/reports/manifest/compare', function ($request) use ($requirePermission) {
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true)) {
        header('Location: /admin/dashboard');
        exit;
    }
    $requirePermission('reports');

    $db = Database::connection();
    $today = date('Y-m-d');
    $aFrom = (string) $request->input('a_from', $today);
    $aTo = (string) $request->input('a_to', $today);
    $bFrom = (string) $request->input('b_from', $today);
    $bTo = (string) $request->input('b_to', $today);

    $rangeStats = function (string $from, string $to) use ($db) {
        $byOffice = $db->prepare(
            "SELECT o.id, o.name AS office_name, COUNT(tp.id) AS bookings, COALESCE(SUM(tp.amount_paid),0) AS revenue
             FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id
             JOIN offices o ON o.id = t.office_id
             WHERE tp.payment_status != 'failed' AND t.travel_date BETWEEN :from AND :to
             GROUP BY o.id, o.name ORDER BY revenue DESC"
        );
        $byOffice->execute(['from' => $from, 'to' => $to]);
        $byOffice = $byOffice->fetchAll();

        $byDay = $db->prepare(
            "SELECT t.travel_date, COUNT(tp.id) AS bookings, COALESCE(SUM(tp.amount_paid),0) AS revenue
             FROM trip_passengers tp
             JOIN trips t ON t.id = tp.trip_id
             WHERE tp.payment_status != 'failed' AND t.travel_date BETWEEN :from AND :to
             GROUP BY t.travel_date ORDER BY revenue DESC"
        );
        $byDay->execute(['from' => $from, 'to' => $to]);
        $byDay = $byDay->fetchAll();

        return [
            'from' => $from, 'to' => $to,
            'bookings' => (int) array_sum(array_column($byOffice, 'bookings')),
            'revenue' => (float) array_sum(array_column($byOffice, 'revenue')),
            'by_office' => $byOffice,
            'by_day' => $byDay,
            'best_office' => $byOffice[0] ?? null,
            'best_day' => $byDay[0] ?? null,
        ];
    };

    $rangeA = $rangeStats($aFrom, $aTo);
    $rangeB = $rangeStats($bFrom, $bTo);

    return View::render('admin/bookings/manifest-compare', [
        'rangeA' => $rangeA, 'rangeB' => $rangeB,
        'pageTitle' => 'Compare Manifests — Ambasa Liner Admin', 'activeNav' => 'manifest-trips',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Daily Schedule', 'url' => '/admin/reports/manifest-trips'], ['label' => 'Compare manifests', 'url' => null]],
    ], 'admin');
});

// The per-trip manifest view itself, reused unchanged from frontdesk's own
// route (same merge-manifest support, same travel-list-search view) — same
// gating pattern as manifest-trips above.
$router->get('/admin/reports/manifest/{id}', function ($request, $params) use ($requirePermission) {
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true)) {
        header('Location: /admin/dashboard');
        exit;
    }
    $requirePermission('reports');

    $db = Database::connection();
    $tripId = (int) $params['id'];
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
    return View::render('admin/bookings/travel-list-search', [
        'q' => '', 'rows' => $rows, 'trip' => $trip, 'mode' => 'trip', 'from' => $trip['travel_date'], 'to' => $trip['travel_date'],
        'tripSummary' => $tripSummary, 'destinationBreakdown' => [],
        'backUrl' => '/admin/reports/manifest-trips?date=' . urlencode($trip['travel_date']) . '&office_id=' . (int) $trip['office_id'],
        'backLabel' => 'Back to Daily Schedule', 'showCsv' => false, 'readOnlyActions' => true, 'showAmt' => $showAmt,
        'isPassengerManifest' => true, 'routes' => $routes, 'merged' => $merge,
        'buses' => $buses, 'driverStaff' => $driverStaff, 'crewStaff' => $crewStaff,
        'pageTitle' => 'Passenger Manifest — Ambasa Liner Admin', 'activeNav' => 'manifest-trips',
        'crumbs' => [['label' => 'Home', 'url' => '/admin/dashboard'], ['label' => 'Daily Schedule', 'url' => '/admin/reports/manifest-trips'], ['label' => 'Passenger manifest', 'url' => null]],
    ], 'admin');
});


$accountTypes = ['frontdesk', 'conductor', ...ManagementAccount::TYPES];
$accountForm = static function (string $type, array $old = [], array $errors = []) {
    $data = compact('old', 'errors') + [
        'pageTitle' => 'Add '.ucfirst($type), 'activeNav' => 'users-'.$type,
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
    ];
    if (in_array($type, ['frontdesk', 'conductor'], true)) {
        $db = Database::connection();
        $data['offices'] = $db->query('SELECT * FROM offices ORDER BY name')->fetchAll();
        $data['towns'] = MainLocations::names($db);
        if ($type === 'conductor') {
            $data['buses'] = $db->query('SELECT id, name, plate_number FROM buses ORDER BY name')->fetchAll();
        }
    }
    return View::render('admin/users/create-'.$type, $data, 'admin');
};

$router->get('/admin/users/create', function ($request) use ($requireSuperadmin, $accountTypes) {
    $requireSuperadmin();
    $type = $request->input('type');
    if (in_array($type, $accountTypes, true)) {
        header('Location: /admin/users/create/'.$type);
        exit;
    }
    return View::render('admin/users/choose', ['pageTitle'=>'Choose account type','activeNav'=>'users',
        'adminName'=>$_SESSION['admin_name'] ?? 'Admin'], 'admin');
});

$router->get('/admin/users/create/{type}', function ($request, $params) use ($requireSuperadmin, $accountTypes, $accountForm) {
    $requireSuperadmin();
    $type = $params['type'];
    if (!in_array($type, $accountTypes, true)) {
        http_response_code(404);
        exit('Unknown account type.');
    }
    $staffId = (int)$request->input('staff_id');
    if (!$staffId) {
        // Conductors are a profession, not a standalone account: there is one
        // place to add the person (Staff → Add Person), and the login is
        // created from their staff record afterwards. No from-scratch form.
        if ($type === 'conductor') {
            header('Location: /admin/staff/create');
            exit;
        }
        return $accountForm($type);
    }

    $query = Database::connection()->prepare('SELECT * FROM staff_members WHERE id=? AND admin_user_id IS NULL');
    $query->execute([$staffId]);
    $staff = $query->fetch();
    if (!$staff) {
        http_response_code(409);
        exit('Staff record unavailable or already linked.');
    }
    return $accountForm($type, [
        'staff_id'=>$staffId, 'office_id'=>$staff['office_id'], 'id_number'=>$staff['id_number'],
        'phone'=>$staff['phone'], 'name'=>implode(' ', array_filter([$staff['first_name'],$staff['middle_name'],$staff['last_name']])),
    ]);
});

$router->post('/admin/users/create/{type}', function ($request, $params) use ($requireSuperadmin, $accountTypes, $accountForm) {
    $requireSuperadmin();
    if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }
    $type = $params['type'];
    if (!in_array($type, $accountTypes, true)) {
        http_response_code(422);
        exit('Choose an account type.');
    }

    $db = Database::connection();
    $input = $request->body;
    $documents = [];
    try {
        if (in_array($type, ManagementAccount::TYPES, true)) {
            $documents = AccountDocuments::save($input, $_FILES);
            $sent = ManagementAccount::create($db, $type, $documents + $input, [Sms::class,'send']);
        } else {
            $name = trim($input['name'] ?? '');
            $phone = Sms::normalizePhone($input['phone'] ?? '');
            if ($name === '' || mb_strlen($name) > 100) throw new DomainException('Enter a full name up to 100 characters.');
            if (!preg_match('/^254[17][0-9]{8}$/D', $phone)) throw new DomainException('Enter a valid Kenyan mobile number for the PIN.');
            if ($type === 'conductor' && empty($input['staff_id'])) {
                throw new DomainException('Add the conductor as staff first (Staff → Add Person), then create their login from the staff record.');
            }
            $office = (int)($input['office_id'] ?? 0) ?: null;
            $newOffice = trim($input['new_office_name'] ?? '');
            $town = MainLocations::selected($db, $input['main_location'] ?? '');
            if ($newOffice !== '' && $town === '') throw new DomainException('Choose a saved main location for the new office.');

            $documents = AccountDocuments::save($input, $_FILES);
            $db->beginTransaction();
            if ($newOffice !== '') {
                $db->prepare('INSERT INTO offices (name,main_location) VALUES (?,?)')->execute([$newOffice,$town]);
                $office = (int)$db->lastInsertId();
            }
            $pin = (string)random_int(100000,999999);
            $permissions = $type === 'frontdesk' && ($input['can_mark_departed'] ?? '') === '1' ? 'mark_departed' : '';
            $db->prepare("INSERT INTO admin_users
                (name,phone,id_number,id_document_path,passport_path,password_hash,pin_hash,
                 must_change_password,role,account_type,office_id,permissions)
                VALUES (?,?,?,?,?,?,?,1,'admin',?,?,?)")->execute([
                    $name,$phone,$documents['id_number'],$documents['id_document_path'],$documents['passport_path'],
                    password_hash(bin2hex(random_bytes(16)),PASSWORD_BCRYPT),password_hash($pin,PASSWORD_BCRYPT),
                    $type,$office,$permissions,
                ]);
            $login = (int)$db->lastInsertId();
            $staffId = (int)($input['staff_id'] ?? 0);
            if ($staffId) {
                $link = $db->prepare('UPDATE staff_members SET admin_user_id=? WHERE id=? AND admin_user_id IS NULL');
                $link->execute([$login,$staffId]);
                if (!$link->rowCount()) throw new DomainException('Staff record unavailable or already linked.');
            }
            if ($type === 'conductor' && !empty($input['bus_id'])) {
                $db->prepare('UPDATE buses SET crew_staff_id=? WHERE id=?')->execute([$staffId,(int)$input['bus_id']]);
            }
            $db->commit();
            $sent = Sms::send($phone, StaffLogin::pinMessage($name, $pin));
        }
    } catch (DomainException|PDOException $error) {
        if ($db->inTransaction()) $db->rollBack();
        AccountDocuments::discard($documents);
        if ($error instanceof PDOException) throw $error;
        return $accountForm($type, $input, [$error->getMessage()]);
    }
    if ($sent) $_SESSION['flash_success']='Account created. The SMS provider accepted the sign-in message.';
    else $_SESSION['flash_error']='Account created, but the SMS failed. Check the phone number and use Message login to retry.';
    header('Location: /admin/users?type='.$type,true,303);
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

    $type = $admin['role']==='superadmin' ? 'superadmin' : ($admin['account_type'] ?? ($admin['pin_hash']?'frontdesk':'admin'));
    $pin = in_array($type,['frontdesk','conductor'],true);
    $temp = $pin ? (string)random_int(100000,999999) : bin2hex(random_bytes(9));
    $message = $pin ? StaffLogin::pinMessage($admin['name'], $temp) : ManagementAccount::message($type,$temp);
    if (Sms::send($admin['phone'],$message)) {
        $field=$pin?'pin_hash':'password_hash';
        $pdo->prepare("UPDATE admin_users SET $field=?,must_change_password=1,otp_hash=NULL,otp_expires_at=NULL WHERE id=?")
            ->execute([password_hash($temp,PASSWORD_BCRYPT),$id]);
        $_SESSION['flash_success']='The SMS provider accepted the new temporary login details.';
    } else {
        $_SESSION['flash_error']='SMS failed. The previous sign-in details still work.';
    }
    header('Location: '.$redirect,true,303);
    exit;
});

// Switch only after an explicit account choice. Never accept a role or office from the form.
$openAccount = function ($request, $params) use ($requireAdminTier, $requireSuperadmin) {
    if (in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk', 'conductor'], true)) {
        // Same dead-end as the preview picker itself — reached by a stale
        // page or the back button while already inside a live account.
        header('Location: /admin/dashboard');
        exit;
    }
    if (isset($params['id'])) $requireSuperadmin();
    else $requireAdminTier();
    if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
        http_response_code(419);
        exit('Session expired.');
    }
    $type = $params['role'] ?? null;
    $target = (int)($params['id'] ?? $request->body['operator'] ?? 0);
    $admin = DashboardPreview::accounts(Database::connection(), $_SESSION, $type, $target)[0] ?? null;
    if (!$admin) {
        http_response_code(403);
        exit('This account is unavailable for live preview.');
    }
    $destination = null;
    if ($type === 'frontdesk') {
        $destination = DashboardPreview::destination($request->body['destination'] ?? '/admin/dashboard');
        if (!$destination) {
            http_response_code(400);
            exit('Invalid frontdesk destination.');
        }
    }
    session_regenerate_id(true);
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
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
    $_SESSION['admin_report_permissions'] = (string) ($admin['report_permissions'] ?? '');
    $_SESSION['admin_account_type'] = $admin['account_type'] ?? 'frontdesk';
    // Once a live account is open this is no longer a "preview" — stop
    // rendering the sample role picker and "Open live frontdesk" modal on
    // every later page, which otherwise keeps intercepting clicks (including
    // Exit preview itself) forever.
    unset($_SESSION['demo_preview_role']);

    DashboardPreview::audit('open');
    $destination ??= $_SESSION['admin_account_type'] === 'conductor' ? '/admin/conductor' : '/admin/dashboard';
    header('Location: ' . $destination, true, 303);
    exit;
};
$router->post('/admin/users/{id}/preview', $openAccount);
$router->post('/admin/preview/{role}', $openAccount);

$router->get('/admin/preview/exit', function () {
    unset($_SESSION['demo_preview_role']);
    if (!empty($_SESSION['preview_original'])) {
        $orig = $_SESSION['preview_original'];
        DashboardPreview::audit('exit');
        $check = Database::connection()->prepare("SELECT 1 FROM admin_users
            WHERE id=? AND role=? AND status='active' AND must_change_password=0
              AND account_type <=> ? AND office_id <=> ?");
        $check->execute([$orig['admin_id'], $orig['admin_role'], $orig['admin_account_type'], $orig['admin_office_id']]);
        if (!$check->fetchColumn()) {
            $_SESSION = [];
            session_destroy();
            header('Location: /admin');
            exit;
        }
        session_regenerate_id(true);
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['admin_id'] = $orig['admin_id'];
        $_SESSION['admin_name'] = $orig['admin_name'];
        $_SESSION['admin_role'] = $orig['admin_role'];
        $_SESSION['admin_office_id'] = $orig['admin_office_id'];
        $_SESSION['admin_permissions'] = $orig['admin_permissions'];
        $_SESSION['admin_account_type'] = $orig['admin_account_type'];
        unset($_SESSION['preview_original']);
    }

    header('Location: /admin/dashboard');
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
    $accountType = $admin['role']==='superadmin' ? 'superadmin' :
        (in_array($request->input('account_type'), ['frontdesk','manager','admin','superadmin','conductor'],true)
            ? $request->input('account_type') : $admin['account_type']);
    if (!in_array($admin['account_type'],['frontdesk','conductor'],true)) {
        $idNumber=$admin['id_number'];
        $phoneSecondary=$admin['phone_secondary'];
    }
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
    $reportPermissions = '';
    if ($isFrontdesk && $request->input('report_access') === 'selected') {
        $validSlugs = array_keys(\App\Services\FrontdeskReport::TILES);
        $selected = array_intersect((array) $request->input('report_permissions', []), $validSlugs);
        $reportPermissions = implode(',', $selected);
    }

    $errors = [];
    if (!$isFrontdesk) {
        try {
            [$name,$email,$phone]=ManagementAccount::contact($name,(string)$email,$phone);
        } catch (DomainException $error) {
            $errors[]=$error->getMessage();
        }
    }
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
        $pdo->prepare('UPDATE admin_users SET name = :name, email = :email, phone = :phone, photo_path = :photo WHERE id = :id')
            ->execute(['name' => $name, 'email' => $email, 'phone' => $phone, 'photo' => $photo, 'id' => $id]);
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
                office_id = :office_id, photo_path = :photo, permissions = :permissions,
                report_permissions = :report_permissions, account_type = :account_type WHERE id = :id'
        )->execute([
            'name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'phone2' => $phoneSecondary,
            'id_number' => $idNumber, 'id_doc' => $idDocument, 'passport' => $passport,
            'office_id' => $officeId, 'photo' => $photo,
            'permissions' => implode(',', $permissions), 'report_permissions' => $reportPermissions,
            'account_type' => $accountType, 'id' => $id,
        ]);
    }

    // No one ever types a new password/PIN for someone else here — a
    // "resend" always generates a fresh temporary credential, texts it, and
    // forces that person through the OTP + reset flow again on next login.
    if (!$isFrontdesk && $admin['pin_hash']) {
        $pdo->prepare('UPDATE admin_users SET pin_hash=NULL,staff_verified_at=NULL WHERE id=?')->execute([$id]);
    }
    if ($resendCredential || ($isFrontdesk !== !empty($admin['pin_hash']))) {
        $temp = $isFrontdesk ? (string)random_int(100000,999999) : bin2hex(random_bytes(9));
        $field = $isFrontdesk ? 'pin_hash' : 'password_hash';
        $pdo->prepare("UPDATE admin_users SET $field=?,must_change_password=1,otp_hash=NULL WHERE id=?")
            ->execute([password_hash($temp,PASSWORD_BCRYPT),$id]);
        $message = $isFrontdesk ? StaffLogin::pinMessage($name, $temp) : ManagementAccount::message($accountType,$temp);
        if (!Sms::send($phone,$message)) $_SESSION['flash_error']='Account updated but the SMS failed. Use Message login to retry.';
    }

    header('Location: /admin/users');
    exit;
});

$router->post('/admin/users/{id}/reset-username', function ($request, $params) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $pdo = Database::connection();
    $id = (int) $params['id'];
    $stmt = $pdo->prepare("SELECT id, name FROM admin_users WHERE id = ? AND role != 'superadmin'");
    $stmt->execute([$id]);
    $admin = $stmt->fetch();
    if (!$admin) {
        http_response_code(404);
        exit('Account not found.');
    }

    $username = StaffLogin::generateUsername($pdo, $admin['name'], $id);
    $pdo->prepare('UPDATE admin_users SET username = ? WHERE id = ?')->execute([$username, $id]);

    header('Location: /admin/users/' . $id . '/edit?new_username=' . urlencode($username));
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
    return View::render('admin/staff/index', [
        'pageTitle' => 'Staff — Ambasa Liner Admin',
        'activeNav' => 'staff',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'professions' => $professions,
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

    $professionId = (int)$request->input('profession_id');
    $firstName = trim((string) $request->input('first_name'));
    $middleName = trim((string) $request->input('middle_name')) ?: null;
    $lastName = trim((string) $request->input('last_name')) ?: null;
    $phone = trim((string) $request->input('phone'));
    $phoneSecondary = trim((string) $request->input('phone_secondary')) ?: null;
    $idNumber = trim((string) $request->input('id_number')) ?: null;
    $officeId = (int) $request->input('office_id', 0) ?: null;
    $pdo = Database::connection();

    $errors = [];
    $profession = $pdo->prepare('SELECT is_driver FROM professions WHERE id=?');
    $profession->execute([$professionId]);
    $driverFlag = $profession->fetchColumn();
    if ($driverFlag === false) {
        $errors[] = 'Choose a profession.';
    }
    if ($firstName === '') {
        $errors[] = 'First name is required.';
    }

    if ($phone === '') {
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

    $photo = photo_upload($_FILES['photo'] ?? null, 'photo');
    $isDriver = (bool)$driverFlag;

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

    header('Location: /admin/staff');
    exit;
});

// Register the literal SMS path before the /admin/staff/{id} update route.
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
        'allCount' => ($_SESSION['admin_role'] ?? '')==='superadmin'
            ? count(StaffBroadcast::phones($pdo,(int)$_SESSION['admin_id'])) : null,
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'staff' => $staff,
        'sent' => (int) ($_GET['sent'] ?? -1),
    ], 'admin');
});

$router->post('/admin/staff/sms', function ($request) use ($requirePermission,$requireBroadcast) {
    $requirePermission('customers');

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $ids = array_map('intval', (array) $request->input('staff_ids', []));
    $message = trim((string) $request->input('message'));

    $phones = [];
    if ($request->input('target')==='all_staff') {
        $requireBroadcast();
        $phones = StaffBroadcast::phones(Database::connection(),(int)$_SESSION['admin_id']);
    } elseif ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::connection()->prepare(
            "SELECT phone FROM staff_members WHERE id IN ({$placeholders}) AND status = 'active'"
        );
        $stmt->execute($ids);
        $phones = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    $sent = 0;
    if ($message!=='') {
        foreach ($phones as $phone) {
            if (Sms::send($phone,$message)) $sent++;
        }
    }
    $attempted = $message!=='' ? count($phones) : 0;
    header('Location: /admin/staff/sms?sent='.$sent.'&attempted='.$attempted,true,303);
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

    $major = $pdo->query("SELECT id,COALESCE(NULLIF(main_location,''),name) AS town,name FROM offices WHERE is_major=1 ORDER BY id")->fetchAll();
    $pairs = [];
    foreach ($major as $first) {
        foreach ($major as $second) {
            if ($first['id'] < $second['id']) $pairs[$first['id'].'-'.$second['id']] = [$first,$second];
        }
    }
    $pair = is_string($_GET['pair'] ?? null) && isset($pairs[$_GET['pair']]) ? $_GET['pair'] : array_key_first($pairs);
    $fares = PointFares::schedules($pdo)[$pair] ?? [];
    return View::render('admin/pickup-points', [
        'pairs'=>$pairs, 'pair'=>$pair, 'fares'=>$fares,
        'pageTitle' => 'Pickup & Drop-off Points — Ambasa Liner Admin',
        'activeNav' => 'pickup-points',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'points' => $points,
        'routes' => $routes,
    ], 'admin');
});

$router->post('/admin/pickup-points/fares', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();
    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired.');
    }
    $first = (int)$request->input('first');
    $second = (int)$request->input('second');
    $db = Database::connection();
    $db->beginTransaction();
    try {
        if (!$request->input('complete')) throw new DomainException('Incomplete fare list. Reload and try again.');
        PointFares::save($db,$first,$second,(array)$request->input('fares',[]),(string)$request->input('revision'));
        $db->commit();
        $_SESSION['flash_success'] = 'Fares saved for existing and future routes in both directions.';
    } catch (Throwable $error) {
        $db->rollBack();
        if (!$error instanceof DomainException) throw $error;
        $_SESSION['flash_error'] = $error->getMessage();
    }
    header("Location: /admin/pickup-points?pair=$first-$second",true,303);
    exit;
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

    if ($town !== '' && $name !== '' && ($price > 0 || (!$routeId && $price == 0))) {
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
        $pdo->beginTransaction();
        $links = $pdo->prepare('SELECT route_id FROM route_stops WHERE pickup_point_id=? FOR UPDATE');
        $links->execute([$pointId]);
        $usedBy = array_map('intval',$links->fetchAll(PDO::FETCH_COLUMN));
        if ($routeId && array_diff($usedBy,[$routeId])) {
            $pdo->rollBack();
            $_SESSION['flash_error'] = 'Remove this stop from other routes before restricting it to one route.';
            header('Location: /admin/pickup-points');
            exit;
        }
        $pdo->prepare('UPDATE pickup_points SET price=?, route_id=?, stop_type=? WHERE id=?')
            ->execute([$price,$routeId,$stopType,$pointId]);
        // A general point has independent fares on each route.
        if ($routeId && $price > 0) {
            if ($usedBy) {
                $pdo->prepare('UPDATE route_stops SET price=? WHERE pickup_point_id=? AND route_id=?')
                    ->execute([$price,$pointId,$routeId]);
            } else {
                $order = $pdo->prepare('SELECT COALESCE(MAX(stop_order),0)+1 FROM route_stops WHERE route_id=?');
                $order->execute([$routeId]);
                $pdo->prepare('INSERT INTO route_stops (route_id,pickup_point_id,stop_name,stop_order,price)
                    SELECT ?,id,name,?,? FROM pickup_points WHERE id=?')
                    ->execute([$routeId,$order->fetchColumn(),$price,$pointId]);
            }
        }
        $pdo->commit();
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

    $delete = Database::connection()->prepare('DELETE FROM pickup_points WHERE id=?
        AND NOT EXISTS (SELECT 1 FROM route_stops WHERE pickup_point_id=?)
        AND NOT EXISTS (SELECT 1 FROM point_fares WHERE pickup_point_id=?)');
    $id = (int)$params['id'];
    $delete->execute([$id,$id,$id]);
    if (!$delete->rowCount()) $_SESSION['flash_error'] = 'Clear saved fares and remove this point from routes first, or hide it.';

    header('Location: /admin/pickup-points');
    exit;
});

$router->get('/admin/activity-logs', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    $pdo = Database::connection();
    // Default to the last 7 days, not just today — otherwise the list looks
    // "empty" or "superadmin-only" every time the day rolls over, even though
    // other staff's activity is still there once you widen the date range.
    $from = (string) $request->input('from', date('Y-m-d', strtotime('-6 days')));
    $to = (string) $request->input('to', date('Y-m-d'));
    foreach ([$from, $to] as $date) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) || date('Y-m-d', strtotime($date)) !== $date) {
            http_response_code(422);
            exit('Choose a valid date range.');
        }
    }
    $adminId = (int) $request->input('admin_id', 0);
    $query = trim((string) $request->input('q', ''));
    $page = max(1, (int) $request->input('page', 1));

    $logs = \App\Services\ActivityLog::search($pdo, $from, $to, $adminId, $query, $page);
    $hasMore = count($logs) > 50;
    $logs = array_slice($logs, 0, 50);

    return View::render('admin/activity-logs', [
        'pageTitle' => 'Activity Logs — Ambasa Liner Admin',
        'activeNav' => 'activity-logs',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'logs' => $logs,
        'staffList' => \App\Services\ActivityLog::staffList($pdo),
        'from' => $from, 'to' => $to, 'adminId' => $adminId, 'query' => $query, 'page' => $page, 'hasMore' => $hasMore,
    ], 'admin');
});

// Lets a superadmin apply pending database/migrations/*.sql files straight
// from the browser, no phpMyAdmin or SSH needed. There is no log of what ran
// — "pending" is worked out fresh each time from the live schema, so this
// page can never drift out of sync with what the database actually has.
$router->get('/admin/system/update', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    return View::render('admin/system-update', [
        'pageTitle' => 'Update — Ambasa Liner Admin',
        'activeNav' => 'system-update',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'pending' => \App\Services\MigrationRunner::pending(Database::connection()),
        'log' => null,
    ], 'admin');
});

$router->post('/admin/system/update', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $log = \App\Services\MigrationRunner::run(Database::connection());

    return View::render('admin/system-update', [
        'pageTitle' => 'Update — Ambasa Liner Admin',
        'activeNav' => 'system-update',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'pending' => \App\Services\MigrationRunner::pending(Database::connection()),
        'log' => $log,
    ], 'admin');
});

$router->get('/admin/settings', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    return View::render('admin/settings', [
        'counts' => RecordCleanup::counts(Database::connection()),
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

$router->post('/admin/settings/cleanup', function ($request) use ($requireSuperadmin) {
    $requireSuperadmin();
    $body = $request->body;
    if (empty($_SESSION['_csrf']) || !is_string($body['_token'] ?? null) || !csrf_verify($body['_token'])) {
        http_response_code(419);
        exit('Session expired. Reload settings.');
    }
    try {
        RecordCleanup::run(Database::connection(), (int)$_SESSION['admin_id'],
            $body['scope'] ?? '', $body['confirm'] ?? '', $body['password'] ?? '');
        $_SESSION['flash_success'] = RecordCleanup::OPTIONS[$body['scope']][0].' reset successfully.';
    } catch (DomainException $error) {
        $_SESSION['flash_error'] = $error->getMessage();
    } catch (Throwable $error) {
        error_log('Cleanup failed with code '.$error->getCode());
        $_SESSION['flash_error'] = 'Cleanup could not be completed. Check the records before retrying.';
    }
    header('Location: /admin/settings', true, 303);
    exit;
});

// --- SMS Templates: every outgoing SMS body, editable without touching code.
// Templates are keyed (e.g. 'ticket_booked') and looked up by Sms::sendTemplate()
// at send time, so editing one here changes every future message of that kind. --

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
    $offices = $pdo->query('SELECT id, name, main_location FROM offices ORDER BY main_location, name ASC')->fetchAll();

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

require __DIR__ . '/website.php';
require __DIR__.'/passenger-sms.php';
