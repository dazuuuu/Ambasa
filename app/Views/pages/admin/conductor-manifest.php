<?php /** @var int $tripId, array|null $trip, array $passengers, array $parcels */
$parcels = $parcels ?? [];
?>
<a href="/admin/conductor" style="display:inline-block;margin-bottom:12px;font-size:.85rem;">&larr; Back to Today's Trips</a>

<?php
$tripDue = $trip ? strtotime($trip['travel_date'] . ' ' . $trip['departure_time']) : 0;
$isOverdue = $trip && $tripDue < time() && $trip['status'] === 'scheduled';
?>
<?php if ($trip): ?>
<div class="admin-card" style="margin-bottom:14px;">
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
    <div>
      <div class="admin-card-title"><?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?></div>
      <div style="font-size:.85rem;color:var(--admin-text-soft);margin-top:4px;">
        <?= e($trip['bus_name']) ?> (<?= e($trip['plate_number']) ?>) &middot; Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
        &middot; Status: <?= e(ucfirst($trip['status'])) ?>
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <?php if ($trip['status'] === 'scheduled'): ?>
        <form method="post" action="/admin/conductor/trip/<?= (int) $tripId ?>/departed" onsubmit="return confirm('Mark this trip departed now?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-btn" style="width:auto;padding:8px 14px;font-size:.82rem;">Mark departed</button>
        </form>
      <?php elseif ($trip['status'] === 'departed'): ?>
        <form method="post" action="/admin/conductor/trip/<?= (int) $tripId ?>/arrived" onsubmit="return confirm('Mark this trip + all its parcels arrived?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-btn" style="width:auto;padding:8px 14px;font-size:.82rem;">Mark arrived</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
  <?php if ($isOverdue): ?>
    <div style="margin-top:10px;padding:8px 12px;border-radius:8px;background:#fdecea;color:#c0392b;font-size:.82rem;font-weight:600;">
      Overdue — scheduled departure already passed. You can still mark departed/arrived whenever ready.
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Passengers · seat order</div>
  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No passengers booked yet.</p>
  <?php else: ?>
    <form method="post" action="/admin/conductor/passengers/bulk" id="manifestBulkForm" style="margin-bottom:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <?= csrf_field() ?>
      <input type="hidden" name="return" value="/admin/conductor/trip/<?= (int) $tripId ?>">
      <label style="display:flex;align-items:center;gap:6px;font-size:.78rem;"><input type="checkbox" id="manifestSelectAll"> Select all</label>
      <span style="font-size:.78rem;color:var(--admin-text-soft);" id="manifestBulkCount">0 selected</span>
      <button type="submit" name="bulk_action" value="present" class="admin-btn" style="width:auto;padding:6px 12px;font-size:.76rem;">Mark selected present</button>
      <button type="submit" name="bulk_action" value="not_present" class="admin-logout" style="width:auto;padding:6px 12px;font-size:.76rem;">Mark selected not present</button>
      <button type="submit" name="bulk_action" value="got_off" class="admin-btn" style="width:auto;padding:6px 12px;font-size:.76rem;">Mark selected got off</button>
    </form>
    <?php foreach ($passengers as $p): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--admin-border);">
        <input type="checkbox" class="manifest-bulk-check" form="manifestBulkForm" name="ids[]" value="<?= (int) $p['id'] ?>" style="flex:none;">
        <div style="width:34px;height:34px;border-radius:8px;background:var(--admin-panel-alt);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.8rem;flex:none;">
          <?= e($p['seat_label'] ?: $p['seat_number']) ?>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-weight:600;overflow-wrap:anywhere;">
            <?= e($p['passenger_name']) ?>
            <span style="background:<?= $p['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:1px 8px; border-radius:4px; font-size:.68rem; font-weight:700; margin-left:6px;"><?= $p['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span>
          </div>
          <div style="font-size:.78rem;color:var(--admin-text-soft);">
            <?= phone_cc($p['phone']) ?>
            &middot; ID <?= e($p['id_number'] ?: '—') ?>
            &middot; Pickup <?= e($p['pickup_point'] ?: $trip['origin']) ?>
            &middot; Drop-off <?= e($p['dropoff_point'] ?: ($p['drop_off_office_name'] ?: $trip['destination'])) ?>
            <?php if (!empty($p['has_parcel'])): ?>
              &middot; Parcel <?= e($p['pnr'] ?: '—') ?>
            <?php endif; ?>
          </div>
          <?php if (!empty($p['absent_reason'])): ?>
            <div style="font-size:.76rem;color:var(--admin-pink);font-weight:600;margin-top:2px;">Not on bus: <?= e($p['absent_reason']) ?></div>
          <?php endif; ?>
        </div>
        <div style="display:flex;flex-direction:column;gap:6px;flex:none;">
          <a href="/admin/receipt/ticket/<?= (int) $p['id'] ?>?preview=1" target="_blank" class="admin-btn" style="width:100%;padding:5px 10px;font-size:0.74rem;text-align:center;text-decoration:none;">View ticket</a>
          <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/boarded">
            <?= csrf_field() ?>
            <input type="hidden" name="boarded" value="<?= $p['boarded'] ? '0' : '1' ?>">
            <button type="submit" class="<?= $p['boarded'] ? 'admin-btn' : 'admin-logout' ?>" style="width:100%; padding:5px 10px; font-size:0.74rem;">
              <?= $p['boarded'] ? 'Present ✓' : 'Mark present' ?>
            </button>
          </form>
          <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/absent" onsubmit="
            var reason = prompt('Why is <?= e(addslashes($p['passenger_name'])) ?> not on the bus?', <?= e(json_encode($p['absent_reason'] ?? '')) ?>);
            if (reason === null || reason.trim() === '') return false;
            this.querySelector('[name=reason]').value = reason.trim();
          ">
            <?= csrf_field() ?>
            <input type="hidden" name="reason">
            <button type="submit" class="<?= !empty($p['absent_reason']) ? 'admin-btn' : 'admin-logout' ?>" style="width:100%; padding:5px 10px; font-size:0.74rem; <?= !empty($p['absent_reason']) ? 'background:#d33;' : '' ?>">
              <?= !empty($p['absent_reason']) ? 'Not on bus ✓' : 'Not on bus' ?>
            </button>
          </form>
          <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/alighted">
            <?= csrf_field() ?>
            <input type="hidden" name="alighted" value="<?= $p['alighted_at'] ? '0' : '1' ?>">
            <button type="submit" class="<?= $p['alighted_at'] ? 'admin-btn' : 'admin-logout' ?>" style="width:100%; padding:5px 10px; font-size:0.74rem;">
              <?= $p['alighted_at'] ? 'Got off ✓' : 'Mark got off' ?>
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:12px;">Parcels on this trip</div>
  <?php if (empty($parcels)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No parcels on this trip.</p>
  <?php else: ?>
    <?php foreach ($parcels as $parcel): ?>
      <div style="padding:10px 0;border-bottom:1px solid var(--admin-border);">
        <div style="display:flex;justify-content:space-between;gap:8px;">
          <div style="font-weight:600;"><?= e($parcel['parcel_code']) ?> · <?= e($parcel['item_name']) ?></div>
          <div style="font-size:.78rem;color:var(--admin-text-soft);"><?= e(ucfirst(str_replace('_',' ',$parcel['status']))) ?></div>
        </div>
        <div style="font-size:.78rem;color:var(--admin-text-soft);margin:4px 0 8px;">
          <?= e($parcel['sender_name']) ?> → <?= e($parcel['recipient_name']) ?> · <?= e($parcel['destination']) ?>
        </div>
        <div style="margin-bottom:8px;">
          <a href="/admin/receipt/parcel/<?= (int) $parcel['id'] ?>?preview=1" target="_blank" class="admin-btn" style="width:100%;padding:6px 8px;font-size:0.74rem;text-align:center;text-decoration:none;display:block;">View receipt (<?= e($parcel['parcel_code']) ?>)</a>
        </div>
        <div style="display:flex;gap:8px;">
          <form method="post" action="/admin/conductor/parcel/<?= (int) $parcel['id'] ?>/loaded" style="flex:1;">
            <?= csrf_field() ?>
            <input type="hidden" name="loaded" value="<?= $parcel['conductor_loaded_at'] ? '0' : '1' ?>">
            <button type="submit" class="<?= $parcel['conductor_loaded_at'] ? 'admin-btn' : 'admin-logout' ?>" style="width:100%; padding:6px 8px; font-size:0.74rem;">
              <?= $parcel['conductor_loaded_at'] ? 'On board ✓' : 'Mark on board' ?>
            </button>
          </form>
          <form method="post" action="/admin/conductor/parcel/<?= (int) $parcel['id'] ?>/arrived" style="flex:1;">
            <?= csrf_field() ?>
            <input type="hidden" name="arrived" value="<?= $parcel['conductor_arrived_at'] ? '0' : '1' ?>">
            <button type="submit" class="<?= $parcel['conductor_arrived_at'] ? 'admin-btn' : 'admin-logout' ?>" style="width:100%; padding:6px 8px; font-size:0.74rem;">
              <?= $parcel['conductor_arrived_at'] ? 'Arrived ✓' : 'Mark arrived' ?>
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php if (!empty($passengers)): ?>
<script>
(() => {
  const countEl = document.getElementById('manifestBulkCount');
  const checks = document.querySelectorAll('.manifest-bulk-check');
  function refresh() {
    countEl.textContent = document.querySelectorAll('.manifest-bulk-check:checked').length + ' selected';
  }
  checks.forEach(cb => cb.addEventListener('change', refresh));
  document.getElementById('manifestSelectAll').addEventListener('change', (e) => {
    checks.forEach(cb => { cb.checked = e.target.checked; });
    refresh();
  });
})();
</script>
<?php endif; ?>
