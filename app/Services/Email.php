<?php

namespace App\Services;

/**
 * Minimal mail sender. No SMTP/API credentials are configured yet, so
 * send() just logs to storage/logs/email.log and returns false — the
 * message is never lost, it just isn't delivered until a real provider is
 * wired in (the same pattern Sms::send() uses).
 */
class Email
{
    public static function isConfigured(): bool
    {
        return false;
    }

    public static function send(string $to, string $subject, string $body): bool
    {
        $line = sprintf("[%s] NOT SENT — no mail provider configured -> %s | %s | %s\n", date('c'), $to, $subject, $body);
        @file_put_contents(BASE_PATH . '/storage/logs/email.log', $line, FILE_APPEND);

        return false;
    }
}
