<?php
/**
 * @var string $docType        'Ticket' | 'Parcel'
 * @var string $docNoLabel     e.g. 'Ticket No.' / 'Parcel No.'
 * @var string $docNo          the printed code
 * @var string $scheduleNote   small top-right note (e.g. '7 p.m.') or ''
 * @var array<int,array{label:string,value:string,bold?:bool}> $fields
 * @var string $route          e.g. 'NAIROBI-MOYALE'
 * @var array<int,array{label:string,value:string}> $metaRows
 * @var string|null $parcelNo  extra line under the header for parcels (waybill etc.), html-ready, or null
 * @var string $servedBy
 * @var string $servedAt
 * @var bool $reprinted
 * @var string|null $reprintedAt
 * @var string $qrUrl
 * @var string $logoPath
 * @var string $paperSize      'thermal80' | 'a4'
 */
$contactLines = setting('receipt_contact_lines', "+254721438454 - NAIROBI\n+254700898322/+254700897999- MOYALE");
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title><?= e($docType) ?> Receipt — <?= e($docNo) ?></title>
<style>
  @page { size: <?= $paperSize === 'a4' ? 'A4' : '80mm auto' ?>; margin: <?= $paperSize === 'a4' ? '12mm' : '2mm' ?>; }
  * { box-sizing: border-box; }
  body { font-family: 'Courier New', monospace; width: <?= $paperSize === 'a4' ? '320px' : '280px' ?>; margin: 10px auto; color: #000; }
  .center { text-align: center; }
  .brand-name { font-size: 20px; font-weight: bold; letter-spacing: 1px; transform: skewY(-3deg); }
  .brand-logo { max-width: 90px; max-height: 90px; margin: 4px auto; display: block; }
  .tagline { font-size: 11px; font-style: italic; margin: 2px 0 6px; }
  .contact { font-size: 11px; margin: 1px 0; white-space: pre-line; }
  .reprint-tag { font-size: 11px; font-weight: bold; margin: 6px 0; }
  .box { border: 1px dashed #000; border-left: none; border-right: none; padding: 6px 0; margin: 6px 0; }
  .row { display: flex; justify-content: space-between; font-size: 12px; margin: 2px 0; }
  .row b { font-weight: bold; }
  .section-title { font-size: 12px; font-weight: bold; margin: 2px 0; }
  .qr-wrap { text-align: center; margin: 10px 0; }
  .footer-note { font-size: 10.5px; border-top: 1px dashed #000; padding-top: 4px; margin-top: 8px; }
  section + section { break-before: page; margin-top: 16px; }
  @media print { .no-print { display: none; } }
</style>
</head>
<body>
  <?php if (isset($slips)): ?>
    <?php foreach ($slips as $slip): ?>
      <section><?= component('admin/shared/slip-body', $slip + compact('contactLines')) ?></section>
    <?php endforeach; ?>
  <?php else: ?>
    <?php require __DIR__.'/../../components/admin/shared/slip-body.php'; ?>
  <?php endif; ?>
  <?php if (empty($hidePrintButton)): ?>
  <div class="no-print center" style="margin-top:16px;">
    <?php if (!empty($smsFailed)): ?><p role="alert">Payment saved. At least one ticket SMS could not be sent. Give the passenger a printed copy.</p><?php endif; ?>
    <button onclick="window.print()">Print</button>
    <?php if (!empty($nextTrip)): ?>
      <p><a href="/admin/bookings/trip/<?= (int)$nextTrip ?>#seatMap">Book another seat</a></p>
      <a href="/admin/bookings">Choose another trip</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <script>window.onload = function () { <?= $autoPrint ? 'window.print();' : '' ?> };</script>
</body>
</html>
