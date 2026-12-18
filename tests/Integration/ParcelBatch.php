<?php
use App\Services\ParcelBatch;
require __DIR__.'/../../app/Services/ManualMpesa.php';
require __DIR__.'/../../app/Services/ParcelPrice.php';
require __DIR__.'/../../app/Services/ParcelBatch.php';

$first = ['item_name'=>'Books','packaging_type'=>'Blue cloth bag','cost'=>'225.50'];
$second = ['item_name'=>'Printer','packaging_type'=>'Wrapped in foam','cost'=>'274.50'];
$request = $first+['quantity'=>'2','additional'=>[$second],'amount_paid'=>'325.50'];
$batch = ParcelBatch::prepare($request);
if ($batch['total']!=500 || array_column($batch['items'],'amount_paid')!=[225.50,100]
    || array_column($batch['items'],'payment_status')!==['paid','pending']) {
    throw new RuntimeException('Unexpected parcel allocation');
}
$mpesa = ParcelBatch::prepare(['payment_method'=>'mpesa']+$request,true);
if (array_sum(array_column($mpesa['items'],'amount_paid'))!=0) throw new RuntimeException('Unconfirmed prompt counted');
$manual = ['payment_method'=>'mpesa','mpesa_reference'=>' Amina Ali ','mpesa_confirmed'=>'1'];
$payment = ParcelBatch::prepare($manual+$request);
if ($payment['reference']!=='Amina Ali' || array_sum(array_column($payment['items'],'amount_paid'))!=500
    || $batch['reference']!==null) throw new RuntimeException('Incorrect manual M-Pesa allocation');
foreach ([
    ['mpesa_confirmed'=>'0']+$manual, ['mpesa_reference'=>'   ']+$manual,
    ['mpesa_reference'=>str_repeat('a',61)]+$manual,
    ['quantity'=>'0'], ['quantity'=>'3'], ['amount_paid'=>'500.01'],
    ['additional'=>[['item_name'=>' ']+$second]], ['additional'=>[['cost'=>'199.99']+$second]],
    ['additional'=>[['packaging_type'=>'']+$second]],
] as $invalid) {
    try {
        ParcelBatch::prepare($invalid+$request);
        throw new RuntimeException('Invalid batch accepted');
    } catch (DomainException $expected) {}
}
echo "Parcel batch checks passed.\n";
