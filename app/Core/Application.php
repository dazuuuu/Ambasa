<?php

namespace App\Core;

class Application
{
    public Request $request;
    public Response $response;
    public Router $router;
    public string $basePath;

    private static array $configCache = [];

    public function __construct(string $basePath)
    {
        $this->basePath = $basePath;

        ErrorHandler::register((bool) ($_ENV['APP_DEBUG'] ?? false));
        $this->startSession();

        $this->request = new Request();
        $this->response = new Response();
        $this->router = new Router($this->request, $this->response);

        $this->loadRoutes();
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $security = self::config('security');

        session_name($security['session_name'] ?? 'ambasa_session');
        session_set_cookie_params([
            'lifetime' => ($security['session_lifetime'] ?? 120) * 60,
            'path' => '/',
            'secure' => $security['session_secure'] ?? true,
            'httponly' => $security['session_http_only'] ?? true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    private function loadRoutes(): void
    {
        $router = $this->router;

        foreach (['web', 'api', 'ai', 'admin', 'staff'] as $group) {
            $file = $this->basePath . "/app/Routes/{$group}.php";

            if (is_file($file) && filesize($file) > 0) {
                require $file;
            }
        }
    }

    public function run(): void
    {
        $this->router->dispatch();
    }

    public static function config(string $key, mixed $default = null): mixed
    {
        [$file, $dot] = array_pad(explode('.', $key, 2), 2, null);

        if (!array_key_exists($file, self::$configCache)) {
            $path = BASE_PATH . "/config/{$file}.php";
            self::$configCache[$file] = is_file($path) ? require $path : [];
        }

        return $dot === null ? self::$configCache[$file] : (self::$configCache[$file][$dot] ?? $default);
    }
}
