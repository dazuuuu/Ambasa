<?php
namespace App\Services;

use PDO;
use DomainException;
use App\Support\BusLayout;

final class ExtraSale
{
    public const TYPES = ['vouchers'=>'Voucher Tickets','cargo'=>'Cargo','upgrades'=>'Upgrade Seats',
        'luggage'=>'Extra Luggage','other'=>'Other Income'];

    public static function record(PDO $db, array $session, array $data): void
    {
        $seller = (int) ($session['admin_id'] ?? 0);
        $role = $session['admin_account_type'] ?? '';
        $type = (string) ($data['category'] ?? '');
        if ($role === 'frontdesk' && $type !== 'luggage') {
            throw new DomainException('Frontdesk can only add luggage to a paid ticket.');
        }
        $amount = (string) ($data['amount'] ?? '');
        $method = (string) ($data['method'] ?? '');
        $ref = $method === 'mpesa' ? strtoupper(trim((string) ($data['reference'] ?? ''))) : null;
        $note = trim((string) ($data['description'] ?? ''));
        $receipt = (string) ($data['receipt'] ?? '');
        if (!$seller || !in_array($role, ['frontdesk','admin','superadmin'], true)
            || !isset(self::TYPES[$type]) || !preg_match('/^[a-f0-9]{24}$/D', $receipt)
            || !preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $amount) || $amount <= 0
            || !in_array($method, ['cash','mpesa'], true) || !$note || mb_strlen($note)>200) {
            throw new DomainException('Choose a category, positive amount, payment method and description.');
        }
        if ($ref !== null && !preg_match('/^[A-Z0-9]{6,32}$/D', $ref)) {
            throw new DomainException('Enter the confirmed M-Pesa transaction code.');
        }
        $db->beginTransaction();
        try {
            $ticket = null;
            if (in_array($type, ['upgrades','luggage'], true)) {
                $lookup = $db->prepare("SELECT p.*, t.status, t.locked_seats, b.seat_layout, COALESCE(b.total_seats,49) AS total_seats
                    FROM trip_passengers p JOIN trips t ON t.id=p.trip_id LEFT JOIN buses b ON b.id=t.bus_id
                    WHERE p.receipt_number=? AND p.payment_status='paid' AND t.status='scheduled'
                    AND p.boarded=0 AND (?=0 OR (p.created_by=? AND p.channel='office')) FOR UPDATE");
                $lookup->execute([trim((string) ($data['ticket'] ?? '')), (int) ($role==='frontdesk'), $seller]);
                $p = $lookup->fetch();
                if (!$p) throw new DomainException('Enter an eligible paid ticket receipt for a passenger who has not boarded.');
                $ticket = $p['id'];
                if ($type === 'upgrades') {
                    $labels = BusLayout::labels(BusLayout::decode($p['seat_layout'], (int) $p['total_seats']));
                    $seat = array_search(strtoupper(trim((string) ($data['seat'] ?? ''))), array_map('strtoupper', $labels), true);
                    if (!$seat || in_array($seat, explode(',', (string) $p['locked_seats']))) {
                        throw new DomainException('Choose a valid unlocked seat label.');
                    }
                    $taken = $db->prepare("SELECT id FROM trip_passengers WHERE trip_id=? AND seat_number=? FOR UPDATE");
                    $taken->execute([$p['trip_id'], $seat]);
                    if ($taken->fetchColumn()) throw new DomainException('This seat is already taken.');
                    $note .= ' (' . $p['seat_number'] . ' → ' . $seat . ')';
                    $db->prepare('UPDATE trip_passengers SET seat_number=?, seat_label=? WHERE id=?')
                        ->execute([$seat, $labels[$seat], $ticket]);
                } else {
                    $db->prepare("UPDATE trip_passengers SET has_luggage=1,
                        luggage_description=LEFT(CONCAT_WS(', ',NULLIF(luggage_description,''),?),255) WHERE id=?")
                        ->execute([$note, $ticket]);
                }
            }
            $db->prepare('INSERT INTO extra_sales (receipt,seller_id,category,ticket_id,description,amount,method,mpesa_reference)
                VALUES (?,?,?,?,?,?,?,?)')->execute([$receipt,$seller,$type,$ticket,$note,$amount,$method,$ref]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            if (($error->errorInfo[1] ?? null) === 1062) throw new DomainException('Duplicate sale, seat or M-Pesa reference. Check your records.');
            throw $error;
        }
    }
}
