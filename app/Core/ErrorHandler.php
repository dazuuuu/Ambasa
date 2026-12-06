<?php

namespace App\Core;

class ErrorHandler
{
    public static function register(bool $debug): void
    {
        ini_set('display_errors', $debug ? '1' : '0');
        error_reporting(E_ALL);

        set_exception_handler(function (\Throwable $e) use ($debug): void {
            http_response_code(500);

            if ($debug) {
                echo '<pre style="padding:24px;font:13px/1.6 Menlo,monospace;color:#c0392b;white-space:pre-wrap;">'
                    . htmlspecialchars($e->getMessage() . "\n\n" . $e->getTraceAsString())
                    . '</pre>';

                return;
            }

            echo View::render('errors/500', [
                'pageTitle' => 'Something went wrong — Ambasa Liner',
                'activePage' => '',
            ]);
        });
    }
}
