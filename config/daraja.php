<?php

/**
 * Safaricom Daraja (M-Pesa STK Push) settings.
 * Not configured yet — set these in .env to enable live payments.
 * Until then, Daraja::isConfigured() returns false and bookings fall back to "Pay at office (cash)".
 */

return [
    'env' => $_ENV['DARAJA_ENV'] ?? 'sandbox', // sandbox | production
    'consumer_key' => $_ENV['DARAJA_CONSUMER_KEY'] ?? '',
    'consumer_secret' => $_ENV['DARAJA_CONSUMER_SECRET'] ?? '',
    'shortcode' => $_ENV['DARAJA_SHORTCODE'] ?? '',
    'passkey' => $_ENV['DARAJA_PASSKEY'] ?? '',
    'callback_url' => $_ENV['DARAJA_CALLBACK_URL'] ?? '',
];
