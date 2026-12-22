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
            '/admin/notifications/delete','/admin/profile','/admin/profile/photo','/admin/credentials'],true)) return true;
        // Conductor portal: today's trip(s) on the bus they're crewing, the
        // passenger manifest (tick boarded/alighted) and the parcels riding
        // on that trip (tick loaded/arrived) — plus the common whitelist above.
        if (($_SESSION['admin_account_type'] ?? '') === 'conductor') {
            if (in_array($path, ['/admin/conductor','/admin/conductor/passengers','/admin/conductor/parcels',
                '/admin/my-expenses','/admin/preview/exit'], true)) return true;
            if (preg_match('~^/admin/conductor/trip/([0-9]+)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM trips t JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND t.travel_date=CURDATE() AND t.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            if (preg_match('~^/admin/conductor/passenger/([0-9]+)/(?:boarded|alighted)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM trip_passengers tp
                    JOIN trips t ON t.id=tp.trip_id JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND t.travel_date=CURDATE() AND tp.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            if (preg_match('~^/admin/conductor/parcel/([0-9]+)/(?:loaded|arrived)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM parcels p
                    JOIN trips t ON t.id=p.trip_id JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND t.travel_date=CURDATE() AND p.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            return false;
        }
        if (in_array($path,['/admin/my-expenses','/admin/passenger-suggestions','/admin/online-approvals'],true)) return true;
        if (preg_match('~^/admin/online-approvals/[A-Za-z0-9]+/(?:approve|reject)$~D', $path)) {
            $group = substr($path, strlen('/admin/online-approvals/'));
            $group = substr($group, 0, strpos($group, '/'));
            $query = $db->prepare("SELECT 1 FROM trip_passengers tp JOIN trips t ON t.id=tp.trip_id
                WHERE tp.group_token=? AND t.office_id=?");
            $query->execute([$group, $office]);
            return $office > 0 && (bool) $query->fetchColumn();
        }
        if (in_array($path, [
            '/admin/dashboard', '/admin/bookings', '/admin/travel-list', '/admin/tickets',
            '/admin/reports', '/admin/reports/daily.csv', '/admin/reports/sales/confirm',
            '/admin/luggage', '/admin/parcels', '/admin/parcels/send', '/admin/preview/exit',
            '/admin/staff-seats', '/admin/booking-list', '/admin/parcels/item-prices', '/admin/reports/menu',
            '/admin/reports/manifest-trips', '/admin/reports/ticket-teller', '/admin/reports/parcel-items',
            '/admin/reports/parcel-dispatched', '/admin/reports/parcel-received', '/admin/reports/parcel-collection',
            '/admin/reports/parcel-counter-wise', '/admin/reports/my-sales',
        ], true)) return true;
        if (preg_match('~^/admin/parcels/item-prices/[0-9]+/delete$~D', $path)) return true;
        if (preg_match('~^/admin/staff-seats/[0-9]+/delete$~D', $path)) return true;

        if (in_array($path, ['/admin/parcels/receive', '/admin/parcels/waiting'], true)) return $office > 0;
        if (preg_match('~^/admin/bookings/trip/[0-9]+(?:/(?:add|lock-seats))?$~D', $path)) return true;

        if (preg_match('~^/admin/(?:receipt/ticket/([0-9]+)|bookings/ticket/([0-9]+)|bookings/passenger/([0-9]+)/(?:transfer|notify|collect-payment|update|edit-pickup))$~D', $path, $m)) {
            $id = array_values(array_filter([$m[1] ?? '', $m[2] ?? '', $m[3] ?? ''], fn($v) => $v !== ''))[0];
            $query = $db->prepare("SELECT 1 FROM trip_passengers WHERE id=? AND created_by=? AND channel='office'");
            $query->execute([$id, $seller]);
        } elseif (preg_match('~^/admin/(?:receipt/parcel/([0-9]+)|parcels/([0-9]+)(?:/lost)?)$~D', $path, $m)) {
            $id = array_values(array_filter([$m[1] ?? '', $m[2] ?? ''], fn($v) => $v !== ''))[0];
            $query = $db->prepare('SELECT 1 FROM parcels WHERE id=? AND recorded_by=?');
            $query->execute([$id, $seller]);
        } elseif ($office && preg_match('~^/admin/parcels/([0-9]+)/pickup$~D', $path, $m)) {
            $query = $db->prepare("SELECT 1 FROM parcels WHERE id=? AND destination_office_id=? AND status='arrived'");
            $query->execute([$m[1], $office]);
        } else {
            return false;
        }
        return (bool) $query->fetchColumn();
    }
}
