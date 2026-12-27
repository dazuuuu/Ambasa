<?php
/** @var array $parcels, array $offices, ?int $sendingOffice, ?int $receivingOffice, string $from, string $to */
?>
<div class="admin-card">
  <div style="font-size:0.95rem; font-weight:400; text-transform:none; letter-spacing:normal; color:#1b2a3c; margin-bottom:6px;">Receive</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">Filter Parcel for destinations.</p>

  <?php if (\App\Policies\Frontdesk::active()): ?>
  <form class="desk-row" method="get" style="margin:16px 0;">
    <label>Parcel code <input required name="code" autocomplete="off"></label>
    <button class="admin-btn">Find for receipt</button>
  </form>
  <?php endif; ?>

  <form method="get" id="receiveFilterForm" class="admin-row admin-row-2b" style="margin:16px 0;">
    <div class="field">
      <label>Sending office</label>
      <select name="sending_office">
        <option value="0">---------</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $sendingOffice === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Receiving office</label>
      <select name="receiving_office">
        <option value="0">---------</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $receivingOffice === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>start_date</label>
      <input type="date" name="start_date" value="<?= e($from) ?>">
    </div>
    <div class="field">
      <label>end_date</label>
      <input type="date" name="end_date" value="<?= e($to) ?>">
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px; background:#7cb305; border-color:#7cb305;">&#128269; Search</button>
    </div>
  </form>

  <form method="post" action="/admin/parcels/receive" onsubmit="return confirm('Mark the ticked parcels arrived and text every sender and recipient?');">
    <?= csrf_field() ?>
    <?php if (\App\Policies\Frontdesk::active() && !empty($parcels)): ?>
      <input type="hidden" name="code" value="<?= e($parcels[0]['parcel_code']) ?>">
    <?php endif; ?>
    <div style="overflow-x:auto;">
    <table class="admin-table" id="receiveTable">
      <thead>
        <tr>
          <th><input type="checkbox" id="receiveSelectAll"></th>
          <th>Item Code</th>
          <th>Description</th>
          <th>From</th>
          <th>To</th>
          <th>Sender Name</th>
          <th>Sender Phone</th>
          <th>Receiver Name</th>
          <th>Receiver Phone</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$parcels): ?>
          <tr><td colspan="9">No matching parcel in transit for this filter.</td></tr>
        <?php endif; ?>
        <?php foreach ($parcels as $p): ?>
          <tr class="receive-row" style="cursor:pointer;">
            <td><input type="checkbox" class="receive-check" name="parcel_ids[]" value="<?= (int) $p['id'] ?>"></td>
            <td><?= e($p['parcel_code']) ?></td>
            <td><?= e($p['item_name']) ?></td>
            <td><?= e($p['origin_office_name'] ?: $p['origin']) ?></td>
            <td><?= e($p['destination_office_name'] ?: $p['destination']) ?></td>
            <td><?= e($p['sender_name']) ?></td>
            <td><?= e($p['sender_phone']) ?></td>
            <td><?= e($p['recipient_name']) ?></td>
            <td><?= e($p['recipient_phone']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php if ($parcels): ?>
      <button type="submit" class="admin-btn" style="margin-top:14px;">Receive &amp; Notify</button>
    <?php endif; ?>
  </form>
</div>

<script>
var receiveSelectAll = document.getElementById('receiveSelectAll');
if (receiveSelectAll) {
  receiveSelectAll.addEventListener('change', function () {
    document.querySelectorAll('.receive-check').forEach(function (c) { c.checked = this.checked; }, this);
  });
}

// Clicking anywhere on a parcel's own row selects it — staff shouldn't have
// to aim for the tiny checkbox to pick the parcel they mean to receive.
document.querySelectorAll('.receive-row').forEach(function (row) {
  row.addEventListener('click', function (event) {
    if (event.target.closest('input, a, button')) return;
    var box = row.querySelector('.receive-check');
    if (box) box.checked = !box.checked;
  });
});
</script>
