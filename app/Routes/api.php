<?php

/**
 * Conductor API — a token-based JSON API for the conductor mobile app.
 * Separate from the session-based admin/conductor web pages; documented in
 * conductor-api/API.md.
 */

use App\Core\Database;
use App\Services\StaffLogin;

function api_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function api_body(): array
{
    $raw = file_get_contents('php://input');
    $decoded = $raw !== false && $raw !== '' ? json_decode($raw, true) : null;
    return is_array($decoded) ? $decoded : $_POST;
}

function api_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) $header = $value;
        }
    }
    if (!preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) return null;
    return trim($m[1]);
}

// Resolves the bearer token to an active conductor account, or sends a 401
// and stops the request. Every conductor endpoint below calls this first.
function api_conductor(PDO $pdo): array
{
    $token = api_bearer_token();
    if (!$token) api_json(['error' => 'Missing bearer token.'], 401);

    $stmt = $pdo->prepare(
        "SELECT admin_users.*, api_tokens.id AS token_id FROM api_tokens
         JOIN admin_users ON admin_users.id = api_tokens.admin_user_id
         WHERE api_tokens.token = :token AND api_tokens.expires_at > NOW()
           AND admin_users.account_type = 'conductor' AND admin_users.status = 'active'"
    );
    $stmt->execute(['token' => $token]);
    $conductor = $stmt->fetch();
    if (!$conductor) api_json(['error' => 'Invalid or expired token.'], 401);

    $pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :id')
        ->execute(['id' => $conductor['token_id']]);

    \App\Services\ActivityLog::record($pdo, (int) $conductor['id'], $conductor['name'], 'conductor',
        $_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '');

    return $conductor;
}

// The bus this conductor is currently assigned to, via staff_members ->
// buses.crew_staff_id — the same link the web conductor dashboard uses.
function api_conductor_bus(PDO $pdo, int $adminUserId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT buses.id, buses.name, buses.plate_number FROM staff_members
         JOIN buses ON buses.crew_staff_id = staff_members.id
         WHERE staff_members.admin_user_id = :id LIMIT 1"
    );
    $stmt->execute(['id' => $adminUserId]);
    return $stmt->fetch() ?: null;
}

// Confirms the given trip belongs to this conductor's assigned bus, so one
// conductor can never read or edit another bus's passengers/parcels.
function api_conductor_trip(PDO $pdo, int $adminUserId, int $tripId): ?array
{
    $stmt = $pdo->prepare(
        "SELECT trips.*, buses.name AS bus_name, buses.plate_number FROM trips
         JOIN buses ON buses.id = trips.bus_id
         JOIN staff_members ON staff_members.id = buses.crew_staff_id
         WHERE trips.id = :trip AND staff_members.admin_user_id = :admin"
    );
    $stmt->execute(['trip' => $tripId, 'admin' => $adminUserId]);
    return $stmt->fetch() ?: null;
}

$router->post('/api/v1/conductor/login', function ($request) {
    $body = api_body();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    if ($username === '' || $password === '') {
        api_json(['error' => 'username and password are required.'], 422);
    }

    $pdo = Database::connection();
    $accounts = $pdo->query(
        "SELECT * FROM admin_users WHERE account_type = 'conductor' AND status = 'active'"
    );
    $conductor = StaffLogin::find($accounts, $username, $password);
    if (!$conductor) {
        api_json(['error' => 'Invalid username or password.'], 401);
    }

    // A short-lived access token (24h) plus a long-lived refresh token (90
    // days) — the app renews the access token via /refresh as it expires,
    // instead of needing the conductor to type their password in again.
    $token = bin2hex(random_bytes(32));
    $refreshToken = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+1 day'));
    $refreshExpiresAt = date('Y-m-d H:i:s', strtotime('+90 days'));
    $pdo->prepare(
        'INSERT INTO api_tokens (admin_user_id, token, refresh_token, expires_at, refresh_expires_at)
         VALUES (:id, :token, :refresh, :expires, :refresh_expires)'
    )->execute(['id' => $conductor['id'], 'token' => $token, 'refresh' => $refreshToken, 'expires' => $expiresAt, 'refresh_expires' => $refreshExpiresAt]);

    $bus = api_conductor_bus($pdo, (int) $conductor['id']);
    api_json([
        'token' => $token,
        'expires_at' => $expiresAt,
        'refresh_token' => $refreshToken,
        'refresh_expires_at' => $refreshExpiresAt,
        'conductor' => ['id' => (int) $conductor['id'], 'name' => $conductor['name']],
        'bus' => $bus,
    ]);
});

