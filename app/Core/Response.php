<?php

namespace App\Core;

class Response
{
    public function send(string $content, int $status = 200): void
    {
        http_response_code($status);
        echo $content;
    }

    public function redirect(string $path, int $status = 302): never
    {
        header("Location: {$path}", true, $status);
        exit;
    }

    public function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
    }

    public function notFound(): void
    {
        $this->send(View::render('errors/404', [
            'pageTitle' => 'Page not found — Ambasa Liner',
            'activePage' => '',
        ]), 404);
    }
}
