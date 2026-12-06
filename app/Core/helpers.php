<?php

/**
 * Small global helpers so view templates don't need `use App\Core\View;`
 * in every file. Loaded once by bootstrap/app.php.
 */

use App\Core\View;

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
