<?php
namespace App\Services;

use DomainException;
use PDO;

final class ParcelRegistration
{
    public static function notify(array $saved,string $senderPhone,string $recipientPhone,string $origin,string $destination): bool
    {
        try { $inquiryPhone=setting('parcel_inquiry_phone','0721438454'); }
        catch (\Throwable $error) { return false; }
        $codes=count($saved)===1 ? $saved[0]['code'] : implode(', ',array_map(
            static fn($item)=>$item['code'].' ('.$item['item_name'].')',$saved));
        $message=['item'=>implode(', ',array_column($saved,'item_name')),'origin'=>$origin,
            'destination'=>$destination,'code'=>$codes,'receipt'=>implode(', ',array_column($saved,'receipt')),
            'inquiry_phone'=>$inquiryPhone];
        $ok=true;
        foreach (['parcel_booked'=>$senderPhone,'parcel_booked_recipient'=>$recipientPhone] as $template=>$phone) {
            try {
                if (!Sms::sendTemplate($template,$phone,$message)) $ok=false;
            } catch (\Throwable $error) {
                $ok=false;
            }
        }
        return $ok;
    }

    // A single direct-route parcel with recorded cash or a pending balance.
    // The regular parcel screen continues to support all batch and STK options.
    public static function fromTrip(PDO $db,int $actor,array $expected,array $form): array
    {
        $routes=ParcelStops::routes($db);
        $route=$routes[$expected['route_id']] ?? null;
        if (!$route || (int)$route['office_id']!==$expected['office_id'] || (int)$route['arrival_office_id']!==$expected['arrival_office_id'] || $route['origin']!==$expected['origin'] || $route['destination']!==$expected['destination']) {
            throw new DomainException('Parcel route changed. Review it again.');
        }
        $segment=ParcelStops::segment($route,'direct','direct');
        foreach (['sender_name'=>150,'recipient_name'=>150,'sender_phone'=>20,'recipient_phone'=>20] as $field=>$max) {
            if (!is_string($form[$field] ?? null) || !trim($form[$field]) || mb_strlen($form[$field])>$max) throw new DomainException('Complete sender and recipient details.');
        }
        $senderPhone=Sms::localMobile($form['sender_phone']);
        $recipientPhone=Sms::localMobile($form['recipient_phone']);
        foreach ([$senderPhone,$recipientPhone] as $phone) {
            if (!preg_match('/^254[17][0-9]{8}$/D',Sms::normalizePhone($phone))) throw new DomainException('Enter valid Kenyan mobile numbers.');
        }
        $batch=ParcelBatch::prepare([
            'quantity'=>1,'item_name'=>$form['item_name'] ?? null,'packaging_type'=>$form['packaging_type'] ?? null,
            'cost'=>$form['cost'] ?? null,'amount_paid'=>$form['amount_paid'] ?? null,'payment_method'=>'cash'
        ]);
        $shared=[
            'origin_office_id'=>$segment['start']['office_id'],'destination_office_id'=>$segment['end']['office_id'],
            'trip_id'=>$expected['trip_id'],'origin'=>$segment['start']['name'],'destination'=>$segment['end']['name'],
            'sender_name'=>trim($form['sender_name']),'sender_id'=>null,'sender_phone'=>$senderPhone,
            'recipient_name'=>trim($form['recipient_name']),'recipient_id'=>null,'recipient_phone'=>$recipientPhone,
            'recorded_by'=>$actor,
        ];
        $saved=ParcelBatch::save($db,$batch,$shared,$expected);
        try {
            $notified=self::notify($saved,$senderPhone,$recipientPhone,$shared['origin'],$shared['destination']);
        } catch (\Throwable $error) {
            $notified=false;
        }
        return ['item'=>$saved[0],'notified'=>$notified];
    }
}
