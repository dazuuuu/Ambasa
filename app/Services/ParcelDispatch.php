<?php
namespace App\Services;

use PDO;

/**
 * The "Dispatch" action screen — separate from the Parcel Dispatched/Received
 * reports, which only look back at what already happened. This is where a
 * batch of recorded-but-not-yet-moving parcels gets physically handed to a
 * vehicle, either an existing passenger trip or a standalone cargo van run.
 */
final class ParcelDispatch
{
    public static function pending(PDO $db, ?int $sendingOffice, ?int $receivingOffice, string $from, string $to): array
    {
        $where = ["p.status = 'in_transit'", 'p.driver_received_at IS NULL', 'DATE(p.created_at) BETWEEN ? AND ?'];
        $params = [$from, $to];
        if ($sendingOffice) { $where[] = 'p.origin_office_id = ?'; $params[] = $sendingOffice; }
        if ($receivingOffice) { $where[] = 'p.destination_office_id = ?'; $params[] = $receivingOffice; }

        $stmt = $db->prepare(
            "SELECT p.*, oo.name AS origin_name, do.name AS destination_name
             FROM parcels p
             LEFT JOIN offices oo ON oo.id = p.origin_office_id
             LEFT JOIN offices do ON do.id = p.destination_office_id
             WHERE " . implode(' AND ', $where) . ' ORDER BY p.created_at ASC'
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    // Marks the chosen parcels as handed to a vehicle and texts both the
    // sender and the recipient — either side may be waiting to hear it
    // actually left, and the recipient especially needs to know it's coming.
    public static function dispatch(PDO $db, array $parcelIds, string $mode, int $vehicleId, int $staffId): array
    {
        $parcelIds = array_values(array_unique(array_filter(array_map('intval', $parcelIds))));
        if (!$parcelIds || !in_array($mode, ['trip', 'van'], true) || !$vehicleId) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($parcelIds), '?'));
        $stmt = $db->prepare(
            "SELECT p.*, oo.name AS origin_name, do.name AS destination_name
             FROM parcels p
             LEFT JOIN offices oo ON oo.id = p.origin_office_id
             LEFT JOIN offices do ON do.id = p.destination_office_id
             WHERE p.id IN ($placeholders) AND p.driver_received_at IS NULL"
        );
        $stmt->execute($parcelIds);
        $parcels = $stmt->fetchAll();
        if (!$parcels) return [];

        $column = $mode === 'trip' ? 'trip_id' : 'dispatched_bus_id';
        $update = $db->prepare("UPDATE parcels SET {$column} = :vehicle, driver_received_at = NOW(), conductor_loaded_by = :staff WHERE id = :id");
        foreach ($parcels as $p) {
            $update->execute(['vehicle' => $vehicleId, 'staff' => $staffId, 'id' => $p['id']]);
            $route = ($p['origin_name'] ?: $p['origin']) . ' to ' . ($p['destination_name'] ?: $p['destination']);
            if (!empty($p['sender_phone'])) {
                Sms::send($p['sender_phone'], "Ambasa Liner: your parcel {$p['parcel_code']} has been dispatched, {$route}. {$p['recipient_name']} will be notified when it arrives.");
            }
            if (!empty($p['recipient_phone'])) {
                Sms::send($p['recipient_phone'], "Ambasa Liner: a parcel ({$p['parcel_code']}) from {$p['sender_name']} is on its way to you, {$route}. We'll notify you when it's ready for collection.");
            }
        }
        return $parcels;
    }
}
