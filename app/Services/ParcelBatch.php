<?php
namespace App\Services;

use DomainException;
use PDO;

final class ParcelBatch
{
    // Bound the number of form fields per submission.
    public const MAX_ITEMS = 100;

    public static function prepare(array $data, bool $livePrompt=false): array
    {
        $quantity = filter_var($data['quantity'] ?? 1,FILTER_VALIDATE_INT);
        $more = $data['additional'] ?? [];
        if (!$quantity || $quantity<1 || $quantity>self::MAX_ITEMS || !is_array($more)
            || !array_is_list($more) || count($more)!==$quantity-1) {
            throw new DomainException('Complete one set of details for each parcel.');
        }
        $items = [];
        $total = 0;
        foreach ([$data,...$more] as $index=>$row) {
            $number = $index+1;
            $name = is_string($row['item_name'] ?? null) ? trim($row['item_name']) : '';
            $pack = is_string($row['packaging_type'] ?? null) ? trim($row['packaging_type']) : '';
            $cost = ParcelPrice::parse($row['cost'] ?? null);
            if ($name==='' || mb_strlen($name)>191) throw new DomainException("Enter a name for parcel $number.");
            if ($pack==='' || mb_strlen($pack)>100) throw new DomainException("Describe the packaging for parcel $number.");
            if ($cost===null) throw new DomainException("Enter a valid price for parcel $number.");
            $cents = (int)round($cost*100);
            $total += $cents;
            $items[] = ['item_name'=>$name,'packaging_type'=>$pack,'cost'=>$cost];
        }
        $method = $data['payment_method'] ?? 'cash';
        if (!in_array($method,['cash','mpesa'],true)) throw new DomainException('Select a payment method.');
        $reference = $method==='mpesa' && !$livePrompt ? ManualMpesa::reference($data) : null;
        if ($method==='mpesa' && $livePrompt && $total%100) throw new DomainException('The M-Pesa total must be in whole shillings.');
        $paid = $method==='cash' ? ($data['amount_paid'] ?? '0') : '0';
        if ($paid==='') $paid='0';
        if (!is_string($paid) || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$paid)) throw new DomainException('Enter a valid amount paid.');
        $left = $reference!==null ? $total : (int)round($paid*100);
        if ($left>$total) throw new DomainException('Amount paid cannot exceed the total sending cost.');
        foreach ($items as &$item) {
            $cents = (int)round($item['cost']*100);
            $applied = min($left,$cents);
            $left -= $applied;
            $item['amount_paid'] = $applied/100;
            $item['payment_status'] = $applied===$cents ? 'paid' : 'pending';
        }
        unset($item);
        return ['items'=>$items,'total'=>$total/100,'method'=>$method,'reference'=>$reference];
    }

    public static function save(PDO $db,array $batch,array $shared): array
    {
        $insert = $db->prepare('INSERT INTO parcels
            (parcel_code, receipt_number, origin_office_id, destination_office_id, trip_id, origin, destination,
             item_name, packaging_type, quantity, cost, sender_name, sender_id_number, sender_phone,
             recipient_name, recipient_id_number, recipient_phone, payment_method, payment_status, amount_paid, recorded_by, payment_reference)
         VALUES
            (:code, :receipt, :origin_office_id, :destination_office_id, :trip_id, :origin, :destination,
             :item_name, :packaging_type, 1, :cost, :sender_name, :sender_id, :sender_phone,
             :recipient_name, :recipient_id, :recipient_phone, :payment_method, :payment_status, :amount_paid, :recorded_by, :payment_reference)');
        $saved = [];
        $db->beginTransaction();
        try {
            foreach ($batch['items'] as $item) {
                $item['code'] = generate_parcel_code();
                $item['receipt'] = generate_receipt_number();
                $insert->execute($item + $shared + ['payment_method'=>$batch['method'],'payment_reference'=>$batch['reference']]);
                $item['id'] = (int)$db->lastInsertId();
                $saved[] = $item;
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return $saved;
    }
}
