<?php
/** @var array $destinations */
$destinations = $destinations ?? [];
?>
<div class="route-list" id="routeGrid">
  <?php foreach ($destinations as $destination): ?>
    <?= component('public/destinations/destination-card', ['destination' => $destination]) ?>
  <?php endforeach; ?>
</div>

<p id="noResults" style="display:none; text-align:center; color:var(--color-ink-soft); margin-top:30px;">
  No routes match your search. Try another city.
</p>
