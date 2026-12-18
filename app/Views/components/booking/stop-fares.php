<?php
if (!$stops) return;

?>
<div class="stop-fares">
  <strong>Fares per seat</strong>
  <div class="stop-fares-list">
    <button type="button" data-from="direct" data-to="direct" style="grid-column:1/-1">
      <?= e($trip['origin'].' → '.$trip['destination']) ?><b>KES <?= \App\Services\RouteStops::formatFare($trip['price']) ?></b>
    </button>
    <?php foreach ($stops as $stop): ?>
      <button type="button" data-from="direct" data-to="<?= e($stop['key']) ?>">
        <?= e($trip['origin'].' → '.$stop['name']) ?><b>KES <?= \App\Services\RouteStops::formatFare($stop['price']) ?></b>
      </button>
      <button type="button" data-from="<?= e($stop['key']) ?>" data-to="direct">
        <?= e($stop['name'].' → '.$trip['destination']) ?><b>KES <?= \App\Services\RouteStops::formatFare($stop['pickup_price']) ?></b>
      </button>
    <?php endforeach; ?>
  </div>
</div>
<style>
.stop-fares { margin: 0 0 16px; font-size: .88rem; }
.stop-fares-list { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:6px; max-height:15rem; overflow:auto; padding:4px 2px; }
.stop-fares-list button { font:inherit; font-size:.8rem; color:inherit; background:transparent; border:1px solid #98a2b366; padding:9px; text-align:left; border-radius:8px; cursor:pointer; overflow-wrap:anywhere; }
.stop-fares-list b { display:block; margin-top:3px; font-size:.88rem; }
.stop-fares-list button:hover { border-color:#0d9488; }
.stop-fares-list button[aria-pressed=true] { background:#e6f7f5; color:#075e59; border-color:#0d9488; }
</style>
<script>
(() => {
  const form = document.currentScript.closest('form');
  const pickup = form.elements.pickup_key;
  const drop = form.elements.dropoff_key || form.elements.fare_destination;
  const buttons = form.querySelectorAll('.stop-fares-list button');
  function highlight() {
    for (const button of buttons) {
      button.setAttribute('aria-pressed', String(button.dataset.from === pickup.value && button.dataset.to === drop.value));
    }
  }
  for (const button of buttons) {
    button.onclick = () => {
      pickup.value = button.dataset.from;
      drop.value = button.dataset.to;
      pickup.dispatchEvent(new Event('input', {bubbles:true}));
      pickup.dispatchEvent(new Event('change', {bubbles:true}));
      highlight();
    };
  }
  form.addEventListener('change', highlight);
  highlight();
})();
</script>
