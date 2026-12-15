<?php
/** @var string $from, string $to, string $date, array $trips, string|null $stopOffice */
$stopOffice = $stopOffice ?? null;
?>
<div class="bk-wrap">
  <div class="container">
    <div class="section-head">
      <span class="eyebrow">Available buses</span>
      <h2><?= e($from) ?> &rsaquo; <?= e($to) ?></h2>
      <p>
        <?= e(date('l, j F Y', strtotime($date))) ?>
        <?php if ($stopOffice): ?> &middot; Alighting at <?= e($stopOffice) ?> along the route<?php endif; ?>
      </p>
    </div>

    <?php if (empty($trips)): ?>
      <div class="bk-empty">
        <p>No scheduled buses for this route and date yet. Try another date, or contact us to arrange one.</p>
        <a href="/contact" class="btn btn-outline" style="color:var(--color-ink); border-color:var(--color-border);">Contact Us</a>
      </div>
    <?php else: ?>
      <div class="bk-trip-list">
        <?php foreach ($trips as $trip): $seatsLeft = (int) $trip['total_seats'] - (int) $trip['seats_taken']; ?>
          <div class="bk-trip-card">
            <div class="bk-trip-main">
              <div class="bk-trip-bus"><?= e($trip['bus_name']) ?></div>
              <div class="bk-trip-time">
                <strong><?= e(date('H:i', strtotime($trip['departure_time']))) ?></strong>
                <span><?= e($trip['origin']) ?></span>
              </div>
              <div class="bk-trip-arrow">&rarr;</div>
              <div class="bk-trip-time">
                <strong><?= $seatsLeft ?></strong>
                <span>seats left</span>
              </div>
            </div>
            <div class="bk-trip-side">
              <div class="bk-trip-price">KES <?= money($trip['display_price']) ?></div>
              <?php if ($seatsLeft > 0): ?>
                <a href="/book/<?= (int) $trip['id'] ?>/seats<?= $stopOffice ? '?stop_office=' . urlencode($stopOffice) : '' ?>" class="btn btn-accent">Select Seat</a>
              <?php else: ?>
                <button class="btn" disabled style="background:var(--color-border); color:var(--color-ink-soft);">Fully Booked</button>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
