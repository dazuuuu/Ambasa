<?php
/** @var array $routes, array $offices, bool $mpesaEnabled, array $errors, array $old */
?>
<div class="admin-card" style="max-width:640px;">
  <div class="admin-card-title">Send a Parcel</div>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/parcels" id="parcelForm">
    <?= csrf_field() ?>

    <div class="field" style="margin-bottom:16px;">
      <label>Route</label>
      <select name="route_select" id="routeSelect" required>
        <option value="">Select route</option>
        <?php foreach ($routes as $r): ?>
          <option value="<?= (int) $r['id'] ?>"
                  data-origin="<?= e($r['origin']) ?>" data-destination="<?= e($r['destination']) ?>"
                  <?= (int)($old['route_select'] ?? 0) === (int)$r['id'] ? 'selected' : '' ?>
                  data-price="<?= (float)$r['price'] ?>" data-stops="<?= e(json_encode(array_values($r['stops']))) ?>">
            <?= e($r['origin']) ?> → <?= e($r['destination']) ?> · <?= e(substr($r['departure_time'],0,5)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Travelling on (which bus run carries it — needed so marking that bus arrived can notify this parcel)</label>
      <input type="date" name="travel_date" value="<?= e(old($old, 'travel_date') ?: date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Pickup office</label>
      <select name="pickup_key" required data-old="<?= e($old['pickup_key'] ?? '') ?>"></select>
      <label>Collection office</label>
      <select name="dropoff_key" required data-old="<?= e($old['dropoff_key'] ?? '') ?>"></select>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Parcel</div>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Item name</label>
        <input type="text" name="item_name" value="<?= old($old, 'item_name') ?>" required>
      </div>
      <div class="field">
        <label>Quantity</label>
        <input type="number" min="1" name="quantity" value="<?= old($old, 'quantity') ?: 1 ?>" required>
      </div>
    </div>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Packaging</label>
        <select name="packaging_type" id="packagingSelect">
          <option value="box">Box</option>
          <option value="bale">Bale</option>
          <option value="other">Other</option>
        </select>
      </div>
      <div class="field" id="packagingOtherField" style="display:none;">
        <label>Describe packaging</label>
        <input type="text" name="packaging_other">
      </div>
      <div class="field" id="costField">
        <label>Sending cost (KES, adjustable)</label>
        <input type="number" step="0.01" min="0.01" name="cost" value="<?= old($old, 'cost') ?>" required>
      </div>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Sender</div>
    <div class="admin-row admin-row-3">
      <div class="field">
        <label>Full name</label>
        <input type="text" name="sender_name" value="<?= old($old, 'sender_name') ?>" required>
      </div>
      <div class="field">
        <label>ID number</label>
        <input type="text" name="sender_id_number" value="<?= old($old, 'sender_id_number') ?>">
      </div>
      <div class="field">
        <label>Phone</label>
        <input type="tel" name="sender_phone" placeholder="07XXXXXXXX" value="<?= old($old, 'sender_phone') ?>" required>
      </div>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Recipient</div>
    <div class="admin-row admin-row-3">
      <div class="field">
        <label>Full name</label>
        <input type="text" name="recipient_name" value="<?= old($old, 'recipient_name') ?>" required>
      </div>
      <div class="field">
        <label>ID number</label>
        <input type="text" name="recipient_id_number" value="<?= old($old, 'recipient_id_number') ?>">
      </div>
      <div class="field">
        <label>Phone</label>
        <input type="tel" name="recipient_phone" placeholder="07XXXXXXXX" value="<?= old($old, 'recipient_phone') ?>" required>
      </div>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Payment</div>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Payment method</label>
        <select name="payment_method" id="parcelPaymentMethod">
          <option value="cash">Cash</option>
          <option value="mpesa">M-Pesa prompt<?= $mpesaEnabled ? '' : ' (simulated)' ?></option>
        </select>
      </div>
      <div class="field" id="parcelAmountField">
        <label>Amount paid now (KES)</label>
        <input type="number" step="1" min="0" name="amount_paid" value="0">
      </div>
    </div>

    <div style="display:flex; gap:10px; margin-top:16px;">
      <button type="submit" class="admin-btn">Book Parcel &amp; Record Payment</button>
      <a href="/admin/parcels" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>

<script>
(() => {
  const route = document.getElementById('routeSelect');
  const {pickup_key: pickup, dropoff_key: drop, cost} = route.form.elements;
  function price() {
    const selected = drop.selectedIndex > 0 ? drop : pickup;
    cost.value = selected.selectedOptions[0]?.dataset.price || '';
  }
  function filterStops() {
    [...drop.options].forEach((option,i) => option.disabled = i > 0 && i <= pickup.selectedIndex);
    if (drop.selectedOptions[0]?.disabled) drop.selectedIndex = 0;
  }
  function populate(initial) {
    const data = route.selectedOptions[0].dataset;
    for (const select of [pickup,drop]) {
      select.replaceChildren();
      if (!route.value) continue;
      const endpoint = select === pickup ? data.origin : data.destination;
      for (const stop of [{key:'direct', name:endpoint, price:data.price}, ...JSON.parse(data.stops)]) {
        if (stop.office_id === null) continue;
        const option = new Option(stop.name + ' · KES ' + Number(stop.price).toLocaleString(), stop.key);
        option.dataset.price = stop.price;
        select.add(option);
      }
      if (initial && select.dataset.old) select.value = select.dataset.old;
      if (select.selectedIndex < 0) select.selectedIndex = 0;
    }
    filterStops();
    if (!initial || !cost.value) price();
  }
  route.onchange = () => populate(false);
  pickup.onchange = () => { filterStops(); price(); };
  drop.onchange = price;
  populate(true);
})();

document.getElementById('packagingSelect').addEventListener('change', function () {
  document.getElementById('packagingOtherField').style.display = this.value === 'other' ? 'block' : 'none';
});

document.getElementById('parcelPaymentMethod').addEventListener('change', function () {
  document.getElementById('parcelAmountField').style.display = this.value === 'mpesa' ? 'none' : 'block';
});
</script>
