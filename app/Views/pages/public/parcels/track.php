<?php
/** @var array|null $parcel, bool $searched, string|null $phone */
$phone = $phone ?? '';
$statusLabels = [
    'in_transit' => 'On its way', 'arrived' => 'Arrived — ready for pickup',
    'picked_up' => 'Picked up', 'lost' => 'Being investigated', 'refunded' => 'Refunded',
];
?>
<section class="hero-page">
  <div class="container">
    <div class="breadcrumb"><a href="/">Home</a> &rsaquo; <a href="/parcels">Parcels</a> &rsaquo; Receive</div>
    <h1>Receive a Parcel</h1>
    <p>Enter the parcel code you were given and the phone number on the booking to check its status.</p>
  </div>
</section>

<section class="section" style="padding-top:26px;">
  <div class="container" style="max-width:640px;">
    <div class="form-card">
      <form method="post" action="/parcels/track">
        <?= csrf_field() ?>
        <div class="form-row">
          <div class="field">
            <label>Parcel code</label>
            <input type="text" name="parcel_code" placeholder="e.g. PCL-AB12CD" required>
          </div>
          <div class="field">
            <label>Phone number</label>
            <input type="text" name="phone" placeholder="07XXXXXXXX" required>
          </div>
        </div>
        <button type="submit" class="btn btn-accent">Check Status</button>
      </form>

      <?php if ($searched): ?>
        <?php if ($parcel): ?>
          <div class="bk-summary" style="margin-top:22px;">
            <div class="bk-summary-row"><span>Item</span><span><?= e($parcel['item_name']) ?></span></div>
            <div class="bk-summary-row"><span>Route</span><span><?= e($parcel['origin']) ?> &rsaquo; <?= e($parcel['destination']) ?></span></div>
            <div class="bk-summary-row"><span>Status</span><span><strong><?= e($statusLabels[$parcel['status']] ?? $parcel['status']) ?></strong></span></div>
          </div>

          <div style="display:flex; gap:12px; flex-wrap:wrap; margin-top:18px;">
            <?php if ($parcel['status'] === 'arrived'): ?>
              <form method="post" action="/parcels/track/confirm" onsubmit="return confirm('Only confirm this once you physically have the parcel in hand.');">
                <?= csrf_field() ?>
                <input type="hidden" name="parcel_code" value="<?= e($parcel['parcel_code']) ?>">
                <input type="hidden" name="phone" value="<?= e($phone) ?>">
                <button type="submit" class="btn btn-accent">Confirm I've Received It</button>
              </form>
            <?php endif; ?>

            <?php if (in_array($parcel['status'], ['arrived', 'picked_up'], true)): ?>
              <a href="/parcels/complaint?parcel_code=<?= e($parcel['parcel_code']) ?>&amp;office_id=<?= (int) $parcel['destination_office_id'] ?>&amp;subject=<?= urlencode('Damaged or missing items') ?>" class="btn btn-dark">Report Damaged / An Issue</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <p class="form-status error" style="margin-top:18px;">No parcel found with that code and phone number. Double-check them, or contact the office directly.</p>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</section>
