<?php
/** @var array $popularDestinations */
$popularDestinations = $popularDestinations ?? [];
?>
<section class="section">
  <div class="container">
    <div class="grid-3">
      <div class="feature-card">
        <div class="photo"></div>
        <h3>Your comfort, our concern</h3>
        <p>Reclining seats, charging ports and onboard refreshments on every long-haul route.</p>
        <a href="/about">Read more</a>
      </div>
      <div class="feature-card">
        <div class="photo"></div>
        <h3>100% safe delivery</h3>
        <p>Licensed drivers and regularly serviced coaches get you there safely, on schedule.</p>
        <a href="/about">Read more</a>
      </div>
      <div class="feature-card">
        <div class="photo"></div>
        <h3>Modern vehicle fleet</h3>
        <p>Our coaches operate daily across the region under our own brand and livery.</p>
        <a href="/destinations">Read more</a>
      </div>
    </div>
  </div>
</section>

<section class="section section-muted">
  <div class="container">
    <div class="section-head center">
      <span class="eyebrow">Book Now</span>
      <h2>Popular Bus Tickets</h2>
    </div>
    <div class="grid-3">
      <?php foreach ($popularDestinations as $destination): ?>
        <?= component('public/destinations/destination-card', ['destination' => $destination]) ?>
      <?php endforeach; ?>
    </div>
    <div style="text-align:center; margin-top:40px;">
      <a href="/destinations" class="btn btn-dark">View all destinations</a>
    </div>
  </div>
</section>

<section class="section section-dark" id="services">
  <div class="container">
    <div class="gallery-head">
      <h2>Vehicle Park</h2>
      <div class="gallery-arrows">
        <button type="button" aria-label="Previous">&#8249;</button>
        <button type="button" aria-label="Next">&#8250;</button>
      </div>
    </div>
    <div class="gallery-grid">
      <div class="shot"></div>
      <div class="shot"></div>
      <div class="shot"></div>
    </div>
  </div>
</section>
