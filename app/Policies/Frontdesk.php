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
        // Conductor portal: the trip(s) on the bus they're crewing (including
        // one that's run past its departure time and still needs closing
        // out), its passenger manifest (board/absent/alighted, collect an
        // outstanding fare, view a ticket) and its parcels (load/arrive, view
        // a receipt) — plus the common whitelist above. Not scoped to today
        // only, since an overdue trip from a past date must stay workable.
        if (($_SESSION['admin_account_type'] ?? '') === 'conductor') {
            if (in_array($path, ['/admin/conductor','/admin/conductor/passengers','/admin/conductor/parcels',
                '/admin/conductor/passengers/bulk','/admin/my-expenses','/admin/preview/exit'], true)) return true;
            if (preg_match('~^/admin/conductor/trip/([0-9]+)(?:/(?:departed|arrived))?$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM trips t JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND t.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            if (preg_match('~^/admin/conductor/passenger/([0-9]+)/(?:boarded|alighted|absent)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM trip_passengers tp
                    JOIN trips t ON t.id=tp.trip_id JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND tp.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            if (preg_match('~^/admin/conductor/parcel/([0-9]+)/(?:loaded|arrived)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM parcels p
                    JOIN trips t ON t.id=p.trip_id JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND p.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            if (preg_match('~^/admin/receipt/ticket/([0-9]+)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM trip_passengers tp
                    JOIN trips t ON t.id=tp.trip_id JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND tp.id=?");
                $assigned->execute([$seller, $m[1]]);
                return (bool) $assigned->fetchColumn();
            }
            if (preg_match('~^/admin/receipt/parcel/([0-9]+)$~D', $path, $m)) {
                $assigned = $db->prepare("SELECT 1 FROM parcels p
                    JOIN trips t ON t.id=p.trip_id JOIN buses b ON b.id=t.bus_id
                    JOIN staff_members s ON s.id=b.crew_staff_id
                    WHERE s.admin_user_id=? AND p.id=?");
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
            '/admin/reports/parcel-counter-wise', '/admin/reports/my-sales', '/admin/reports/parcel-agent-sales',
            '/admin/reports/parcel-agent-sales.csv', '/admin/reports/travel', '/admin/reports/parcel-manifest',
            '/admin/finances', '/admin/finances/export.xlsx',
            '/admin/manifest/assign-vehicle', '/admin/parcels/dispatch',
            '/admin/travel-list/trip.xlsx', '/admin/reports/parcel-manifest.xlsx',
        ], true)) return true;
        if (preg_match('~^/admin/parcels/item-prices/[0-9]+/delete$~D', $path)) return true;
        if (preg_match('~^/admin/staff-seats/[0-9]+/delete$~D', $path)) return true;
        if (preg_match('~^/admin/reports/manifest/(?:[0-9]+|find)$~D', $path)) return true;

        if (in_array($path, ['/admin/parcels/receive', '/admin/parcels/waiting'], true)) return $office > 0;
        // Downloads from the trip's own Travel List / Passenger Manifest page
        // (Excel manifest, parcel manifest, boarding sheet) — same trips
        // viewing that page already gives a front desk account access to.
        if (preg_match('~^/admin/bookings/trip/[0-9]+(?:/(?:add|lock-seats|manifest\.xlsx|parcel-manifest\.xlsx))?$~D', $path)) return true;

        // Printing a ticket is global — any frontdesk account, at any
        // office, can print or reprint any passenger's ticket. Not scoped to
        // the selling agent or even the trip's own office.
        if (preg_match('~^/admin/receipt/ticket/([0-9]+)$~D', $path)) {
            return true;
        }

        // Viewing a booking's details is global too — the manifest's "View
        // Booking" action must work for any passenger on any trip, not just
        // ones this agent sold or this agent's own office.
        if (preg_match('~^/admin/bookings/ticket/([0-9]+)$~D', $path)) {
            return true;
        }

        // Printing a parcel's receipt is global — any frontdesk account, at
        // any office, can print or reprint it. Not scoped to the agent who
        // recorded it or either office on the waybill.
        if (preg_match('~^/admin/receipt/parcel/([0-9]+)$~D', $path)) {
            return true;
        }

        // Working a booking (transfer, swap, collect a balance, edit pickup)
        // is global too — any frontdesk account can act on any office-sold
        // booking, not just the ones they personally sold.
        if (preg_match('~^/admin/bookings/passenger/([0-9]+)/(?:transfer|notify|collect-payment|update|edit-pickup|swap|cancel-request)$~D', $path, $m)) {
            $query = $db->prepare("SELECT 1 FROM trip_passengers WHERE id=? AND channel='office'");
            $query->execute([$m[1]]);
        } elseif (preg_match('~^/admin/parcels/([0-9]+)(?:/lost|/cancel)?$~D', $path, $m)) {
            // Global too — any frontdesk account can view or act on any
            // parcel, not just ones they recorded or their own office's.
            $query = $db->prepare('SELECT 1 FROM parcels WHERE id=?');
            $query->execute([$m[1]]);
        } elseif (preg_match('~^/admin/parcels/([0-9]+)/pickup$~D', $path, $m)) {
            $query = $db->prepare("SELECT 1 FROM parcels WHERE id=? AND status='arrived'");
            $query->execute([$m[1]]);
        } else {
            return false;
        }
        return (bool) $query->fetchColumn();
    }
}
