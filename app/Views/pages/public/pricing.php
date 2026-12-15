<?php
/** @var array $destinations */
$destinations = $destinations ?? [];
?>
<section class="hero hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; Pricing</div>
    <h1>Pricing</h1>
    <p>Straightforward, per-person fares across every route we run.</p>
  </div>
</section>

<section class="section">
  <div class="container reveal">
    <?= component('public/destinations/destination-grid', ['destinations' => $destinations]) ?>
  </div>
</section>

<section class="section section-muted">
  <div class="container">
    <div class="cta-band reveal">
      <div>
        <h3>Travelling with a group?</h3>
        <p>Ask about charter and group rates for 15 or more passengers.</p>
      </div>
      <a href="/contact" class="btn btn-dark">Contact us</a>
    </div>
  </div>
</section>
