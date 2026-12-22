<?php
namespace App\Services;

use PDO;

final class ActivityLog
{
    // Logging must never break the actual request, even if the table is
    // momentarily unavailable (e.g. mid-migration) — so every failure is swallowed.
    public static function record(PDO $pdo, ?int $adminId, ?string $adminName, ?string $accountType,
        string $method, string $path, ?string $summary = null): void
    {
        try {
            $pdo->prepare(
                'INSERT INTO activity_logs (admin_id, admin_name, account_type, method, path, summary) VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([$adminId, $adminName, $accountType, $method, $path, $summary]);
        } catch (\Throwable $e) {
            // Swallow — a logging failure must never surface to the user.
        }
    }

    public static function search(PDO $pdo, string $from, string $to, int $adminId, string $query, int $page): array
    {
        $page = max(1, min(100000, $page));
        $where = ['created_at BETWEEN ? AND ?'];
        $params = [$from . ' 00:00:00', $to . ' 23:59:59'];
        if ($adminId) {
            $where[] = 'admin_id = ?';
            $params[] = $adminId;
        }
        if ($query !== '') {
            $where[] = '(path LIKE ? OR summary LIKE ? OR admin_name LIKE ?)';
            $like = '%' . $query . '%';
            array_push($params, $like, $like, $like);
        }
        $sql = 'SELECT * FROM activity_logs WHERE ' . implode(' AND ', $where)
            . ' ORDER BY id DESC LIMIT 51 OFFSET ' . (($page - 1) * 50);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function staffList(PDO $pdo): array
    {
        return $pdo->query('SELECT id, name FROM admin_users ORDER BY name')->fetchAll();
    }
}
