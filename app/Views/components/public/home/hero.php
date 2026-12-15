<section class="hero-shiftox">
  <div class="container hero-shiftox-inner">
    <div class="hero-copy reveal">
      <h1>Your Journey of <strong>Exploration</strong> Begins Here!</h1>
      <p>Experience the comfort of Kenya's open road as you travel the Nairobi&ndash;Marsabit&ndash;Moyale
        corridor with Ambasa Liner &mdash; reliable coaches, friendly crew, every single day.</p>
      <div class="hero-actions">
        <a href="/destinations" class="btn btn-accent">Book a seat</a>
        <a href="/contact" class="btn btn-outline-dark">Get a quote</a>
      </div>
    </div>
    <div class="hero-bus-photo reveal" data-reveal-delay="120"></div>
  </div>

  <div class="container">
    <div class="search-card reveal" data-reveal-delay="220">
      <div class="search-tabs">
        <button type="button" class="tab active" data-tab="oneway">One Way</button>
        <button type="button" class="tab" data-tab="roundtrip">Round Trip</button>
      </div>
      <form method="get" action="/book/results" class="search-form">
        <div class="search-field">
          <label>From</label>
          <select name="from" id="heroFrom">
            <option value="Nairobi">Nairobi</option>
            <option value="Moyale">Moyale</option>
          </select>
        </div>
        <button type="button" class="swap-btn" id="swapBtn" aria-label="Swap route" title="Swap route">&#8646;</button>
        <div class="search-field">
          <label>To</label>
          <select name="to" id="heroTo">
            <option value="Moyale">Moyale</option>
            <option value="Nairobi">Nairobi</option>
          </select>
        </div>
        <div class="search-field">
          <label>Departing date</label>
          <input type="date" name="date" value="<?= e(date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required>
        </div>
        <button type="submit" class="btn btn-accent search-submit">Search</button>
      </form>
    </div>
  </div>
</section>

<script>
  document.getElementById('heroFrom').addEventListener('change', function () {
    document.getElementById('heroTo').value = this.value === 'Nairobi' ? 'Moyale' : 'Nairobi';
  });
  document.getElementById('heroTo').addEventListener('change', function () {
    document.getElementById('heroFrom').value = this.value === 'Nairobi' ? 'Moyale' : 'Nairobi';
  });
  document.getElementById('swapBtn').addEventListener('click', function () {
    var from = document.getElementById('heroFrom');
    var to = document.getElementById('heroTo');
    var tmp = from.value;
    from.value = to.value;
    to.value = tmp;
  });
  document.querySelectorAll('.search-tabs .tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.search-tabs .tab').forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
    });
  });
</script>