// Exchanges a still-valid refresh token for a brand new access token (and a
// new refresh token — the old refresh token is consumed either way, so a
// stolen-and-reused one is immediately noticed: both sides would then try to
// use a dead refresh token and have to log in again). No password needed.
$router->post('/api/v1/conductor/refresh', function ($request) {
    $body = api_body();
    $refreshToken = trim((string) ($body['refresh_token'] ?? ''));
    if ($refreshToken === '') api_json(['error' => 'refresh_token is required.'], 422);

    $pdo = Database::connection();
    $stmt = $pdo->prepare(
        "SELECT api_tokens.*, admin_users.name FROM api_tokens
         JOIN admin_users ON admin_users.id = api_tokens.admin_user_id
         WHERE api_tokens.refresh_token = :refresh AND api_tokens.refresh_expires_at > NOW()
           AND admin_users.account_type = 'conductor' AND admin_users.status = 'active'"
    );
    $stmt->execute(['refresh' => $refreshToken]);
    $row = $stmt->fetch();
    if (!$row) api_json(['error' => 'Invalid or expired refresh token.'], 401);

    $token = bin2hex(random_bytes(32));
    $newRefreshToken = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+1 day'));
    $refreshExpiresAt = date('Y-m-d H:i:s', strtotime('+90 days'));
    $pdo->prepare(
        'UPDATE api_tokens SET token = :token, refresh_token = :refresh, expires_at = :expires, refresh_expires_at = :refresh_expires
         WHERE id = :id'
    )->execute(['token' => $token, 'refresh' => $newRefreshToken, 'expires' => $expiresAt, 'refresh_expires' => $refreshExpiresAt, 'id' => $row['id']]);

    api_json([
        'token' => $token,
        'expires_at' => $expiresAt,
        'refresh_token' => $newRefreshToken,
        'refresh_expires_at' => $refreshExpiresAt,
    ]);
});

$router->post('/api/v1/conductor/logout', function ($request) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $pdo->prepare('DELETE FROM api_tokens WHERE id = :id')->execute(['id' => $conductor['token_id']]);
    api_json(['ok' => true]);
});

$router->get('/api/v1/conductor/me', function ($request) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $bus = api_conductor_bus($pdo, (int) $conductor['id']);
    api_json([
        'conductor' => ['id' => (int) $conductor['id'], 'name' => $conductor['name']],
        'bus' => $bus,
    ]);
});

// Today's trip(s) on this conductor's assigned bus.
$router->get('/api/v1/conductor/trips', function ($request) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $bus = api_conductor_bus($pdo, (int) $conductor['id']);
    if (!$bus) api_json(['trips' => []]);

    $stmt = $pdo->prepare(
        "SELECT trips.id, trips.origin, trips.destination, trips.travel_date, trips.departure_time, trips.status,
                (SELECT COUNT(*) FROM trip_passengers tp WHERE tp.trip_id = trips.id AND tp.payment_status != 'failed') AS passenger_count,
                (SELECT COUNT(*) FROM parcels p WHERE p.trip_id = trips.id) AS parcel_count
         FROM trips WHERE trips.bus_id = :bus_id AND trips.travel_date = CURDATE()
         ORDER BY trips.departure_time ASC"
    );
    $stmt->execute(['bus_id' => $bus['id']]);
    api_json(['trips' => $stmt->fetchAll()]);
});

$router->get('/api/v1/conductor/trips/{id}/passengers', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $tripId = (int) $params['id'];
    if (!api_conductor_trip($pdo, (int) $conductor['id'], $tripId)) {
        api_json(['error' => 'Trip not found for this conductor.'], 404);
    }

    $stmt = $pdo->prepare(
        "SELECT trip_passengers.id, trip_passengers.seat_label, trip_passengers.seat_number,
                trip_passengers.passenger_name, trip_passengers.phone, trip_passengers.pnr,
                trip_passengers.receipt_number, trip_passengers.pickup_point, trip_passengers.dropoff_point,
                trip_passengers.boarded, trip_passengers.absent_reason, trip_passengers.alighted_at, trip_passengers.channel,
                offices.name AS drop_off_office_name
         FROM trip_passengers
         LEFT JOIN offices ON offices.id = trip_passengers.drop_off_office_id
         WHERE trip_passengers.trip_id = :id AND trip_passengers.payment_status != 'failed'
         ORDER BY trip_passengers.seat_number ASC"
    );
    $stmt->execute(['id' => $tripId]);
    api_json(['passengers' => $stmt->fetchAll()]);
});

