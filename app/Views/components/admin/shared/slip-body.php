  <div class="center">
    <img src="<?= e($logoPath) ?>" class="brand-logo" alt="logo">
    <div class="brand-name">AMBASA LINER</div>
    <div class="tagline">The choice of Travellers</div>
    <?php if ($docType === 'Parcel'): ?>
      <div class="contact">AMBASA LINER</div>
      <div class="contact">+254721438454 - NAIROBI</div>
      <div class="contact">PIN: <?= e($parcelPinNo) ?></div>
      <div class="contact">+254700898322/+254700897999- MOYALE</div>
    <?php else: ?>
      <div class="contact"><?= e($contactLines) ?></div>
    <?php endif; ?>
    <?php if ($reprinted): ?>
      <div class="reprint-tag"><?= $docType === 'Parcel' ? 'Re-printed copy' : 'TICKET RE-PRINT COPY' ?></div>
    <?php endif; ?>
  </div>

  <?php if ($docType === 'Parcel'): ?>

    <div class="center" style="font-size:12px; margin:4px 0;">
      PARCEL NO: <b class="doc-id"><?= e($parcelCode) ?></b><br>
      WAYBILL NO: <?= e($waybillNo) ?><br>
      TOTAL ITEMS: <?= (int) $totalItems ?>
    </div>

    <div class="box">
      <div class="row"><span><b>From:</b> <b><?= e($senderName) ?></b></span></div>
      <div class="row"><span>Phone: <?= e($senderPhone) ?></span><span>ORIG: <?= e($origin) ?></span></div>
    </div>

    <div class="box">
      <div class="row"><span><b>To:</b> <b><?= e($recipientName) ?></b></span></div>
      <div class="row"><span>Phone: <?= e($recipientPhone) ?></span><span>DEST: <?= e($destination) ?></span></div>
    </div>

    <div class="box">
      <div class="row"><span>PRIORITY: <?= e(strtoupper($priorityText)) ?></span><span>DELIVERED TO: <?= e($deliveredTo) ?></span></div>
    </div>

    <div style="margin:6px 0;">
      <div class="row section-title"><span>CONTENT</span><span>QTY</span><span>ITEM CODE</span><span>WEIGHT</span></div>
      <div class="row"><span><?= e($content) ?></span><span><?= (int) $qty ?></span><span><b class="doc-id"><?= e($itemCode) ?></b></span><span><?= e($weight) ?></span></div>
      <div class="row"><span>Payment Type</span><span><?= e($paymentType) ?></span></div>
      <div class="row"><span><b>Amount</b></span><b><?= e($amountText) ?></b></div>
    </div>

    <div class="footer-note">
      You were served by <?= e($servedBy) ?><br>
      Created on <?= e($createdOn) ?><br>
      Printed on <?= $reprinted ? e($reprintedAt) : e($servedAt) ?>
    </div>

  <?php else: ?>

    <?php if (!empty($parcelNo)): ?>
      <div class="center" style="font-size:12px; margin:4px 0;"><?= $parcelNo ?></div>
    <?php endif; ?>

    <div class="box">
      <div class="row"><span><?= e($docNoLabel) ?> <b class="doc-id"><?= e($docNo) ?></b></span><?php if ($scheduleNote): ?><span><?= e($scheduleNote) ?></span><?php endif; ?></div>
    </div>

    <div class="box">
      <?php foreach ($fields as $f): ?>
        <div class="row"><span><?= e($f['label']) ?><?= $f['label'] ? ': ' : '' ?><?= !empty($f['bold']) ? '<b>' . e($f['value']) . '</b>' : e($f['value']) ?></span></div>
      <?php endforeach; ?>
    </div>

    <div style="margin:6px 0;">
      <div class="row"><span>Route</span><b><?= e($route) ?></b></div>
      <?php foreach ($metaRows as $m): ?>
        <div class="row"><span><?= e($m['label']) ?></span><b><?= e($m['value']) ?></b></div>
      <?php endforeach; ?>
    </div>

    <div class="footer-note">
      You were served by <?= e($servedBy) ?><br>
      <?= $reprinted ? 'Ticket reprinted on ' . e($reprintedAt) : 'Printed on ' . e($servedAt) ?>
    </div>

  <?php endif; ?>
