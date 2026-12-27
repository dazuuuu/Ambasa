<?php
/** @var array $ticket, string $date, bool $dateProvided, array $runs, array $routeStops, int $toTripId, array|null $seatPanel */
$t = $ticket;
$stopOptions = ['pickup' => $t['origin']] + array_column($routeStops, 'name', 'key');
$stopOptions['dropoff'] = $t['destination'];
?>
<div style="display:flex; gap:20px; align-items:flex-start; flex-wrap:wrap;">
<div class="admin-card" style="flex:1 1 580px;">
  <div style="margin-bottom:16px; font-size:0.92rem; font-weight:700; text-transform:none; letter-spacing:normal; color:#1b2a3c;">Swap booking</div>

  <div style="background:#17a2b8; color:#fff; padding:10px 16px; border-radius:4px; margin-bottom:18px; font-size:0.9rem;">
    You can swap seat numbers: <?= e($t['seat_label'] ?: $t['seat_number']) ?>,
  </div>

  <form method="get" id="swapFilterForm" style="margin-bottom:18px;">
    <input type="hidden" name="to_trip_id" id="swapFilterToTripId" value="<?= (int) $toTripId ?>">
    <p style="margin:0 0 8px; font-weight:600;">Select seats to swap</p>
    <label style="display:flex; align-items:center; gap:6px; font-size:0.9rem; margin-bottom:18px;">
      <input type="checkbox" disabled> <?= e($t['seat_label'] ?: $t['seat_number']) ?>
    </label>

    <div class="admin-row" style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:18px;">
      <div class="field" style="margin:0;">
        <label>Travel date</label>
        <input type="date" name="date" value="<?= $dateProvided ? e($date) : '' ?>" onchange="document.getElementById('swapFilterForm').submit();">
      </div>
      <div class="field" style="margin:0; min-width:160px;">
        <label>Pickup point</label>
        <select>
          <?php foreach ($stopOptions as $key => $name): ?>
            <option <?= $key === 'pickup' ? 'selected' : '' ?>><?= e(mb_strtoupper($name)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin:0; min-width:160px;">
        <label>Drop off point</label>
        <select>
          <?php foreach ($stopOptions as $key => $name): ?>
            <option <?= $key === 'dropoff' ? 'selected' : '' ?>><?= e(mb_strtoupper($name)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin:0; min-width:160px;">
        <label>Currency</label>
        <select><option>Kenyan Shilling</option></select>
      </div>
    </div>

    <label style="display:flex; align-items:center; gap:10px; margin-bottom:18px;">
      <span style="font-weight:600;">Charge penalty</span>
      <span style="position:relative; display:inline-block; width:40px; height:22px;">
        <input type="checkbox" id="chargePenaltyFilter" checked style="opacity:0; width:0; height:0;">
        <span style="position:absolute; inset:0; background:#2f7bd6; border-radius:22px; pointer-events:none;"></span>
        <span style="position:absolute; top:2px; left:20px; width:18px; height:18px; background:#fff; border-radius:50%; pointer-events:none;"></span>
      </span>
      Yes
    </label>
  </form>

  <p style="font-weight:600; margin:0 0 8px;">Available schedules</p>
  <div style="overflow-x:auto; margin-bottom:20px;">
    <table class="admin-table" style="width:100%;">
      <thead>
        <tr style="background:#6c757d; color:#fff;">
          <th style="padding:8px 12px;">Bus type</th>
          <th style="padding:8px 12px;">Schedule</th>
          <th style="padding:8px 12px;">Available seats</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$runs): ?>
          <tr><td colspan="3" style="padding:12px;">No buses scheduled on this route for this date.</td></tr>
        <?php endif; ?>
        <?php foreach ($runs as $run): ?>
          <tr>
            <td style="padding:10px 12px;">
              <label style="display:flex; align-items:center; gap:8px; margin:0;">
                <input type="radio" name="to_trip_id_display" value="<?= (int) $run['id'] ?>" <?= $toTripId === (int) $run['id'] ? 'checked' : '' ?>
                       onchange="document.getElementById('swapFilterToTripId').value='<?= (int) $run['id'] ?>'; document.getElementById('swapFilterForm').submit();">
                <?= e(mb_strtoupper($run['route'])) ?> &middot; <?= e($run['bus_name']) ?>
              </label>
            </td>
            <td style="padding:10px 12px;"><?= e(date('h:i A', strtotime($run['time']))) ?></td>
            <td style="padding:10px 12px;">
              <?= (int) $run['available'] ?> seats available
              <a href="/admin/reports/manifest/<?= (int) $run['id'] ?>" target="_blank" class="admin-btn" style="width:auto; padding:4px 10px; font-size:0.76rem; background:#2f7bd6; border-color:#2f7bd6; text-decoration:none;">View Manifest</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <form method="post" action="/admin/bookings/passenger/<?= (int) $t['id'] ?>/swap">
    <?= csrf_field() ?>
    <input type="hidden" name="to_trip_id" id="swapToTripId" value="<?= (int) $toTripId ?>">
    <input type="hidden" name="charge_penalty" value="1">

    <div class="admin-row" style="display:flex; gap:16px; flex-wrap:wrap; margin-bottom:20px;">
      <div class="field" style="margin:0; min-width:200px;">
        <label>Boarding point</label>
        <select name="pickup_point">
          <option value="">---------</option>
          <?php foreach ($stopOptions as $key => $name): ?>
            <option value="<?= e($name) ?>" <?= ($toTripId && $key === 'pickup') ? 'selected' : '' ?>><?= e(mb_strtoupper($name)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin:0; min-width:200px;">
        <label>Drop off point</label>
        <select name="dropoff_point">
          <option value="">---------</option>
          <?php foreach ($stopOptions as $key => $name): ?>
            <option value="<?= e($name) ?>" <?= ($toTripId && $key === 'dropoff') ? 'selected' : '' ?>><?= e(mb_strtoupper($name)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <input type="hidden" name="seat_number" id="swapSeatNumber" value="">
    <button type="submit" class="admin-btn" style="width:auto; padding:10px 20px;">Confirm swap</button>
  </form>
</div>

<?php if ($seatPanel): ?>
<div class="admin-card" style="flex:1 1 320px; max-width:380px;">
  <div style="margin-bottom:12px; font-size:0.92rem; font-weight:700; text-transform:none; letter-spacing:normal; color:#1b2a3c;">Bus layout</div>
  <?= component('shared/seat-bus', [
      'layout' => $seatPanel['layout'],
      'booked' => $seatPanel['booked'],
      'reserved' => $seatPanel['reserved'],
      'locked' => [],
      'selected' => [],
      'interactive' => true,
      'legend' => 'bottom',
      'deskLegend' => true,
  ]) ?>
</div>
<?php endif; ?>
</div>

<?php if ($seatPanel): ?>
<div id="swapConfirmBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:60; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:360px;">
    <div style="margin-bottom:12px; font-size:0.95rem; font-weight:700; color:#1b2a3c;">Confirm seat swap</div>
    <p style="font-size:0.9rem; margin-bottom:18px;">Swap seat <strong><?= e($t['seat_label'] ?: $t['seat_number']) ?></strong> to seat <strong id="swapConfirmSeatLabel"></strong>?</p>
    <div style="display:flex; gap:10px;">
      <button type="button" id="swapConfirmYes" class="admin-btn" style="width:auto; padding:10px 18px;">Confirm swap</button>
      <button type="button" id="swapConfirmNo" class="admin-logout" style="width:auto; padding:10px 18px;">Cancel</button>
    </div>
  </div>
</div>
<script>
(function () {
  var backdrop = document.getElementById('swapConfirmBackdrop');
  var seatLabel = document.getElementById('swapConfirmSeatLabel');
  var confirmForm = document.querySelector('form[action*="/swap"][method="post"]');
  var pendingBtn = null;

  document.querySelectorAll('.js-seatbus-seat').forEach(function (btn) {
    btn.addEventListener('click', function () {
      pendingBtn = this;
      seatLabel.textContent = this.dataset.seat;
      backdrop.style.display = 'flex';
    });
  });

  document.getElementById('swapConfirmNo').addEventListener('click', function () {
    backdrop.style.display = 'none';
    pendingBtn = null;
  });

  document.getElementById('swapConfirmYes').addEventListener('click', function () {
    if (!pendingBtn) { backdrop.style.display = 'none'; return; }
    document.querySelectorAll('.js-seatbus-seat.seatbus-selected').forEach(function (s) { s.classList.remove('seatbus-selected'); s.classList.add('seatbus-open'); });
    pendingBtn.classList.remove('seatbus-open');
    pendingBtn.classList.add('seatbus-selected');
    document.getElementById('swapSeatNumber').value = pendingBtn.dataset.seat;
    backdrop.style.display = 'none';
    if (confirmForm) confirmForm.requestSubmit ? confirmForm.requestSubmit() : confirmForm.submit();
  });
})();
</script>
<?php endif; ?>
