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
                  data-origin-office="<?= (int) $r['office_id'] ?>" data-destination-office="<?= (int) ($r['arrival_office_id'] ?? 0) ?>">
            <?= e($r['origin']) ?> &rsaquo; <?= e($r['destination']) ?> (<?= e($r['office_name']) ?><?= $r['arrival_office_name'] ? ' &rsaquo; ' . e($r['arrival_office_name']) : '' ?>)
          </option>
        <?php endforeach; ?>
      </select>
      <input type="hidden" name="origin" id="originField">
      <input type="hidden" name="destination" id="destinationField">
      <input type="hidden" name="origin_office_id" id="originOfficeField">
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Travelling on (which bus run carries it — needed so marking that bus arrived can notify this parcel)</label>
      <input type="date" name="travel_date" value="<?= e(old($old, 'travel_date') ?: date('Y-m-d')) ?>" min="<?= e(date('Y-m-d')) ?>" required>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Drop-off office (where recipient collects it)</label>
      <select name="destination_office_id" id="destinationOfficeField" required>
        <option value="">Select office</option>
        <?php foreach ($offices as $office): ?>
          <option value="<?= (int) $office['id'] ?>"><?= e($office['name']) ?></option>
        <?php endforeach; ?>
      </select>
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
        <label>Sending cost (KES)</label>
        <input type="number" step="1" min="0" name="cost" value="<?= old($old, 'cost') ?>" required>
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
document.getElementById('routeSelect').addEventListener('change', function () {
  const opt = this.options[this.selectedIndex];
  document.getElementById('originField').value = opt.dataset.origin || '';
  document.getElementById('destinationField').value = opt.dataset.destination || '';
  document.getElementById('originOfficeField').value = opt.dataset.originOffice || '';
  const destOfficeSelect = document.getElementById('destinationOfficeField');
  if (opt.dataset.destinationOffice) {
    destOfficeSelect.value = opt.dataset.destinationOffice;
  }
});

document.getElementById('packagingSelect').addEventListener('change', function () {
  document.getElementById('packagingOtherField').style.display = this.value === 'other' ? 'block' : 'none';
});

document.getElementById('parcelPaymentMethod').addEventListener('change', function () {
  document.getElementById('parcelAmountField').style.display = this.value === 'mpesa' ? 'none' : 'block';
});
</script>
