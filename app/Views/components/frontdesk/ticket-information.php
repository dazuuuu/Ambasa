<?php
$browseDate = $trip['travel_date'] ?? $browseDate;
$chosen = $trip['id'] ?? null;
$segmentQuery = http_build_query(['pickup'=>$schedule['pickup'],'dropoff'=>$schedule['dropoff']]);
?>
<div class="fd-ticket-info">
<h2>Ticket information</h2>
<?php if (isset($_GET['unavailable'])): ?><p role="alert">That departure is unavailable for this journey. Choose another departure.</p><?php endif; ?>
<form autocomplete="off" id="deskJourney" class="fd-journey" action="/admin/bookings" method="get">
  <label>Travel date
    <input type="date" name="date" value="<?= e($browseDate) ?>" min="<?= date('Y-m-d') ?>" required>
  </label>
  <label>Pickup point
    <select name="pickup" <?= !$schedule['pickups'] ? 'disabled' : '' ?>>
      <?php foreach ($schedule['pickups'] as $key=>$name): ?>
        <option value="<?= e((string)$key) ?>" <?= $schedule['pickup']===$key ? 'selected' : '' ?>><?= e(mb_strtoupper($name)) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Drop off point
    <select name="dropoff" <?= !$schedule['destinations'] ? 'disabled' : '' ?>>
      <option value="">Select drop off point</option>
      <?php foreach ($schedule['destinations'] as $key=>$point): ?>
        <option value="<?= e((string)$key) ?>" data-trip="<?= (int)$point['trip'] ?>" <?= $schedule['dropoff']===$key ? 'selected' : '' ?>><?= e(mb_strtoupper($point['name'])) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <label>Currency
    <select aria-label="Currency"><option>Kenyan Shilling</option></select>
  </label>
  <noscript><button>Show schedules</button></noscript>
</form>
</div>
<div class="fd-schedules">
  <table aria-label="Available buses">
    <thead><tr><th>Bus type</th><th>Schedule</th><th>Available seats</th></tr></thead>
    <tbody>
    <?php if (!$schedule['runs']): ?>
      <tr><td colspan="3">No schedules available. <?= $schedule['destinations'] ? 'Select a drop off point.' : 'Try another travel date.' ?></td></tr>
    <?php endif; ?>
    <?php foreach ($schedule['runs'] as $run): ?>
      <?php $id = (int)$run['id']; $current = (int)$chosen === $id; ?>
      <tr class="<?= $current ? 'is-current' : '' ?>" data-url="/admin/bookings/trip/<?= $id ?>?<?= e($segmentQuery) ?>">
        <td>
          <label>
            <input type="radio" autocomplete="off" name="departure" value="<?= $id ?>" <?= $current ? 'checked' : '' ?>>
            <span><?= e(mb_strtoupper($run['route'])) ?></span>
          </label>
        </td>
        <td><?= e(date('h:i A',strtotime($run['time']))) ?><small>KES <?= App\Services\RouteStops::formatFare($run['fare']) ?></small></td>
        <td>
          <?= (int)$run['available'] ?> seats available
          <a class="fd-manifest" target="_blank" rel="noopener" href="/admin/reports?tab=passengers&amp;from=<?= e($browseDate) ?>&amp;to=<?= e($browseDate) ?>&amp;trip_id=<?= $id ?>">View Manifest</a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<script>
(() => {
  const form = document.getElementById('deskJourney');
  const {date, pickup, dropoff} = form.elements;
  date.onchange = () => { if (date.checkValidity()) form.requestSubmit(); };
  pickup.onchange = () => { dropoff.value = ''; form.requestSubmit(); };
  dropoff.onchange = () => {
    const id = dropoff.selectedOptions[0].dataset.trip;
    if (!id) return form.requestSubmit();
    location.assign('/admin/bookings/trip/' + id + '?' + new URLSearchParams({pickup:pickup.value,dropoff:dropoff.value}));
  };
  for (const row of document.querySelectorAll('.fd-schedules tr[data-url]')) {
    const radio = row.querySelector('input');
    row.onclick = event => {
      if (!event.target.closest('a,label,input')) radio.click();
    };
    radio.onchange = () => location.assign(row.dataset.url);
  }
})();
</script>
