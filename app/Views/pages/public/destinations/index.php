<?php
/** @var array $destinations */
?>
<section class="section" style="padding-bottom:0;">
  <div class="container">
    <div class="section-head reveal">
      <span class="eyebrow">Scheduled Trips</span>
      <h2>Every bus and segment running today</h2>
      <p>One bus often covers several bookable legs along its route — pick exactly where you're getting on and off,
        each priced on its own.</p>
    </div>
  </div>
</section>

<section class="section" style="padding-top:26px;">
  <div class="container">
    <?= component('public/destinations/destination-filter') ?>
    <?= component('public/destinations/destination-grid', ['destinations' => $destinations ?? []]) ?>
  </div>
</section>

<section class="section section-muted">
  <div class="container">
    <div class="cta-band reveal">
      <div>
        <h3>Don't see your route?</h3>
        <p>We add new destinations every month &mdash; get in touch and we'll help you plan it.</p>
      </div>
      <a href="/contact" class="btn btn-dark">Contact us</a>
    </div>
  </div>
</section>
