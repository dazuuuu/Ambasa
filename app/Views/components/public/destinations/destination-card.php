<?php
/** @var array $destination */
$destination = $destination ?? [];
$durationMinutes = (int) preg_replace('/\D/', '', explode('m', (string) ($destination['duration'] ?? ''))[0] ?? '0');
?>
<div class="route-row reveal"
     data-from="<?= e(strtolower($destination['from'] ?? '')) ?>"
     data-to="<?= e(strtolower($destination['to'] ?? '')) ?>"
     data-price="<?= (int) ($destination['price'] ?? 0) ?>"
     data-duration="<?= $durationMinutes ?>">
  <div class="route-row-main">
    <div class="route-from"><?= e($destination['from'] ?? '') ?> &mdash; <strong><?= e($destination['to'] ?? '') ?></strong></div>
    <div class="route-price">From: <strong>KSh <?= money($destination['price'] ?? 0) ?></strong></div>
  </div>
  <a href="/book/results?from=<?= e($destination['from'] ?? '') ?>&amp;to=<?= e($destination['to'] ?? '') ?>&amp;date=<?= e(date('Y-m-d')) ?>" class="btn btn-outline-dark">Book Now</a>
</div>
