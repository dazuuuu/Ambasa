<?php /** @var bool $bookingEnabled */ $bookingEnabled = $bookingEnabled ?? true; ?>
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
          <option value="Nairobi">Nairobi</option>
          <option value="Moyale">Moyale</option>
        </select>
      </div>
      <div class="bk-field">
        <label>To</label>
        <select name="to" id="bkTo">
          <option value="Moyale">Moyale</option>
          <option value="Nairobi">Nairobi</option>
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
document.getElementById('bkFrom').addEventListener('change', function () {
  document.getElementById('bkTo').value = this.value === 'Nairobi' ? 'Moyale' : 'Nairobi';
});
document.getElementById('bkTo').addEventListener('change', function () {
  document.getElementById('bkFrom').value = this.value === 'Nairobi' ? 'Moyale' : 'Nairobi';
});
</script>
<?php endif; ?>
