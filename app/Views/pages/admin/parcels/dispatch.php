<?php
/** @var array $parcels, string $from, string $to, ?int $sendingOffice, ?int $receivingOffice, array $offices,
 *  array $trips, array $buses
 */
?>
<div class="admin-card">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title">Dispatch</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">Filter report for different vehicles and Trips.</p>
    </div>
    <div style="white-space:nowrap;">
      <button type="button" class="admin-logout" style="width:auto; padding:7px 14px; background:#2f7bd6; color:#fff; border-color:#2f7bd6;" onclick="openDispatchModal('trip')">Dispatch to Trip</button>
      <button type="button" class="admin-logout" style="width:auto; padding:7px 14px; background:#2f7bd6; color:#fff; border-color:#2f7bd6;" onclick="openDispatchModal('van')">Dispatch to Van</button>
    </div>
  </div>

  <form method="get" id="dispatchFilterForm" class="admin-row admin-row-2b" style="margin:16px 0;">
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
      <input type="date" name="from" value="<?= e($from) ?>">
    </div>
    <div class="field">
      <label>end_date</label>
      <input type="date" name="to" value="<?= e($to) ?>">
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>

  <div style="overflow-x:auto;">
  <table class="admin-table" id="dispatchTable">
    <thead>
      <tr>
        <th><input type="checkbox" id="dispatchSelectAll"></th>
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
        <tr><td colspan="9">No undispatched parcels match this filter.</td></tr>
      <?php endif; ?>
      <?php foreach ($parcels as $p): ?>
        <tr class="dispatch-row" style="cursor:pointer;">
          <td><input type="checkbox" class="dispatch-check" name="parcel_ids[]" value="<?= (int) $p['id'] ?>"></td>
          <td><?= e($p['parcel_code']) ?></td>
          <td><?= e($p['item_name']) ?></td>
          <td><?= e($p['origin_name'] ?: $p['origin']) ?></td>
          <td><?= e($p['destination_name'] ?: $p['destination']) ?></td>
          <td><?= e($p['sender_name']) ?></td>
          <td><?= e($p['sender_phone']) ?></td>
          <td><?= e($p['recipient_name']) ?></td>
          <td><?= e($p['recipient_phone']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<div id="dispatchModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45); z-index:1000; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:6px; padding:20px 24px; width:100%; max-width:380px;">
    <div style="font-weight:700; font-size:1.05rem; margin-bottom:14px;" id="dispatchModalTitle">Dispatch</div>
    <form method="post" action="/admin/parcels/dispatch" id="dispatchForm">
      <?= csrf_field() ?>
      <input type="hidden" name="mode" id="dispatchMode" value="trip">
      <div id="dispatchParcelIdsHolder"></div>

      <div class="field" style="margin-bottom:12px;" id="dispatchTripField">
        <label>Trip</label>
        <select name="trip_id">
          <option value="">---------</option>
          <?php foreach ($trips as $t): ?>
            <option value="<?= (int) $t['id'] ?>"><?= e(date('Y-m-d', strtotime($t['travel_date']))) ?> &middot; <?= e($t['origin']) ?>-<?= e($t['destination']) ?> &middot; <?= e($t['bus_name'] ?: 'Unassigned') ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" style="margin-bottom:18px; display:none;" id="dispatchVanField">
        <label>Vehicle</label>
        <select name="bus_id">
          <option value="">---------</option>
          <?php foreach ($buses as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['plate_number']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="display:flex; justify-content:space-between;">
        <button type="button" class="admin-logout" style="width:auto; padding:8px 18px;" onclick="document.getElementById('dispatchModal').style.display='none';">Close</button>
        <button type="submit" class="admin-btn" style="width:auto; padding:8px 18px;">Dispatch</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('dispatchSelectAll').addEventListener('change', function () {
  document.querySelectorAll('.dispatch-check').forEach(function (c) { c.checked = this.checked; }, this);
});

// Clicking anywhere on a parcel's own row selects it — staff shouldn't have
// to aim for the tiny checkbox to pick the parcel they mean to dispatch.
document.querySelectorAll('.dispatch-row').forEach(function (row) {
  row.addEventListener('click', function (event) {
    if (event.target.closest('input, a, button')) return;
    var box = row.querySelector('.dispatch-check');
    if (box) box.checked = !box.checked;
  });
});

function openDispatchModal(mode) {
  var checked = Array.prototype.slice.call(document.querySelectorAll('.dispatch-check:checked'));
  if (!checked.length) { alert('Select at least one parcel first.'); return; }

  document.getElementById('dispatchMode').value = mode;
  document.getElementById('dispatchModalTitle').textContent = mode === 'trip' ? 'Dispatch to Trip' : 'Dispatch to Van';
  document.getElementById('dispatchTripField').style.display = mode === 'trip' ? 'block' : 'none';
  document.getElementById('dispatchVanField').style.display = mode === 'van' ? 'block' : 'none';

  var holder = document.getElementById('dispatchParcelIdsHolder');
  holder.innerHTML = '';
  checked.forEach(function (c) {
    var input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'parcel_ids[]';
    input.value = c.value;
    holder.appendChild(input);
  });

  document.getElementById('dispatchModal').style.display = 'flex';
}
</script>
