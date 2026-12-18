<?php
use App\Services\ParcelPrice;
require __DIR__.'/../../app/Services/ParcelPrice.php';

foreach ([null,[], '', '0', '-200', '199.99', '199.999', '2e2', '200abc', '200.005', '100000000'] as $cost) {
    if (ParcelPrice::parse($cost)!==null) throw new RuntimeException('Invalid parcel price accepted');
}
foreach (['200','200.00','200.01','399.75'] as $cost) {
    if (ParcelPrice::parse($cost)!==(float)$cost) throw new RuntimeException('Valid parcel price rejected');
}
echo "Manual parcel price checks passed.\n";
