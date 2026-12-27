<?php

/**
 * Turns each active route (a recurring template: "leaves <office> at <time>
 * for <destination>, KES <price>, every day") into an actual trips row for a
 * given day — so the fleet is always scheduled without anyone re-typing
 * trips by hand.
 *
 * Idempotent: running it again does not create duplicates, because a route
 * only ever gets one trip per day (checked before inserting).
 *
 * Used three ways:
 *   - CLI, via a daily cron job:  php database/generate_trips.php
 *   - From the admin "Generate trips now" button (app/Routes/admin.php),
 *     which requires this file and calls generate_trips_for_routes() directly.
 *   - On demand, when staff browse to a future date in Bookings that has no
 *     trips yet (generate_trips_for_date()).
 */

function create_trip_for_route_date(PDO $pdo, array $route, string $travelDate): bool
{
    // Never generate for inactive or unpriced routes. A route with no bus
    // assigned is fine — the trip is created without one; a real vehicle is
    // assigned later via Assign Bus.
    if ((int) ($route['is_active'] ?? 0) !== 1 || (float) ($route['price'] ?? 0) <= 0) {
        return false;
    }

    $exists = $pdo->prepare('SELECT id FROM trips WHERE route_id = :route_id AND travel_date = :date LIMIT 1');
    $exists->execute(['route_id' => $route['id'], 'date' => $travelDate]);

    if ($exists->fetch()) {
        return false;
    }

    // A newly generated trip never has a bus baked in — staff assign the
    // real vehicle by hand once it's known.
    $busId = null;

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
        'date' => $travelDate,
        'time' => $route['departure_time'],
        'price' => $route['price'],
    ]);

    return true;
}

function generate_trips_for_routes(PDO $pdo, int $daysAhead = 3): int
{
    $routes = $pdo->query('SELECT * FROM routes WHERE is_active = 1')->fetchAll();
    $created = 0;

    for ($day = 0; $day < $daysAhead; $day++) {
        $travelDate = date('Y-m-d', strtotime("+{$day} day"));

        foreach ($routes as $route) {
            if (create_trip_for_route_date($pdo, $route, $travelDate)) {
                $created++;
            }
        }
    }

    return $created;
}

/** On-demand generation for one specific future date (e.g. staff browsing ahead to a date with no trips yet). */
function generate_trips_for_date(PDO $pdo, string $travelDate): int
{
    $routes = $pdo->query('SELECT * FROM routes WHERE is_active = 1')->fetchAll();
    $created = 0;

    foreach ($routes as $route) {
        if (create_trip_for_route_date($pdo, $route, $travelDate)) {
            $created++;
        }
    }

    return $created;
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    // Standalone CLI/cron entry: load just the database connection, the same
    // lightweight way database/migrate.php does — no full app bootstrap.
    define('BASE_PATH', __DIR__ . '/..');

    foreach (is_file(BASE_PATH . '/.env') ? file(BASE_PATH . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
        $name = trim($name);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if ($name !== '' && getenv($name) === false) {
            putenv("{$name}={$value}");
            $_ENV[$name] = $value;
        }
    }

    spl_autoload_register(function (string $class): void {
        if (!str_starts_with($class, 'App\\')) {
            return;
        }
        $path = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) {
            require $path;
        }
    });

    $created = generate_trips_for_routes(App\Core\Database::connection());
    echo "Generated {$created} trip(s).\n";
}
