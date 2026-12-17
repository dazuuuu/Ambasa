<section class="hero-shiftox">
  <div class="container hero-shiftox-inner">
    <div class="hero-copy">
      <h1><?= str_replace('Exploration', '<strong>Exploration</strong>', e($hero['title'])) ?></h1>
      <p><?= nl2br(e($hero['body'])) ?></p>
      <div class="hero-actions">
        <a href="/destinations" class="btn btn-accent">Book a seat</a>
        <a href="/contact" class="btn btn-outline-dark">Get a quote</a>
      </div>
    </div>
    <div class="hero-bus-photo" style="background-image:url('<?= e($hero['image_path'] ?? \App\Services\Website::HERO) ?>')"></div>
  </div>

  <div class="container">
    <div class="search-card">
      <div class="search-tabs">
        <button type="button" class="tab active" data-tab="oneway">One Way</button>
        <button type="button" class="tab" data-tab="roundtrip">Round Trip</button>
      </div>
      <form method="get" action="/book/results" class="search-form">
        <div class="search-field">
          <label>From</label>
          <select name="from" id="heroFrom">
            <?php foreach (array_unique(array_column($segments,'from')) as $place): ?>
              <option value="<?= e($place) ?>"><?= e($place) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="button" class="swap-btn" id="swapBtn" aria-label="Swap route" title="Swap route">&#8646;</button>
        <div class="search-field">
          <label>To</label>
          <select name="to" id="heroTo">
            <?php foreach (array_unique(array_column($segments,'to')) as $place): ?>
              <option value="<?= e($place) ?>"><?= e($place) ?></option>
            <?php endforeach; ?>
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
  (() => {
    const routes = <?= json_encode($segments, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const from = document.getElementById('heroFrom');
    const to = document.getElementById('heroTo');
    const swap = document.getElementById('swapBtn');
    function checkReturn() {
      swap.disabled = !routes.some(r => r.from === to.value && r.to === from.value);
    }
    function refresh() {
      const places = new Set(routes.filter(r => r.from === from.value).map(r => r.to));
      to.replaceChildren(...[...places].map(name => new Option(name,name)));
      checkReturn();
    }
    from.onchange = refresh;
    to.onchange = checkReturn;
    swap.onclick = () => {
      const old = from.value;
      from.value = to.value;
      refresh();
      to.value = old;
      checkReturn();
    };
    refresh();
  })();
  document.querySelectorAll('.search-tabs .tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.search-tabs .tab').forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
    });
  });
</script>
