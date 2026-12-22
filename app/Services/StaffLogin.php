<?php
namespace App\Services;

use PDO;

final class StaffLogin
{
    // Frontdesk/conductor accounts specifically — used by the PIN-reset and
    // first-login credential flows, which only ever apply to PIN accounts.
    public const ELIGIBLE = "role = 'admin' AND status = 'active' AND pin_hash IS NOT NULL
        AND (account_type IS NULL OR account_type IN ('frontdesk','conductor'))";

    // Every account type that signs in on the one shared login page —
    // everything except superadmin, which stays on its own unlinked page.
    public const ELIGIBLE_ALL = "status = 'active' AND role != 'superadmin'
        AND (account_type IS NULL OR account_type IN ('frontdesk','manager','admin','conductor'))";

    public static function pinMessage(string $name, string $pin): string
    {
        $username = preg_split('/\s+/u', trim($name))[0];
        return "Ambasa Liner\nUsername: $username\nTemporary PIN: $pin\n"
            . "Use PIN as password at https://ambasaliners.com/staff/login then choose a new PIN. Keep it private.";
    }

    // Deterministic, unique sign-in name generated from a person's first
    // name — e.g. "John Omondi" -> "john", or "john2" if "john" is taken.
    public static function generateUsername(PDO $db, string $name, int $excludeId = 0): string
    {
        $first = preg_split('/\s+/u', trim($name))[0] ?? '';
        $base = mb_strtolower(preg_replace('/[^a-z0-9]/i', '', $first));
        if ($base === '') $base = 'user';
        $candidate = $base;
        $check = $db->prepare('SELECT id FROM admin_users WHERE username = ? AND id != ?');
        $n = 1;
        while (true) {
            $check->execute([$candidate, $excludeId]);
            if (!$check->fetchColumn()) return $candidate;
            $n++;
            $candidate = $base . $n;
        }
    }

    public static function accepts(array $account, string $secret): bool
    {
        if (preg_match('/^[0-9]{6}$/D', $secret)) {
            $hash = $account['pin_hash'] ?? null;
            return $hash !== null && password_verify($secret, $hash);
        }
        $hash = $account['password_hash'] ?? null;
        return $hash !== null && empty($account['must_change_password']) && strlen($secret) >= 8
            && strlen($secret) <= 72 && !str_contains($secret, "\0")
            && password_verify($secret, $hash);
    }

    // Matches, in order: the stored `username` column (exact), the account's
    // email (exact), or — only for accounts with no stored username yet —
    // any single word of their name (the original behaviour). A PIN-only
    // keypad login passes $identifier as null. A shared match across more
    // than one account is treated as no match, never the first one found.
    public static function find(iterable $accounts, ?string $identifier, string $secret): ?array
    {
        if ($identifier === null && !preg_match('/^[0-9]{6}$/D', $secret)) return null;
        $lower = null;
        $hasSpace = false;
        if ($identifier !== null) {
            $lower = mb_strtolower(trim($identifier));
            if ($lower === '') return null;
            $hasSpace = (bool) preg_match('/\s/u', $lower);
            if ($hasSpace && !str_contains($lower, '@')) return null;
        }

        $match = null;
        foreach ($accounts as $account) {
            if ($lower !== null) {
                $usernameCol = $account['username'] !== null ? mb_strtolower($account['username']) : null;
                $emailCol = $account['email'] !== null ? mb_strtolower($account['email']) : null;
                $nameWords = preg_split('/\s+/u', mb_strtolower($account['name']));
                $matches = ($usernameCol !== null && $usernameCol === $lower)
                    || ($emailCol !== null && $emailCol === $lower)
                    || ($usernameCol === null && !$hasSpace && in_array($lower, $nameWords, true));
                if (!$matches) continue;
            }
            if (!self::accepts($account, $secret)) continue;
            if ($match !== null) return null;
            $match = $account;
        }
        return $match;
    }
}
