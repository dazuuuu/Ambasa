<?php

namespace App\Core;

class Router
{
    /** @var array<int, array{method: string, pattern: string, handler: callable}> */
    private array $routes = [];

    public function __construct(private Request $request, private Response $response)
    {
    }

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $trimmed = rtrim($path, '/') ?: '/';
        $pattern = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $trimmed);
        $this->routes[] = ['method' => $method, 'pattern' => $pattern, 'handler' => $handler];
    }

    public function dispatch(): void
    {
        $path = rtrim($this->request->path, '/') ?: '/';

        foreach ($this->routes as $route) {
            if ($route['method'] !== $this->request->method) {
                continue;
            }

            if (preg_match('#^' . $route['pattern'] . '$#', $path, $matches)) {
                $params = array_filter($matches, fn ($key) => is_string($key), ARRAY_FILTER_USE_KEY);
                $output = ($route['handler'])($this->request, $params);

                if (is_string($output)) {
                    $this->response->send($output);
                }

                return;
            }
        }

        $this->response->notFound();
    }
}
