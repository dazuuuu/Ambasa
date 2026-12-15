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
    function generate_receipt_number(): string
    {
        return 'AML-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }
}

if (!function_exists('generate_parcel_code')) {
    function generate_parcel_code(): string
    {
        return 'PCL' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
    }
}

if (!function_exists('generate_group_token')) {
    function generate_group_token(): string
    {
        return bin2hex(random_bytes(12));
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
