<?php

namespace App\Services;

use App\Core\Application;
use App\Core\Database;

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
            self::log('SKIPPED template missing or inactive: '.preg_replace('/[^a-z0-9_]/i', '', $key));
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
            self::log('SKIPPED gateway not configured');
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
        $error = curl_errno($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode((string) $response, true);
        $first = is_array($result) ? ($result[0] ?? $result) : null;
        $code = $first['status_code'] ?? null;
        $status = is_int($code) || (is_string($code) && preg_match('/^[0-9]{1,6}$/D', $code))
            ? (string) $code : 'unknown';
        $ok = !$error && $http >= 200 && $http < 300 && $status === '1000';
        self::log(($ok ? 'ACCEPTED' : 'FAILED')." http=$http curl=$error status=$status");

        return $ok;
    }

    public static function localMobile(string $phone): string
    {
        $phone = trim($phone);
        $digits = preg_replace('/[\s()-]/', '', $phone);
        return preg_match('/^7[0-9]{8}$/D', $digits) ? '0'.$digits : $phone;
    }

    /** Taifa Mobile accepts 07xx/01xx/254xxx — normalize to 254xxxxxxxxx since that's what it returns anyway. */
    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D/', '', $phone);

        if (str_starts_with($phone, '0')) {
            return '254' . substr($phone, 1);
        }

        return $phone;
    }

    // Messages can contain login codes and credentials. Never log raw requests or responses.
    private static function log(string $status): void
    {
        $directory = BASE_PATH.'/storage/logs';
        $line = sprintf("[%s] %s\n", date('c'), $status);
        if ((!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory))
            || @file_put_contents($directory.'/sms.log', $line, FILE_APPEND | LOCK_EX) === false) {
            error_log('SMS '.$status);
        }
    }
}
