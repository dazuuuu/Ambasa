<?php

use App\Core\Database;
use App\Core\View;

/** @var \App\Core\Router $router */

$allPermissions = ['dashboard', 'routes', 'bookings', 'fleet', 'analytics'];

$requireAdmin = function (): bool {
    if (empty($_SESSION['admin_id'])) {
        header('Location: /admin');
        exit;
    }

    return true;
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

$attemptLogin = function ($request, string $mode) {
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
    $_SESSION['admin_permissions'] = $isSuperAccount
        ? ['dashboard', 'routes', 'bookings', 'fleet', 'analytics', 'users']
        : array_filter(explode(',', (string) $admin['permissions']));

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

$router->post('/admin/logout', function () {
    $wasSuper = ($_SESSION['admin_role'] ?? null) === 'superadmin';
    $_SESSION = [];
    session_destroy();
    header('Location: ' . ($wasSuper ? '/admin/superadmin' : '/admin'));
    exit;
});

$router->get('/admin/dashboard', function () use ($requireAdmin) {
    $requireAdmin();

    $pdo = Database::connection();
    $destinations = require BASE_PATH . '/app/Data/destinations.php';
    $labels = [];
    foreach ($destinations as $d) {
        $labels[$d['slug']] = $d['from'] . " \u{203A} " . $d['to'];
    }

    $today = $pdo->query("SELECT COUNT(*) c, COALESCE(SUM(amount),0) revenue FROM bookings WHERE travel_date = CURDATE()")->fetch();

    $revenueByDay = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $revenueByDay[$date] = 0.0;
    }
    $rows = $pdo->query("SELECT travel_date, SUM(amount) revenue FROM bookings WHERE travel_date >= CURDATE() - INTERVAL 6 DAY GROUP BY travel_date")->fetchAll();
    foreach ($rows as $row) {
        $revenueByDay[$row['travel_date']] = (float) $row['revenue'];
    }

    $topRoutes = $pdo->query("SELECT destination_slug, COUNT(*) c FROM bookings GROUP BY destination_slug ORDER BY c DESC LIMIT 5")->fetchAll();
    $topRoutes = array_map(fn ($r) => [
        'label' => $labels[$r['destination_slug']] ?? $r['destination_slug'],
        'count' => (int) $r['c'],
    ], $topRoutes);

    $byMethod = $pdo->query("SELECT payment_method, COUNT(*) c FROM bookings GROUP BY payment_method ORDER BY c DESC")->fetchAll();
    $byStatus = $pdo->query("SELECT status, COUNT(*) c FROM bookings GROUP BY status ORDER BY c DESC")->fetchAll();

    $newPassengers = $pdo->query("SELECT COUNT(DISTINCT passenger_name) c FROM bookings WHERE created_at >= NOW() - INTERVAL 30 DAY")->fetch();

    $trend = [];
    for ($i = 13; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $trend[$date] = 0;
    }
    $trendRows = $pdo->query("SELECT travel_date, COUNT(*) c FROM bookings WHERE travel_date >= CURDATE() - INTERVAL 13 DAY GROUP BY travel_date")->fetchAll();
    foreach ($trendRows as $row) {
        $trend[$row['travel_date']] = (int) $row['c'];
    }

    $totalBookings = array_sum(array_column($byStatus, 'c')) ?: 1;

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
    ], 'admin');
});

// --- Not-yet-built sections: show a coming-soon placeholder -----------------

$comingSoon = ['routes' => 'Routes', 'bookings' => 'Bookings', 'fleet' => 'Fleet', 'analytics' => 'Analytics'];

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

$router->get('/admin/users', function () use ($requireSuperadmin) {
    $requireSuperadmin();

    $admins = Database::connection()
        ->query('SELECT id, name, email, role, permissions, created_at FROM admin_users ORDER BY role = "superadmin" DESC, created_at ASC')
        ->fetchAll();

    return View::render('admin/users/index', [
        'pageTitle' => 'Admin Users — Ambasa Liner Admin',
        'activeNav' => 'users',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'admins' => $admins,
        'currentAdminId' => $_SESSION['admin_id'],
    ], 'admin');
});

$router->get('/admin/users/create', function () use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    return View::render('admin/users/create', [
        'pageTitle' => 'Add Admin — Ambasa Liner Admin',
        'activeNav' => 'users',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'allPermissions' => $allPermissions,
        'errors' => [],
        'old' => [],
    ], 'admin');
});

$router->post('/admin/users', function ($request) use ($requireSuperadmin, $allPermissions) {
    $requireSuperadmin();

    if (!csrf_verify($request->input('_token'))) {
        http_response_code(419);
        exit('Session expired, please go back and try again.');
    }

    $name = trim((string) $request->input('name'));
    $email = trim((string) $request->input('email'));
    $password = (string) $request->input('password');
    $selected = (array) $request->input('permissions', []);
    $permissions = array_values(array_intersect($allPermissions, $selected));

    $errors = [];
    if ($name === '') {
        $errors[] = 'Name is required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'A valid email is required.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    }

    $pdo = Database::connection();

    if (!$errors) {
        $exists = $pdo->prepare('SELECT id FROM admin_users WHERE email = :email');
        $exists->execute(['email' => $email]);
        if ($exists->fetch()) {
            $errors[] = 'An admin with that email already exists.';
        }
    }

    if ($errors) {
        return View::render('admin/users/create', [
            'pageTitle' => 'Add Admin — Ambasa Liner Admin',
            'activeNav' => 'users',
            'adminName' => $_SESSION['admin_name'] ?? 'Admin',
            'allPermissions' => $allPermissions,
            'errors' => $errors,
            'old' => ['name' => $name, 'email' => $email, 'permissions' => $permissions],
        ], 'admin');
    }

    $stmt = $pdo->prepare('INSERT INTO admin_users (name, email, password_hash, role, permissions) VALUES (:name, :email, :hash, "admin", :permissions)');
    $stmt->execute([
        'name' => $name,
        'email' => $email,
        'hash' => password_hash($password, PASSWORD_BCRYPT),
        'permissions' => implode(',', $permissions),
    ]);

    header('Location: /admin/users');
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
