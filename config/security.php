<?php

return [
    'app_key' => $_ENV['APP_KEY'] ?? '',
    'session_name' => 'ambasa_session',
    'session_lifetime' => (int) ($_ENV['SESSION_LIFETIME'] ?? 120),
    'session_secure' => filter_var($_ENV['SESSION_SECURE'] ?? true, FILTER_VALIDATE_BOOLEAN),
    'session_http_only' => filter_var($_ENV['SESSION_HTTP_ONLY'] ?? true, FILTER_VALIDATE_BOOLEAN),
    'csrf_token_name' => '_token',
];