$router->get('/api/v1/conductor/trips/{id}/parcels', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $tripId = (int) $params['id'];
    if (!api_conductor_trip($pdo, (int) $conductor['id'], $tripId)) {
        api_json(['error' => 'Trip not found for this conductor.'], 404);
    }

    $stmt = $pdo->prepare(
        "SELECT id, parcel_code, item_name, sender_name, sender_phone, recipient_name, recipient_phone,
                destination_office_id, conductor_loaded_at, conductor_arrived_at
         FROM parcels WHERE trip_id = :id ORDER BY id"
    );
    $stmt->execute(['id' => $tripId]);
    api_json(['parcels' => $stmt->fetchAll()]);
});

$router->post('/api/v1/conductor/passengers/{id}/boarded', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $body = api_body();

    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();
    if (!$tripId || !api_conductor_trip($pdo, (int) $conductor['id'], (int) $tripId)) {
        api_json(['error' => 'Passenger not found for this conductor.'], 404);
    }

    $boarded = !empty($body['boarded']);
    $pdo->prepare('UPDATE trip_passengers SET boarded = :b, absent_reason = IF(:b = 1, NULL, absent_reason) WHERE id = :id')
        ->execute(['b' => $boarded ? 1 : 0, 'id' => (int) $params['id']]);
    api_json(['ok' => true, 'boarded' => $boarded]);
});

$router->post('/api/v1/conductor/passengers/{id}/absent', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $body = api_body();

    $reason = trim((string) ($body['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason) > 255) {
        api_json(['error' => 'reason is required (up to 255 characters).'], 422);
    }

    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();
    if (!$tripId || !api_conductor_trip($pdo, (int) $conductor['id'], (int) $tripId)) {
        api_json(['error' => 'Passenger not found for this conductor.'], 404);
    }

    $pdo->prepare('UPDATE trip_passengers SET boarded = 0, absent_reason = :r WHERE id = :id')
        ->execute(['r' => $reason, 'id' => (int) $params['id']]);
    api_json(['ok' => true, 'absent_reason' => $reason]);
});

$router->post('/api/v1/conductor/passengers/{id}/alighted', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $body = api_body();

    $stmt = $pdo->prepare('SELECT trip_id FROM trip_passengers WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();
    if (!$tripId || !api_conductor_trip($pdo, (int) $conductor['id'], (int) $tripId)) {
        api_json(['error' => 'Passenger not found for this conductor.'], 404);
    }

    $alighted = !empty($body['alighted']);
    $pdo->prepare('UPDATE trip_passengers SET alighted_at = :a WHERE id = :id')
        ->execute(['a' => $alighted ? date('Y-m-d H:i:s') : null, 'id' => (int) $params['id']]);
    api_json(['ok' => true, 'alighted' => $alighted]);
});

$router->post('/api/v1/conductor/parcels/{id}/loaded', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $body = api_body();

    $stmt = $pdo->prepare('SELECT trip_id FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $tripId = $stmt->fetchColumn();
    if (!$tripId || !api_conductor_trip($pdo, (int) $conductor['id'], (int) $tripId)) {
        api_json(['error' => 'Parcel not found for this conductor.'], 404);
    }

    $loaded = !empty($body['loaded']);
    $pdo->prepare('UPDATE parcels SET conductor_loaded_at = :a, conductor_loaded_by = :b WHERE id = :id')
        ->execute([
            'a' => $loaded ? date('Y-m-d H:i:s') : null,
            'b' => $loaded ? (int) $conductor['id'] : null,
            'id' => (int) $params['id'],
        ]);
    api_json(['ok' => true, 'loaded' => $loaded]);
});

$router->post('/api/v1/conductor/parcels/{id}/arrived', function ($request, $params) {
    $pdo = Database::connection();
    $conductor = api_conductor($pdo);
    $body = api_body();

    $stmt = $pdo->prepare('SELECT * FROM parcels WHERE id = :id');
    $stmt->execute(['id' => (int) $params['id']]);
    $parcel = $stmt->fetch();
    if (!$parcel || !api_conductor_trip($pdo, (int) $conductor['id'], (int) $parcel['trip_id'])) {
        api_json(['error' => 'Parcel not found for this conductor.'], 404);
    }

    $arrived = !empty($body['arrived']);
    $pdo->prepare('UPDATE parcels SET conductor_arrived_at = :a, conductor_arrived_by = :b WHERE id = :id')
        ->execute([
            'a' => $arrived ? date('Y-m-d H:i:s') : null,
            'b' => $arrived ? (int) $conductor['id'] : null,
            'id' => (int) $params['id'],
        ]);
    if ($arrived && $parcel['destination_office_id']) {
        \App\Services\Inbox::post($pdo, (int) $conductor['id'], (int) $parcel['destination_office_id'], 'message',
            "Parcel {$parcel['parcel_code']} ({$parcel['item_name']}) has arrived on the bus — ready to receive.");
    }
    api_json(['ok' => true, 'arrived' => $arrived]);
});
