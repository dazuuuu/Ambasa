<?php
/** @var array $popularDestinations */
$popularDestinations = $popularDestinations ?? [];
?>
<section class="section">
  <div class="container">
    <div class="grid-3">
      <div class="feature-card reveal">
        <div class="photo"></div>
        <h3>Your comfort, our concern</h3>
        <p>Reclining seats, charging ports and onboard refreshments on every long-haul route.</p>
        <a href="/about">Read more</a>
      </div>
      <div class="feature-card reveal" data-reveal-delay="100">
        <div class="photo"></div>
        <h3>100% safe delivery</h3>
        <p>Licensed drivers and regularly serviced coaches get you there safely, on schedule.</p>
        <a href="/about">Read more</a>
      </div>
      <div class="feature-card reveal" data-reveal-delay="200">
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
    <div class="section-head center reveal">
      <span class="eyebrow">Book Now</span>
      <h2>Popular Routes</h2>
      <p>Discover our most sought-after journeys, carefully curated to showcase the best of Kenya's landscapes
        and towns. Explore these top-rated routes and start your adventure with Ambasa Liner today.</p>
      <a href="/destinations" class="btn btn-accent" style="margin-top:22px;">Stations &amp; Stops</a>
    </div>
    <div class="route-list">
      <?php foreach ($popularDestinations as $destination): ?>
        <?= component('public/destinations/destination-card', ['destination' => $destination]) ?>
      <?php endforeach; ?>
    </div>
    <div style="text-align:center; margin-top:40px;">
      <a href="/destinations" class="btn btn-dark">View all destinations</a>
    </div>
  </div>
</section>
