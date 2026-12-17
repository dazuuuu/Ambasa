<?php

// Keep the live gateway credentials outside the replaceable web directory.
// An explicit local or process setting (even an empty one) takes precedence.
if (basename(BASE_PATH) === 'public_html'
    && !isset($_ENV['TAIFA_API_KEY']) && !isset($_ENV['TAIFA_SENDER_NAME'])
    && getenv('TAIFA_API_KEY') === false && getenv('TAIFA_SENDER_NAME') === false) {
    ambasa_load_env(dirname(BASE_PATH).'/.ambasa-sms.env');
}

return [
    'api_key' => trim((string) ($_ENV['TAIFA_API_KEY'] ?? getenv('TAIFA_API_KEY'))),
    'sender_name' => trim((string) ($_ENV['TAIFA_SENDER_NAME'] ?? getenv('TAIFA_SENDER_NAME'))),
];
