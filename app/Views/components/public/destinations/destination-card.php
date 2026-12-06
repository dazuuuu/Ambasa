<?php
/** @var array $destination */
$destination = $destination ?? [];
$durationMinutes = (int) preg_replace('/\D/', '', explode('m', (string) ($destination['duration'] ?? ''))[0] ?? '0');
?>
<div class="route-card"
     data-from="<?= e(strtolower($destination['from'] ?? '')) ?>"
     data-to="<?= e(strtolower($destination['to'] ?? '')) ?>"
     data-price="<?= (int) ($destination['price'] ?? 0) ?>"
     data-duration="<?= $durationMinutes ?>">
  <div class="photo">
    <span class="price">$<?= (int) ($destination['price'] ?? 0) ?>.00 / pers</span>
  </div>
  <div class="body">
    <div class="route"><?= e($destination['from'] ?? '') ?> &rsaquo; <?= e($destination['to'] ?? '') ?></div>
    <div class="meta">
      <span><?= e($destination['duration'] ?? '') ?></span>
      <a href="/destinations/<?= e($destination['slug'] ?? '') ?>">Details &rarr;</a>
    </div>
  </div>
</div>
