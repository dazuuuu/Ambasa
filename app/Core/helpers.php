<?php

/**
 * Small global helpers so view templates don't need `use App\Core\View;`
 * in every file. Loaded once by bootstrap/app.php.
 */

use App\Core\View;
use App\Core\Database;

if (!function_exists('component')) {
    function component(string $name, array $data = []): string
    {
        return View::component($name, $data);
    }
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('asset_version')) {
    /** @param string $relativeToPublic e.g. "css/public.css" */
    function asset_version(string $relativeToPublic): string
    {
        $path = BASE_PATH . '/public/assets/' . ltrim($relativeToPublic, '/');

        return (string) (@filemtime($path) ?: time());
    }
}

if (!function_exists('old')) {
    function old(array $values, string $key, string $default = ''): string
    {
        return e($values[$key] ?? $default);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
    }
}

if (!function_exists('csrf_verify')) {
    function csrf_verify(?string $token): bool
    {
        return is_string($token) && hash_equals($_SESSION['_csrf'] ?? '', $token);
    }
}

if (!function_exists('generate_receipt_number')) {
    // One continuous counter across every office, never reassigned — the
    // first booking anywhere is BC01, the next (whichever office books it)
    // is BC02, and so on, growing past two digits naturally once it passes 99.
    function generate_receipt_number(): string
    {
        $pdo = Database::connection();
        $pdo->prepare(
            "INSERT INTO settings (setting_key, setting_value) VALUES ('booking_sequence', '1')
             ON DUPLICATE KEY UPDATE setting_value = CAST(setting_value AS UNSIGNED) + 1"
        )->execute();
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'booking_sequence'");
        $stmt->execute();

        return 'BC' . str_pad((string) $stmt->fetchColumn(), 2, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('generate_parcel_receipt_number')) {
    // Parcels get their own receipt number, separate from the BC-prefixed
    // passenger booking sequence above — a parcel receipt showing a "BC"
    // code reads as a bus ticket, which it isn't.
    function generate_parcel_receipt_number(): string
    {
        return 'AML-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }
}

if (!function_exists('generate_pnr')) {
    function generate_pnr(): string
    {
        return 'PNR' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
    }
}

if (!function_exists('generate_parcel_code')) {
    // One continuous counter across every office, not per-office — the first
    // parcel booked anywhere is PR01, the next (whichever office books it)
    // is PR02, and so on, growing past two digits naturally once it passes 99.
    function generate_parcel_code(): string
    {
        $pdo = Database::connection();
        $pdo->prepare(
            "INSERT INTO settings (setting_key, setting_value) VALUES ('parcel_sequence', '1')
             ON DUPLICATE KEY UPDATE setting_value = CAST(setting_value AS UNSIGNED) + 1"
        )->execute();
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'parcel_sequence'");
        $stmt->execute();

        return 'PR' . str_pad((string) $stmt->fetchColumn(), 2, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('generate_group_token')) {
    function generate_group_token(): string
    {
        return bin2hex(random_bytes(12));
    }
}

if (!function_exists('generate_waybill_number')) {
    function generate_waybill_number(string $origin, string $destination): string
    {
        $pdo = Database::connection();
        $pdo->prepare(
            "INSERT INTO settings (setting_key, setting_value) VALUES ('waybill_sequence', '1')
             ON DUPLICATE KEY UPDATE setting_value = CAST(setting_value AS UNSIGNED) + 1"
        )->execute();
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'waybill_sequence'");
        $stmt->execute();
        $abbr = static fn (string $name) => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
        return $abbr($origin) . '-' . $abbr($destination) . '-' . $stmt->fetchColumn();
    }
}

if (!function_exists('money')) {
    function money($amount): string
    {
        return number_format((float) $amount, 0);
    }
}

// Sitewide key/value toggles (the `settings` table) — small and infrequently
// read, so no caching; just a straight lookup with a fallback default for a
// key that was never written (fresh install, or row deleted by hand).
if (!function_exists('setting')) {
    function setting(string $key, ?string $default = null): ?string
    {
        $stmt = Database::connection()->prepare('SELECT setting_value FROM settings WHERE setting_key = :key');
        $stmt->execute(['key' => $key]);
        $value = $stmt->fetchColumn();

        return $value !== false ? $value : $default;
    }
}

if (!function_exists('set_setting')) {
    function set_setting(string $key, string $value): void
    {
        Database::connection()->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE setting_value = :value2'
        )->execute(['key' => $key, 'value' => $value, 'value2' => $value]);
    }
}

if (!function_exists('online_booking_enabled')) {
    function online_booking_enabled(): bool
    {
        return setting('online_booking_enabled', '1') === '1';
    }
}

// Short signature embedded in a receipt's QR code so a manager/admin can scan
// it and confirm the receipt really came from this system (not a forged
// printout) — not real security, just tamper-evidence for a physical slip.
if (!function_exists('receipt_verify_hash')) {
    function receipt_verify_hash(string $code): string
    {
        return substr(hash_hmac('sha256', $code, 'ambasa-liner-receipt-verify-2026'), 0, 12);
    }
}

// Named boarding/drop-off stops for a town (e.g. "Nairobi" matches a trip
// origin of "Nairobi Eastlight" too, via a loose LIKE match) — used to
// populate the pickup/drop-off choice on both booking forms.
if (!function_exists('pickup_points_for')) {
    function pickup_points_for(string $townOrPlace, ?int $routeId = null): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT name FROM pickup_points WHERE is_active = 1 AND price > 0
             AND route_id <=> :route_id ORDER BY name ASC'
        );
        $stmt->execute(['route_id' => $routeId]);
        $points = $stmt->fetchAll(PDO::FETCH_COLUMN);

        return array_values(array_unique($points));
    }
}

// The same named point (e.g. "Laisamis") can price differently depending on
// direction of travel — a route-linked row (route_id set) always wins over a
// general one (route_id NULL) for the same name, so $routeId lets a point be
// priced per route instead of one fare for every route through that town.
if (!function_exists('pickup_point_fares')) {
    function pickup_point_fares(string $townOrPlace, ?int $routeId = null): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, town, name, price, route_id, stop_type FROM pickup_points WHERE is_active = 1
             AND route_id <=> :route_id AND price > 0
             AND (LOWER(:place) LIKE CONCAT("%", LOWER(town), "%")
                  OR LOWER(town) LIKE CONCAT("%", LOWER(:place2), "%"))
             ORDER BY name ASC'
        );
        $stmt->execute(['place' => $townOrPlace, 'place2' => $townOrPlace, 'route_id' => $routeId]);
        $points = $stmt->fetchAll();

        // Prices are directional: only points configured for this exact route
        // are offered, so a missing return route cannot inherit another fare.
        $byName = [];
        foreach ($points as $p) {
            $byName[$p['name']] = $p;
        }

        return array_values($byName);
    }
}

if (!function_exists('receipt_qr_url')) {
    function receipt_qr_url(string $data): string
    {
        return 'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' . urlencode($data);
    }
}

// Office IDs stay unique even when branches in different towns share a name.
function office_options(array $offices, ?int $selected = null): string
{
    $groups = [];
    foreach ($offices as $office) {
        $groups[$office['main_location'] ?? 'Location not set'][] = $office;
    }
    ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
    $html = '';
    foreach ($groups as $town => $branches) {
        $html .= '<optgroup label="'.e((string)$town).'">';
        foreach ($branches as $branch) {
            $id = (int)$branch['id'];
            $html .= '<option value="'.$id.'"'.($selected === $id ? ' selected' : '').'>'.e($branch['name']).'</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

if (!function_exists('conductorBackTo')) {
    // Conductor action forms carry a `return` field so a tick on an aggregate
    // Passengers/Parcels page sends the conductor back there instead of the
    // single-trip manifest. Only ever follows our own /admin/conductor/* pages.
    function conductorBackTo(\App\Core\Request $request, string $default): string
    {
        $back = (string) $request->input('return', '');
        return preg_match('~^/admin/conductor(?:/(?:passengers|parcels))?$~D', $back) ? $back : $default;
    }
}
