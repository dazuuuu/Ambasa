<?php
/** @var array $passengers */
$allPaid = !array_filter($passengers, fn ($p) => $p['payment_status'] !== 'paid');
$first = $passengers[0] ?? null;
?>
<div class="bk-seatpage">
  <div class="bk-seatcard bk-seatcard-solo">
    <div class="bk-seatcard-main">
      <div class="section-head center" style="margin-bottom:10px;">
        <span class="eyebrow">Booking confirmed</span>
        <h2 style="margin:4px 0;"><?= $allPaid ? 'You are all set!' : 'Payment pending' ?></h2>
        <p style="margin:0;">
          <?= $allPaid
              ? 'Your payment was received — here is your receipt.'
              : 'Still confirming your payment. Refresh in a moment, or contact the office with your receipt number.' ?>
        </p>
      </div>

      <?php if ($first): ?>
        <div class="bk-summary" style="margin:14px 0 16px;">
          <div class="bk-summary-row"><span>Route</span><span><?= e($first['origin']) ?> &rsaquo; <?= e($first['destination']) ?></span></div>
          <div class="bk-summary-row"><span>Bus</span><span><?= e($first['bus_name']) ?><?= !empty($first['plate_number']) ? ' (' . e($first['plate_number']) . ')' : '' ?></span></div>
          <?php if (!empty($first['driver_name'])): ?>
            <div class="bk-summary-row"><span>Driver</span><span><?= e($first['driver_name']) ?></span></div>
          <?php endif; ?>
          <div class="bk-summary-row"><span>Travel date</span><span><?= e(date('d M Y', strtotime($first['travel_date']))) ?></span></div>
          <div class="bk-summary-row"><span>Departure</span><span><?= e(date('H:i', strtotime($first['departure_time']))) ?></span></div>
        </div>
      <?php endif; ?>

      <div class="bk-summary" style="margin-bottom:16px;">
        <?php foreach ($passengers as $p): ?>
          <div class="bk-summary-row" style="align-items:flex-start;">
            <span>
              <strong><?= e($p['passenger_name']) ?></strong> &middot; Seat <?= e($p['seat_label'] ?? $p['seat_number']) ?><br>
              <small style="color:var(--color-ink-soft);">Receipt <?= e($p['receipt_number']) ?></small>
            </span>
            <a href="/book/receipt/<?= e($p['receipt_number']) ?>?download=pdf" class="btn btn-dark" style="padding:8px 16px; font-size:0.76rem;">Download PDF</a>
          </div>
        <?php endforeach; ?>
      </div>

      <p style="text-align:center;"><a href="/" class="btn btn-outline" style="color:var(--color-ink); border-color:var(--color-border);">Back to Home</a></p>
    </div>
  </div>
</div>
