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
            $itemQty = filter_var($row['item_quantity'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
            $weight = is_numeric($row['weight'] ?? null) ? (float) $row['weight'] : null;
            $deliveredAt = is_string($row['delivered_at'] ?? null) ? trim($row['delivered_at']) : '';
            if ($name==='' || mb_strlen($name)>191) throw new DomainException("Enter a name for parcel $number.");
            if ($pack==='' || mb_strlen($pack)>100) throw new DomainException("Describe the packaging for parcel $number.");
            if ($cost===null) throw new DomainException("Enter a valid price for parcel $number.");
            $cents = (int)round($cost*100);
            $total += $cents;
            $items[] = [
                'item_name'=>$name,'packaging_type'=>$pack,'cost'=>$cost,
                'quantity'=>max(1, min($itemQty, 9999)),'weight'=>$weight,
                'delivered_at_office'=>$deliveredAt !== '' ? mb_substr($deliveredAt,0,100) : null,
            ];
        }
        $method = $data['payment_method'] ?? 'cash';
        if (!in_array($method,['cash','mpesa'],true)) throw new DomainException('Select a payment method.');
        $reference = $method==='mpesa' && !$livePrompt ? ManualMpesa::reference($data) : null;
        $mpesaMode = $method==='mpesa' && !$livePrompt ? ManualMpesa::mode($data) : null;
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
        $atOwnersRisk = !empty($data['at_owners_risk']) ? 1 : 0;
        $description = is_string($data['description'] ?? null) ? trim(mb_substr($data['description'],0,2000)) : '';
        return [
            'items'=>$items,'total'=>$total/100,'method'=>$method,'reference'=>$reference,'mpesa_mode'=>$mpesaMode,
            'at_owners_risk'=>$atOwnersRisk,'description'=>$description !== '' ? $description : null,
        ];
    }

    public static function save(PDO $db,array $batch,array $shared,?array $expected=null): array
    {
        $insert = $db->prepare('INSERT INTO parcels
            (parcel_code, receipt_number, origin_office_id, destination_office_id, trip_id, group_token, waybill_number,
             origin, destination, item_name, packaging_type, quantity, weight, delivered_at_office,
             at_owners_risk, description, cost, sender_name, sender_id_number, sender_phone,
             recipient_name, recipient_id_number, recipient_phone, payment_method, payment_status, amount_paid, recorded_by, payment_reference, mpesa_mode)
         VALUES
            (:code, :receipt, :origin_office_id, :destination_office_id, :trip_id, :group_token, :waybill_number,
             :origin, :destination, :item_name, :packaging_type, :quantity, :weight, :delivered_at_office,
             :at_owners_risk, :description, :cost, :sender_name, :sender_id, :sender_phone,
             :recipient_name, :recipient_id, :recipient_phone, :payment_method, :payment_status, :amount_paid, :recorded_by, :payment_reference, :mpesa_mode)');
        $saved = [];
        $groupToken = generate_group_token();
        $waybill = generate_waybill_number($shared['origin'], $shared['destination']);
        $db->beginTransaction();
        try {
            if ($expected !== null) {
                $trip=$db->prepare("SELECT route_id,office_id,arrival_office_id,bus_id,travel_date,status,origin,destination FROM trips WHERE id=? FOR UPDATE");
                $trip->execute([$expected['trip_id']]);
                $current=$trip->fetch();
                if (!$current || $current['status']!=='scheduled' || $current['travel_date']<date('Y-m-d') ||
                    $current['travel_date']!==$expected['travel_date'] || (int)$current['route_id']!==$expected['route_id'] ||
                    (int)$current['office_id']!==$expected['office_id'] || (int)$current['arrival_office_id']!==$expected['arrival_office_id'] ||
                    (int)$current['bus_id']!==$expected['bus_id'] || $current['origin']!==$expected['origin'] || $current['destination']!==$expected['destination']) throw new DomainException('Parcel trip changed. Review the registration again.');
            }
            foreach ($batch['items'] as $item) {
                $item['code'] = generate_parcel_code((int) $shared['origin_office_id']);
                $item['receipt'] = generate_parcel_receipt_number();
                $insert->execute($item + $shared + [
                    'group_token'=>$groupToken,'waybill_number'=>$waybill,
                    'at_owners_risk'=>$batch['at_owners_risk'],'description'=>$batch['description'],
                    'payment_method'=>$batch['method'],'payment_reference'=>$batch['reference'],'mpesa_mode'=>$batch['mpesa_mode'],
                ]);
                $item['id'] = (int)$db->lastInsertId();
                $item['group_token'] = $groupToken;
                $item['waybill_number'] = $waybill;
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
