<?php

namespace App\Services;

use App\Core\Application;

/**
 * Safaricom Daraja STK Push (Lipa na M-Pesa Online). Inactive until real credentials
 * are set in .env — see config/daraja.php. Until then isConfigured() is false and
 * callers should fall back to "pay at office (cash)".
 */
class Daraja
{
    public static function isConfigured(): bool
    {
        return Application::config('daraja.consumer_key') !== ''
            && Application::config('daraja.consumer_secret') !== ''
            && Application::config('daraja.shortcode') !== ''
            && Application::config('daraja.passkey') !== '';
    }

    private static function baseUrl(): string
    {
        return Application::config('daraja.env') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    private static function accessToken(): ?string
    {
        $key = Application::config('daraja.consumer_key');
        $secret = Application::config('daraja.consumer_secret');

        $ch = curl_init(self::baseUrl() . '/oauth/v1/generate?grant_type=client_credentials');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => "{$key}:{$secret}",
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode((string) $response, true);

        return $data['access_token'] ?? null;
    }

    /**
     * Initiate an STK push to the given phone (format 2547XXXXXXXX) for the given amount.
     * Returns ['ok' => bool, 'checkout_request_id' => string|null, 'error' => string|null]
     */
    public static function stkPush(string $phone, int $amount, string $accountRef, string $description): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'checkout_request_id' => null, 'error' => 'M-Pesa is not configured yet.'];
        }

        $token = self::accessToken();
        if (!$token) {
            return ['ok' => false, 'checkout_request_id' => null, 'error' => 'Could not authenticate with Daraja.'];
        }

        $shortcode = Application::config('daraja.shortcode');
        $passkey = Application::config('daraja.passkey');
        $timestamp = date('YmdHis');
        $password = base64_encode($shortcode . $passkey . $timestamp);

        $payload = [
            'BusinessShortCode' => $shortcode,
            'Password' => $password,
            'Timestamp' => $timestamp,
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => $amount,
            'PartyA' => $phone,
            'PartyB' => $shortcode,
            'PhoneNumber' => $phone,
            'CallBackURL' => Application::config('daraja.callback_url'),
            'AccountReference' => $accountRef,
            'TransactionDesc' => $description,
        ];

        $ch = curl_init(self::baseUrl() . '/mpesa/stkpush/v1/processrequest');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$token}", 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 25,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode((string) $response, true);

        if (isset($data['CheckoutRequestID'])) {
            return ['ok' => true, 'checkout_request_id' => $data['CheckoutRequestID'], 'error' => null];
        }

        return ['ok' => false, 'checkout_request_id' => null, 'error' => $data['errorMessage'] ?? 'STK push failed.'];
    }
}
