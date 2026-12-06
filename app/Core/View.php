<?php

namespace App\Core;

class View
{
    public static function render(string $page, array $data = [], ?string $layout = 'public'): string
    {
        $content = self::load(BASE_PATH . "/app/Views/pages/{$page}.php", $data);

        if ($layout === null) {
            return $content;
        }

        $data['content'] = $content;

        return self::load(BASE_PATH . "/app/Views/layouts/{$layout}.php", $data);
    }

    public static function component(string $name, array $data = []): string
    {
        return self::load(BASE_PATH . "/app/Views/components/{$name}.php", $data);
    }

    private static function load(string $path, array $data): string
    {
        if (!is_file($path)) {
            throw new \RuntimeException("View not found: {$path}");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        include $path;

        return (string) ob_get_clean();
    }
}
