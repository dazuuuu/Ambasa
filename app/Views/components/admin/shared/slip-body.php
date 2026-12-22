  <div class="center">
    <img src="<?= e($logoPath) ?>" class="brand-logo" alt="logo">
    <div class="brand-name">AMBASA LINER</div>
    <div class="tagline">The choice of Travellers</div>
    <div class="contact"><?= e($contactLines) ?></div>
    <?php if ($reprinted): ?>
      <div class="reprint-tag"><?= $docType === 'Parcel' ? 'RE-PRINTED COPY' : 'TICKET RE-PRINT COPY' ?></div>
    <?php endif; ?>
  </div>

  <?php if (!empty($parcelNo)): ?>
    <div class="center" style="font-size:12px; margin:4px 0;"><?= $parcelNo ?></div>
  <?php endif; ?>

  <div class="box">
    <div class="row"><b><?= e($docNoLabel) ?> <?= e($docNo) ?></b><?php if ($scheduleNote): ?><span><?= e($scheduleNote) ?></span><?php endif; ?></div>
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

  <div class="qr-wrap">
    <img src="<?= e($qrUrl) ?>" width="140" height="140" alt="verification QR">
  </div>

  <div class="footer-note">
    You were served by <?= e($servedBy) ?><br>
    <?= $reprinted ? 'Ticket reprinted on ' . e($reprintedAt) : 'Printed on ' . e($servedAt) ?>
  </div>
