<?php
namespace App\Policies;

use PDO;

final class Frontdesk
{
    public static function active(): bool
    {
        return in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk','conductor'], true);
    }

    public static function checkPublicTicket(string $code, bool $group): void
    {
        if (!self::active()) return;
        $column = $group ? 'group_token' : 'receipt_number';
        $owner = \App\Core\Database::connection()->prepare("SELECT COUNT(*) FROM trip_passengers
            WHERE {$column}=? HAVING COUNT(*)=SUM(IF(created_by=? AND channel='office',1,0))");
        $owner->execute([$code, $_SESSION['admin_id']]);
        if (!$owner->fetchColumn()) {
            http_response_code(404);
            exit('Ticket not found.');
        }
    }

    public static function allows(PDO $db, string $path, int $seller, int $office): bool
    {
        if ($seller <= 0) return false;
        if (in_array($path,['/admin/find-code','/admin/notifications','/admin/notifications/poll',
            '/admin/notifications/delete','/admin/profile','/admin/profile/photo'],true)) return true;
        if (($_SESSION['admin_account_type'] ?? '') === 'conductor') {
            if (in_array($path, ['/admin/conductor','/admin/conductor/trips','/admin/dashboard',
                '/admin/reports','/admin/reports/daily.csv','/admin/parcels','/admin/preview/exit'],true)) return true;
            if (preg_match('~^/admin/conductor/(?:trip/([0-9]+)|passenger/([0-9]+)/boarded)$~D',$path,$match)) {
                $condition = isset($match[2]) ? 't.id=(SELECT trip_id FROM trip_passengers WHERE id=?)' : 't.id=?';
                $assigned = $db->prepare("SELECT 1 FROM trips t JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND t.travel_date=CURDATE() AND $condition");
                $assigned->execute([$seller,$match[2] ?? $match[1]]);
                return (bool)$assigned->fetchColumn();
            }
            if (!in_array($path,['/admin/parcels/send','/admin/parcels/receive','/admin/parcels/waiting'],true)
                && !preg_match('~^/admin/(?:receipt/parcel/[0-9]+|parcels/[0-9]+/pickup)$~D',$path)) return false;
        }
        if (in_array($path,['/admin/my-expenses','/admin/passenger-suggestions'],true)) return true;
        if (in_array($path, [
            '/admin/dashboard', '/admin/bookings', '/admin/travel-list', '/admin/tickets',
            '/admin/reports', '/admin/reports/daily.csv', '/admin/reports/sales/confirm',
            '/admin/extra-sales', '/admin/parcels', '/admin/parcels/send', '/admin/preview/exit',
        ], true)) return true;

        if (in_array($path, ['/admin/parcels/receive', '/admin/parcels/waiting'], true)) return $office > 0;
        if (preg_match('~^/admin/bookings/trip/[0-9]+(?:/(?:add|lock-seats))?$~D', $path)) return true;

        if (preg_match('~^/admin/(?:receipt/ticket/([0-9]+)|bookings/passenger/([0-9]+)/(?:transfer|notify|collect-payment))$~D', $path, $m)) {
            $query = $db->prepare("SELECT 1 FROM trip_passengers WHERE id=? AND created_by=? AND channel='office'");
            $query->execute([$m[2] ?? $m[1], $seller]);
        } elseif (preg_match('~^/admin/receipt/parcel/([0-9]+)$~D', $path, $m)) {
            $query = $db->prepare('SELECT 1 FROM parcels WHERE id=? AND recorded_by=?');
            $query->execute([$m[1], $seller]);
        } elseif ($office && preg_match('~^/admin/parcels/([0-9]+)/pickup$~D', $path, $m)) {
            $query = $db->prepare("SELECT 1 FROM parcels WHERE id=? AND destination_office_id=? AND status='arrived'");
            $query->execute([$m[1], $office]);
        } else {
            return false;
        }
        return (bool) $query->fetchColumn();
    }
}
