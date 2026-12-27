<?php
namespace App\Services;

use PDO;

final class StaffRecords
{
    public static function receive(PDO $db, int $id, int $receiver): bool
    {
        $update = $db->prepare("UPDATE parcels SET status='arrived',received_by=?,received_at=NOW()
            WHERE id=? AND status='in_transit'");
        $update->execute([$receiver,$id]);
        return $update->rowCount() === 1;
    }

    public static function parcels(PDO $db, int $seller, string $mode, int $page): array
    {
        $page = max(1,min(1000000,$page));
        $where = match ($mode) {
            'sent'=>'recorded_by=?',
            'received'=>'received_by=?',
            default=>'(recorded_by=? OR received_by=?)',
        };
        $stmt = $db->prepare("SELECT id,parcel_code,item_name,packaging_type,recipient_name,origin,destination,amount_paid,
            status,created_at,recorded_by,received_by,received_at FROM parcels WHERE $where
            ORDER BY IF(received_by=?,received_at,created_at) DESC,id DESC LIMIT 51 OFFSET ".(($page-1)*50));
        $stmt->execute(array_fill(0,substr_count($where,'?')+1,$seller));
        return $stmt->fetchAll();
    }

    // Exact, read-only operational lookup. No ID documents, payment values or office sales.
    public static function lookup(PDO $db, string $code): array
    {
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9-]{3,40}$/D',$code)) return [];
        // Ticket codes (BTC<n>) and the receipt number are now the same
        // value — a plain string match against receipt_number is enough,
        // no separate row-id heuristic is needed (or safe, since PNR is a
        // parcel reference and could coincidentally collide with a row id).
        $ticket = $db->prepare("SELECT p.passenger_name,p.pnr,p.receipt_number,p.seat_number,p.seat_label,
            COALESCE(NULLIF(p.pickup_point,''),t.origin) origin,
            COALESCE(NULLIF(p.dropoff_point,''),t.destination) destination,t.travel_date,t.departure_time,
            p.payment_status,t.status FROM trip_passengers p JOIN trips t ON t.id=p.trip_id
            WHERE p.payment_status!='failed' AND (p.pnr=? OR p.receipt_number=? OR p.group_token=?)
            ORDER BY p.seat_number");
        $ticket->execute([$code,$code,$code]);
        $rows = $ticket->fetchAll();
        if ($rows) return $rows;
        $parcel = $db->prepare('SELECT parcel_code,origin,destination,item_name,recipient_name,status,created_at
            FROM parcels WHERE parcel_code=? OR receipt_number=? LIMIT 1');
        $parcel->execute([$code,$code]);
        return $parcel->fetchAll();
    }
}
