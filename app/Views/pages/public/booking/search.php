<?php
/** @var bool $bookingEnabled, array $fromOptions, array $toOptions, array $segments */
$bookingEnabled = $bookingEnabled ?? true;
$fromOptions = $fromOptions ?? [];
$toOptions = $toOptions ?? [];
$segments = $segments ?? [];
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
<div class="bk-hero">
  <div class="container">
    <div class="section-head center reveal">
      <span class="eyebrow">Tickets</span>
      <h2>Book Your Seat</h2>
      <p>Choose your route and travel date to see available buses.</p>
    </div>

    <form method="get" action="/book/results" class="bk-search-form reveal" data-reveal-delay="120">
      <div class="bk-field">
        <label>From</label>
        <select name="from" id="bkFrom">
          <?php foreach ($fromOptions as $from): ?>
            <option value="<?= e($from) ?>"><?= e($from) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="bk-field">
        <label>To</label>
        <select name="to" id="bkTo">
          <?php foreach ($toOptions as $to): ?>
            <option value="<?= e($to) ?>"><?= e($to) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="bk-field">
        <label>Travel date</label>
        <input type="date" name="date" value="<?= e(date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required>
      </div>
      <button type="submit" class="btn btn-accent">Search Buses</button>
    </form>
  </div>
</div>

<script>
window.ambasaBookingSegments = <?= json_encode($segments, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
document.getElementById('bkFrom').addEventListener('change', function () {
  var from = this.value;
  var to = document.getElementById('bkTo');
  var valid = window.ambasaBookingSegments.filter(function (segment) {
    return segment.from === from;
  }).map(function (segment) { return segment.to; });
  var unique = Array.from(new Set(valid));
  to.innerHTML = unique.map(function (name) {
    return '<option value="' + name.replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '">' + name.replace(/&/g, '&amp;') + '</option>';
  }).join('');
});
</script>
<?php endif; ?>
