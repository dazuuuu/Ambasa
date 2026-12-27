<?php

namespace App\Services;

use PDO;
use PDOException;

/**
 * Runs the SQL files in database/migrations/ straight off the live schema —
 * there is no migrations-log table. "Pending" is decided by checking the
 * database itself (does this column/table/index already exist?), so the
 * Update page always reflects the live server, never a record that can get
 * out of sync with it.
 */
final class MigrationRunner
{
    private const DIR = __DIR__ . '/../../database/migrations';

    // Errors MySQL raises for something that's already there — safe to treat
    // as "already applied" rather than a real failure.
    private const BENIGN_CODES = ['1060', '1061', '1050', '1091', '1068', '1826', '1062'];

    public static function files(): array
    {
        $files = glob(self::DIR . '/*.sql') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }

    private static function statements(string $sql): array
    {
        // Strip whole comment lines first — a '--' comment can itself contain a
        // semicolon (prose like "per passenger; it is priced..."), which would
        // otherwise split a statement in half before it ever reaches the DB.
        $lines = array_filter(explode("\n", $sql), fn($line) => !str_starts_with(trim($line), '--'));
        $sql = implode("\n", $lines);
        $parts = array_filter(array_map('trim', explode(';', $sql)));
        return array_values(array_filter($parts, fn($s) => $s !== ''));
    }

    // Recognizes the handful of DDL shapes this project's migrations use.
    // Returns null (unknown) for anything else, so it gets attempted and its
    // real result — success, or a benign "already there" error — decides it.
    private static function alreadyApplied(PDO $db, string $stmt): ?bool
    {
        if (preg_match('/^ALTER TABLE `?(\w+)`?\s+ADD COLUMN(?:\s+IF NOT EXISTS)?\s+`?(\w+)`?/i', $stmt, $m)) {
            return self::columnExists($db, $m[1], $m[2]);
        }
        if (preg_match('/^ALTER TABLE `?(\w+)`?\s+ADD\s+(?:UNIQUE\s+)?(?:KEY|INDEX)(?:\s+IF NOT EXISTS)?\s+`?(\w+)`?/i', $stmt, $m)) {
            return self::indexExists($db, $m[1], $m[2]);
        }
        if (preg_match('/^ALTER TABLE `?(\w+)`?\s+DROP\s+(?:INDEX|KEY)(?:\s+IF EXISTS)?\s+`?(\w+)`?/i', $stmt, $m)) {
            return !self::indexExists($db, $m[1], $m[2]);
        }
        if (preg_match('/^CREATE TABLE(?:\s+IF NOT EXISTS)?\s+`?(\w+)`?/i', $stmt, $m)) {
            return self::tableExists($db, $m[1]);
        }
        if (preg_match('/^ALTER TABLE `?(\w+)`?\s+MODIFY(?:\s+COLUMN)?\s+`?(\w+)`?\s+[^,]*?\bNULL\b(?!\s+DEFAULT)/i', $stmt, $m)
            && !preg_match('/\bNOT\s+NULL\b/i', $stmt)) {
            return !self::columnIsNotNull($db, $m[1], $m[2]);
        }
        return null;
    }

    private static function columnIsNotNull(PDO $db, string $table, string $column): bool
    {
        $stmt = $db->prepare('SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $stmt->execute([$table, $column]);
        return $stmt->fetchColumn() === 'NO';
    }

    private static function columnExists(PDO $db, string $table, string $column): bool
    {
        $stmt = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $stmt->execute([$table, $column]);
        return (bool) $stmt->fetchColumn();
    }

    private static function indexExists(PDO $db, string $table, string $index): bool
    {
        $stmt = $db->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
        $stmt->execute([$table, $index]);
        return (bool) $stmt->fetchColumn();
    }

    private static function tableExists(PDO $db, string $table): bool
    {
        $stmt = $db->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    }

    // Migration files with at least one statement the live schema check can
    // confirm is actually missing. A statement whose shape isn't recognized
    // (INSERT, UPDATE, MODIFY COLUMN, ...) can't be verified either way, so
    // it never marks a file "pending" on its own — Update still attempts it
    // when run, relying on its own guard (WHERE NOT EXISTS, a deterministic
    // UPDATE) or a benign duplicate error to make re-running it harmless.
    public static function pending(PDO $db): array
    {
        $pending = [];
        foreach (self::files() as $file) {
            foreach (self::statements((string) file_get_contents($file)) as $stmt) {
                if (self::alreadyApplied($db, $stmt) === false) {
                    $pending[] = basename($file);
                    break;
                }
            }
        }
        return $pending;
    }

    public static function run(PDO $db): array
    {
        $log = [];
        foreach (self::files() as $file) {
            $name = basename($file);
            foreach (self::statements((string) file_get_contents($file)) as $stmt) {
                if (self::alreadyApplied($db, $stmt) === true) {
                    continue;
                }
                try {
                    $db->exec($stmt);
                    $log[] = "{$name}: applied";
                } catch (PDOException $e) {
                    $code = (string) ($e->errorInfo[1] ?? '');
                    if (in_array($code, self::BENIGN_CODES, true)) {
                        $log[] = "{$name}: already applied";
                        continue;
                    }
                    $log[] = "{$name}: FAILED — " . $e->getMessage();
                    return $log;
                }
            }
        }
        return $log;
    }
}
