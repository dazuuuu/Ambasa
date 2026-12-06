<?php
/** @var array $destinations */
?>
<section class="hero hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; Destinations</div>
    <h1>Destinations</h1>
    <p>Browse every route Ambasa Liner runs today, with live pricing and travel time.</p>
  </div>
</section>

<section class="section">
  <div class="container">
    <?= component('public/destinations/destination-filter') ?>
    <?= component('public/destinations/destination-grid', ['destinations' => $destinations ?? []]) ?>
  </div>
</section>

<section class="section section-muted">
  <div class="container">
    <div class="cta-band">
      <div>
        <h3>Don't see your route?</h3>
        <p>We add new destinations every month &mdash; get in touch and we'll help you plan it.</p>
      </div>
      <a href="/contact" class="btn btn-dark">Contact us</a>
    </div>
  </div>
</section>
