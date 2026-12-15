<?php
/** @var array $trip, array $layout, array $booked, string|null $error, array|null $stop */
$stop = $stop ?? null;
$fare = $stop['price'] ?? (float) $trip['price'];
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
            'selected' => [],
            'interactive' => true,
            'legend' => 'top',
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
        <?php if ($stop): ?><input type="hidden" name="stop_office" value="<?= e($stop['name']) ?>"><?php endif; ?>
        <div id="bkSeatInputs"></div>
        <button type="submit" class="btn btn-accent btn-block" id="bkContinueBtn" disabled>Continue</button>
      </form>
    </div>
  </div>
</div>

<script>window.BK_FARE = <?= (float) $fare ?>;</script>
<script src="/assets/js/public/booking.js?v=<?= asset_version('js/public/booking.js') ?>"></script>
