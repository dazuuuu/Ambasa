<?php
/** @var array $trip, array $seats, array $seatLabels, array $errors, array $old, array $pickupPoints, array $dropoffPoints, array $dropoffFares */
sort($seats);
$seatLabels = $seatLabels ?? [];
$old = $old ?? [];
?>
<div class="bk-seatpage">
  <div class="bk-seatcard bk-seatcard-solo">
    <div class="bk-seatcard-main">
      <div class="section-head" style="margin-bottom:10px;">
        <span class="eyebrow"><?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?></span>
        <h2 style="margin:4px 0;">Passenger Details</h2>
        <p style="margin:0;">Seats: <?= e(implode(', ', array_map(fn($s) => $seatLabels[$s] ?? $s, $seats))) ?></p>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="bk-error"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
      <?php endif; ?>

      <form method="post" action="/book/<?= (int) $trip['id'] ?>/passengers" class="bk-compact-form">
        <?= csrf_field() ?>

        <div class="bk-pax-card">
          <div class="bk-field-row">
            <div class="bk-field">
              <label>Pickup</label>
              <?= e($selection['pickup'] ?? $trip['origin']) ?>
            </div>
            <div class="bk-field">
              <label>Drop-off</label>
              <?= e($selection['dropoff'] ?? $trip['destination']) ?>
            </div>
          </div>
          KES <?= money(($selection['fare'] ?? $trip['price']) * count($seats)) ?> total
        </div>

        <?php foreach ($seats as $i => $seat): ?>
          <div class="bk-pax-card">
            <span class="bk-pax-badge">Seat <?= e($seatLabels[$seat] ?? $seat) ?></span>

            <div class="bk-field-row">
              <div class="bk-field">
                <label>First name</label>
                <input type="text" name="first_name[]" autocomplete="section-seat<?= (int)$seat ?> given-name" value="<?= e($old['first_name'][$i] ?? '') ?>" required>
              </div>
              <div class="bk-field">
                <label>Middle name</label>
                <input type="text" name="middle_name[]" autocomplete="section-seat<?= (int)$seat ?> additional-name" value="<?= e($old['middle_name'][$i] ?? '') ?>">
              </div>
            </div>

            <div class="bk-field-row">
              <div class="bk-field">
                <label>Last name (optional)</label>
                <input type="text" name="last_name[]" autocomplete="section-seat<?= (int)$seat ?> family-name" value="<?= e($old['last_name'][$i] ?? '') ?>">
              </div>
              <div class="bk-field">
                <label>Gender</label>
                <select name="gender[]" autocomplete="section-seat<?= (int)$seat ?> sex">
                  <option value="">—</option>
                  <option value="male" <?= ($old['gender'][$i] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
                  <option value="female" <?= ($old['gender'][$i] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                </select>
              </div>
            </div>

            <div class="bk-field-row">
              <div class="bk-field">
                <label>ID number</label>
                <input type="text" name="id_number[]" value="<?= e($old['id_number'][$i] ?? '') ?>">
              </div>
              <div class="bk-field">
                <label><?= $i === 0 ? 'Phone (for M-Pesa payment)' : 'Phone (optional)' ?></label>
                <input type="tel" name="phone[]" autocomplete="section-seat<?= (int)$seat ?> tel" placeholder="07XXXXXXXX" value="<?= e($old['phone'][$i] ?? '') ?>" <?= $i === 0 ? 'required' : '' ?>>
              </div>
            </div>
          </div>
        <?php endforeach; ?>

        <div class="bk-pax-card">
          <label class="bk-checkbox-row">
            <input type="checkbox" id="bkParcelToggle" name="has_parcel" value="1">
            Sending a parcel with this booking?
          </label>

          <div id="bkParcelFields" style="display:none;">
            <p class="bk-note" style="margin:6px 0 10px;">Priced and paid for at the office on pickup.</p>
            <div id="bkParcelRows"></div>
            <button type="button" class="bk-add-link" id="bkAddParcel">+ Add another parcel</button>
          </div>
        </div>

        <button type="submit" class="btn btn-accent btn-block">Continue to Payment</button>
      </form>
    </div>
  </div>
</div>

<template id="bkParcelRowTemplate">
  <div class="bk-field-row bk-parcel-row">
    <div class="bk-field">
      <label>Item name</label>
      <input type="text" name="parcel_item[]" placeholder="e.g. Sack of maize">
    </div>
    <div class="bk-field" style="max-width:120px;">
      <label>Qty (kg)</label>
      <input type="number" step="0.1" min="0" name="parcel_qty[]">
    </div>
    <button type="button" class="bk-remove-link" aria-label="Remove">&times;</button>
  </div>
</template>

<script>
(function () {
  const toggle = document.getElementById('bkParcelToggle');
  const fields = document.getElementById('bkParcelFields');
  const rows = document.getElementById('bkParcelRows');
  const template = document.getElementById('bkParcelRowTemplate');

  function addRow() {
    rows.appendChild(template.content.cloneNode(true));
  }

  toggle.addEventListener('change', () => {
    fields.style.display = toggle.checked ? 'block' : 'none';
    if (toggle.checked && !rows.children.length) addRow();
  });

  document.getElementById('bkAddParcel').addEventListener('click', addRow);

  rows.addEventListener('click', (e) => {
    if (e.target.classList.contains('bk-remove-link')) {
      e.target.closest('.bk-parcel-row').remove();
      if (!rows.children.length) addRow();
    }
  });
})();

</script>
