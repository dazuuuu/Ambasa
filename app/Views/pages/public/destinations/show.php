<?php
/** @var array $destination */
$destination = $destination ?? [];
?>
<section class="hero hero-page">
  <div class="container">
    <div class="breadcrumb">
      <a href="/">Home</a> &rsaquo; <a href="/destinations">Destinations</a> &rsaquo;
      <?= e($destination['from'] ?? '') ?> &ndash; <?= e($destination['to'] ?? '') ?>
    </div>
    <h1><?= e($destination['from'] ?? '') ?> <strong>&rsaquo; <?= e($destination['to'] ?? '') ?></strong></h1>
    <p><?= e($destination['description'] ?? '') ?></p>
  </div>
</section>

<section class="section">
  <div class="container">
    <div class="about-grid reveal">
      <div class="about-photo"></div>
      <div class="about-copy">
        <span class="eyebrow">Route Details</span>
        <h2><?= e($destination['from'] ?? '') ?> to <?= e($destination['to'] ?? '') ?></h2>
        <p><?= e($destination['description'] ?? '') ?></p>
        <ul>
          <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
            <span>Travel time: <?= e($destination['duration'] ?? '') ?></span>
          </li>
          <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
            <span>Fare: KSh <?= money($destination['price'] ?? 0) ?> per person</span>
          </li>
          <li>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6L9 17l-5-5"/></svg>
            <span>Daily departures, air-conditioned coach</span>
          </li>
        </ul>
        <a href="/book/results?from=<?= e($destination['from'] ?? '') ?>&amp;to=<?= e($destination['to'] ?? '') ?>&amp;date=<?= e(date('Y-m-d')) ?>" class="btn btn-accent">Book this route</a>
      </div>
    </div>
  </div>
</section>

<section class="section section-muted">
  <div class="container">
    <div class="cta-band reveal">
      <div>
        <h3>Ready to travel <?= e($destination['from'] ?? '') ?> &rsaquo; <?= e($destination['to'] ?? '') ?>?</h3>
        <p>Get in touch and we'll confirm the next available departure.</p>
      </div>
      <a href="/book/results?from=<?= e($destination['from'] ?? '') ?>&amp;to=<?= e($destination['to'] ?? '') ?>&amp;date=<?= e(date('Y-m-d')) ?>" class="btn btn-dark">Book Now</a>
    </div>
  </div>
</section>
