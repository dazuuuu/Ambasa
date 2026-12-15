<?php

namespace App\Services;

use App\Core\Application;
use App\Core\Database;

/**
 * SMS sender (Taifa Mobile Ltd REST API). Inactive until TAIFA_API_KEY and
 * TAIFA_SENDER_NAME are set in .env — see config/sms.php. Until then,
 * send() logs the message to storage/logs/sms.log and returns false
 * instead of actually sending.
 */
class Sms
{
    private const ENDPOINT = 'https://api.taifamobile.co.ke/v2/sms/sendsms';

    public static function isConfigured(): bool
    {
        return Application::config('sms.api_key') !== '' && Application::config('sms.sender_name') !== '';
    }

    /**
     * Render a stored SMS template (by key) with {placeholder} => value
     * substitutions and send it. Falls back to logging a warning and doing
     * nothing if the template is missing or inactive, since templates are
     * meant to always exist (seeded by migration) but may be edited.
     */
    public static function sendTemplate(string $key, string $phone, array $vars): bool
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT body FROM sms_templates WHERE template_key = :key AND is_active = 1');
        $stmt->execute(['key' => $key]);
        $template = $stmt->fetchColumn();

        if ($template === false) {
            self::log($phone, "[missing template: {$key}]", 'NOT SENT — template missing or inactive');
            return false;
        }

        $message = $template;
        foreach ($vars as $name => $value) {
            $message = str_replace('{' . $name . '}', (string) $value, $message);
        }

        return self::send($phone, $message);
    }

    public static function send(string $phone, string $message): bool
    {
        if (!self::isConfigured()) {
            self::log($phone, $message, 'NOT SENT — SMS gateway not configured');
            return false;
        }

        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'h_api_key: ' . Application::config('sms.api_key'),
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode([
                'sender_name' => Application::config('sms.sender_name'),
                'mobile' => self::normalizePhone($phone),
                'message' => $message,
            ]),
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        $curlOk = curl_errno($ch) === 0;
        curl_close($ch);

        $result = $curlOk ? json_decode((string) $response, true) : null;
        $first = is_array($result) ? ($result[0] ?? $result) : null;
        $ok = $curlOk && is_array($first) && ($first['status_code'] ?? '') === '1000';

        self::log($phone, $message, $ok ? 'SENT' : 'FAILED: ' . $response);

        return $ok;
    }

    /** Taifa Mobile accepts 07xx/01xx/254xxx — normalize to 254xxxxxxxxx since that's what it returns anyway. */
    private static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '0')) {
            return '254' . substr($phone, 1);
        }

        return $phone;
    }

    private static function log(string $phone, string $message, string $status): void
    {
        $line = sprintf("[%s] %s -> %s | %s\n", date('c'), $status, $phone, $message);
        @file_put_contents(BASE_PATH . '/storage/logs/sms.log', $line, FILE_APPEND);
    }
}
