<?php

/**
 * SMS gateway settings (Taifa Mobile Ltd — api.taifamobile.co.ke). Set
 * TAIFA_API_KEY and TAIFA_SENDER_NAME in .env to enable live SMS. Until
 * then, Sms::send() just logs to storage/logs/sms.log and returns false.
 */

return [
    'api_key' => $_ENV['TAIFA_API_KEY'] ?? '',
    'sender_name' => $_ENV['TAIFA_SENDER_NAME'] ?? '',
];
