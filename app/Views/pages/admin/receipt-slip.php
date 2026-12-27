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
  body { font-family: 'Courier New', monospace; width: <?= $paperSize === 'a4' ? '420px' : '380px' ?>; margin: 10px auto; color: #000; font-weight: bold; }
  .center { text-align: center; }
  .brand-name { font-size: 28px; font-weight: bold; letter-spacing: 1px; transform: skewY(-3deg); color: #000; }
  .brand-logo { max-width: 260px; max-height: 260px; margin: 6px auto; display: block; }
  .tagline { font-size: 14px; font-style: italic; margin: 4px 0 8px; font-weight: bold; }
  .contact { font-size: 14px; margin: 2px 0; white-space: pre-line; font-weight: bold; }
  .reprint-tag { font-size: 14px; font-weight: bold; margin: 8px 0; color: #000; }
  .box { border: 1px dashed #000; border-left: none; border-right: none; padding: 10px 0; margin: 8px 0; }
  .row { display: flex; justify-content: space-between; font-size: 16px; margin: 4px 0; font-weight: bold; color: #000; }
  /* Every field on the slip prints bold and solid black now — a thermal
     print of plain-weight text was coming out too faint to read. Sizes are
     larger across the board too, and the slip itself runs longer/wider
     rather than cramming everything into a tiny strip. */
  .row b, .doc-id { font-weight: bold; color: #000; font-size: 17px; }
  .section-title { font-size: 16px; font-weight: bold; margin: 4px 0; color: #000; }
  .footer-note { font-size: 13px; border-top: 1px dashed #000; padding-top: 6px; margin-top: 10px; font-weight: bold; color: #000; }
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
