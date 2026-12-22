<?php
/** @var bool $bookingEnabled, string $date, array $schedule */
$bookingEnabled = $bookingEnabled ?? true;
$schedule = $schedule ?? ['pickups' => [], 'pickup' => '', 'destinations' => [], 'dropoff' => '', 'runs' => []];
?>
<?php if (!$bookingEnabled): ?>
<div class="bk-hero">
  <div class="container">
    <div class="section-head center reveal">
      <span class="eyebrow">Tickets</span>
      <h2>Online Booking — Coming Soon</h2>
      <p>We're not taking online bookings just yet. In the meantime, visit one of our offices to book your seat
        in person, or check back here shortly.</p>
      <a href="/contact" class="btn btn-accent" style="margin-top:14px;">Find an office near you</a>
    </div>
  </div>
</div>
<?php else: ?>
<div class="bk-wrap">
  <div class="container">
    <div class="section-head reveal">
      <span class="eyebrow">Tickets</span>
      <h2>Booking information</h2>
    </div>

    <?php if (isset($_GET['unavailable'])): ?>
      <p role="alert" class="bk-error">That departure is unavailable for this journey. Choose another departure.</p>
    <?php endif; ?>

    <form id="bkJourney" class="bk-journey" action="/book/results" method="get">
      <label>Travel date
        <input type="date" name="date" value="<?= e($date) ?>" min="<?= date('Y-m-d') ?>" required>
      </label>
      <label>Pickup point
        <select name="pickup" <?= !$schedule['pickups'] ? 'disabled' : '' ?>>
          <?php foreach ($schedule['pickups'] as $key => $name): ?>
            <option value="<?= e((string) $key) ?>" <?= $schedule['pickup'] === $key ? 'selected' : '' ?>><?= e(mb_strtoupper($name)) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Drop off point
        <select name="dropoff" <?= !$schedule['destinations'] ? 'disabled' : '' ?>>
          <option value="">Select drop off point</option>
          <?php foreach ($schedule['destinations'] as $key => $point): ?>
            <option value="<?= e((string) $key) ?>" <?= $schedule['dropoff'] === $key ? 'selected' : '' ?>><?= e(mb_strtoupper($point['name'])) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Currency
        <select aria-label="Currency"><option>Kenyan Shilling</option></select>
      </label>
      <noscript><button type="submit" class="btn btn-accent">Show schedules</button></noscript>
    </form>

    <div class="bk-schedules">
      <table aria-label="Available buses">
        <thead><tr><th>Bus type</th><th>Schedule</th><th>Available seats</th></tr></thead>
        <tbody>
          <?php if (!$schedule['runs']): ?>
            <tr><td colspan="3">No schedules available. <?= $schedule['destinations'] ? 'Select a drop off point.' : 'Try another travel date.' ?></td></tr>
          <?php endif; ?>
          <?php foreach ($schedule['runs'] as $run): ?>
            <?php
              $seatQuery = http_build_query(['pickup_key' => $run['start'], 'fare_destination' => $run['end']]);
            ?>
            <tr>
              <td><?= e(mb_strtoupper($run['route'])) ?></td>
              <td><?= e(date('h:i A', strtotime($run['time']))) ?><br><small>KES <?= \App\Services\RouteStops::formatFare($run['fare']) ?></small></td>
              <td>
                <?= (int) $run['available'] ?> seats available
                <?php if ((int) $run['available'] > 0): ?>
                  <a href="/book/<?= (int) $run['id'] ?>/seats?<?= e($seatQuery) ?>" class="btn btn-accent" style="margin-left:10px;">Select Seat</a>
                <?php else: ?>
                  <button class="btn" disabled style="margin-left:10px; background:var(--color-border); color:var(--color-ink-soft);">Fully Booked</button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
(() => {
  const form = document.getElementById('bkJourney');
  const {date, pickup, dropoff} = form.elements;
  date.onchange = () => { if (date.checkValidity()) form.requestSubmit(); };
  pickup.onchange = () => { dropoff.value = ''; form.requestSubmit(); };
  dropoff.onchange = () => form.requestSubmit();
})();
</script>
<?php endif; ?>
