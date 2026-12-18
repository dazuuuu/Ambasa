<?php
/** @var array $trip, array $layout, array $booked, array $reserved, array $locked, string|null $error, array|null $stop, array $fareDestinations */
$stop = $stop ?? null;
$locked = $locked ?? [];
$reserved = $reserved ?? [];
$fareDestinations = $fareDestinations ?? [];
$fare = $segment['price'];
?>
<div class="bk-seatpage">
  <div class="bk-seatcard">
    <div class="bk-seatcard-main">
      <div class="section-head" style="margin-bottom:10px;">
        <span class="eyebrow"><?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?></span>
        <h2 style="margin:4px 0;"><?= e($trip['bus_name']) ?></h2>
        <p style="margin:0;">
          <?= e(date('l, j F Y', strtotime($trip['travel_date']))) ?> &middot;
          Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
          <?php if ($stop): ?> &middot; Alighting at <?= e($stop['name']) ?><?php endif; ?>
        </p>
      </div>

      <?php if ($error): ?><div class="bk-error"><?= e($error) ?></div><?php endif; ?>

      <div class="bk-seatcard-bus">
        <?= component('shared/seat-bus', [
            'layout' => $layout,
            'booked' => $booked,
            'reserved' => $reserved,
            'locked' => $locked,
            'selected' => [],
            'interactive' => true,
            'legend' => 'bottom',
        ]) ?>
      </div>
    </div>

    <div class="bk-seatcard-summary">
      <div class="bk-summary-title">Your selection</div>
      <div class="bk-summary-seats" id="bkSelectedList">
        <span class="bk-summary-empty">No seats selected yet</span>
      </div>

      <div class="bk-summary-total">
        <span>Total</span>
        <strong id="bkSelectedTotal">KSh 0</strong>
      </div>

      <form method="post" action="/book/<?= (int) $trip['id'] ?>/seats" id="bkSeatForm">
        <?= csrf_field() ?>
        <?php foreach (['pickup_key'=>'Pickup','fare_destination'=>'Drop-off'] as $field=>$label):
          $boarding = $field === 'pickup_key'; ?>
          <div class="bk-field" style="margin-bottom:12px;">
            <label><?= $label ?></label>
            <select name="<?= $field ?>" id="<?= $boarding ? 'bkPickup' : 'bkFareDestination' ?>">
              <option value="direct" data-price="<?= (float)$trip['price'] ?>"><?= e($boarding ? $trip['origin'] : $trip['destination']) ?></option>
              <?php foreach ($fareDestinations as $key=>$item): $optionFare = $boarding ? $item['pickup_price'] : $item['price']; ?>
                <option value="<?= e($key) ?>" data-price="<?= $optionFare ?>" <?= ($boarding ? $pickup : $drop) === $key ? 'selected' : '' ?>>
                  <?= e($item['name']) ?> · KES <?= \App\Services\RouteStops::formatFare($optionFare) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endforeach; ?>
        <?= component('booking/stop-fares',['trip'=>$trip,'stops'=>$fareDestinations]) ?>
        <div id="bkSeatInputs"></div>
        <button type="submit" class="btn btn-accent btn-block" id="bkContinueBtn" disabled>Continue</button>
      </form>
    </div>
  </div>
</div>

<script>
window.BK_FARE = <?= (float) $fare ?>;
(() => {
  const pickup = document.getElementById('bkPickup');
  const drop = document.getElementById('bkFareDestination');
  function update() {
    [...drop.options].forEach((o,i) => o.disabled = i > 0 && i <= pickup.selectedIndex);
    if (drop.selectedOptions[0].disabled) drop.selectedIndex = 0;
    drop.options[0].dataset.price = pickup.selectedOptions[0].dataset.price;
    drop.options[0].text = <?= json_encode($trip['destination'], JSON_HEX_TAG) ?> + ' · KES ' + Number(drop.options[0].dataset.price).toLocaleString('en-KE');
    drop.dispatchEvent(new Event('change'));
  }
  pickup.onchange = update;
  update();
})();
</script>
<script src="/assets/js/public/booking.js?v=<?= asset_version('js/public/booking.js') ?>"></script>
