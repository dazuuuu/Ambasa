<?php

/**
 * Application bootstrap: environment, autoloading, and the Application instance.
 * public/index.php is the only file that should require this.
 */

define('BASE_PATH', dirname(__DIR__));
// The web-served directory: named "public" in local dev, "public_html" on
// the live server (which cannot have a custom document root), so this is
// resolved from the running script rather than hardcoded either way.
define('PUBLIC_PATH', PHP_SAPI === 'cli' ? BASE_PATH . '/public' : dirname($_SERVER['SCRIPT_FILENAME']));

/** Minimal .env loader — no Composer dependency required. */
function ambasa_load_env(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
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
}

ambasa_load_env(BASE_PATH . '/.env');

spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }

    $relative = substr($class, strlen('App\\'));
    $path = BASE_PATH . '/app/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require $path;
    }
});

require BASE_PATH . '/app/Core/helpers.php';

date_default_timezone_set(($_ENV['APP_TIMEZONE'] ?? null) ?: 'UTC');

return new App\Core\Application(BASE_PATH);
