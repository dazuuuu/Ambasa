<?php
namespace App\Services;

use DomainException;
use PDO;
use PDOException;

final class MainLocations
{
    public static function names(PDO $db): array
    {
        return $db->query('SELECT name FROM main_locations ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function create(PDO $db, string $input): void
    {
        $name = trim(preg_replace('/\s+/u', ' ', $input) ?? '');
        if ($name === '' || mb_strlen($name) > 100 || mb_strtolower($name) === 'online') {
            throw new DomainException('Enter a town or city of up to 100 characters. Online is reserved for website sales.');
        }
        try {
            $db->prepare('INSERT INTO main_locations (name) VALUES (?)')->execute([$name]);
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) !== 1062) throw $error;
            throw new DomainException('That main location already exists.');
        }
    }

    public static function selected(PDO $db, mixed $input): string
    {
        if (!is_string($input) || $input === '') return '';
        $query = $db->prepare('SELECT name FROM main_locations WHERE name=?');
        $query->execute([$input]);
        return (string)$query->fetchColumn();
    }

    public static function officeReport(PDO $db, int $scope): array
    {
        $tickets = RecordCleanup::TICKETS;
        $query = $db->prepare("SELECT o.id, o.main_location, o.name AS office_name,
                COUNT(IF(p.is_current,1,NULL)) AS passengers, COALESCE(SUM(p.amount_paid),0) AS collected,
                COALESCE((SELECT SUM(amount) FROM expenses WHERE approval_status='approved' AND office_id=o.id),0) AS expenses
            FROM offices o LEFT JOIN trips t ON t.office_id=o.id
            LEFT JOIN $tickets p ON p.trip_id=t.id AND p.payment_status!='failed' AND p.channel='office'
            WHERE ?=0 OR o.id=? GROUP BY o.id,o.main_location,o.name
            ORDER BY o.main_location,o.name,o.id");
        $query->execute([$scope,$scope]);
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return [];
        $online = $db->prepare("SELECT COUNT(IF(p.is_current,1,NULL)) AS passengers, COALESCE(SUM(p.amount_paid),0) AS collected
            FROM $tickets p JOIN trips t ON t.id=p.trip_id JOIN offices o ON o.id=t.office_id
            WHERE p.payment_status!='failed' AND p.channel='online' AND (?=0 OR o.id=?)");
        $online->execute([$scope,$scope]);
        $rows[] = $online->fetch(PDO::FETCH_ASSOC) + [
            'id'=>null, 'main_location'=>'Online', 'office_name'=>'Website', 'expenses'=>0,
        ];
        return $rows;
    }
}
