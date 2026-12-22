<?php /** @var int $tripId, array|null $trip, array $passengers, array $parcels */
$parcels = $parcels ?? [];
?>
<a href="/admin/conductor" style="display:inline-block;margin-bottom:12px;font-size:.85rem;">&larr; Back to Today's Trips</a>

<?php if ($trip): ?>
<div class="admin-card" style="margin-bottom:14px;">
  <div class="admin-card-title"><?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?></div>
  <div style="font-size:.85rem;color:var(--admin-text-soft);margin-top:4px;">
    <?= e($trip['bus_name']) ?> (<?= e($trip['plate_number']) ?>) &middot; Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
  </div>
</div>
<?php endif; ?>

<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Passengers · seat order</div>
  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No passengers booked yet.</p>
  <?php else: ?>
    <?php foreach ($passengers as $p): ?>
      <div style="display:flex;align-items:center;gap:10px;padding:10px 0;border-bottom:1px solid var(--admin-border);">
        <div style="width:34px;height:34px;border-radius:8px;background:var(--admin-panel-alt);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:.8rem;flex:none;">
          <?= e($p['seat_label'] ?: $p['seat_number']) ?>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="font-weight:600;overflow-wrap:anywhere;">
            <?= e($p['passenger_name']) ?>
            <span style="background:<?= $p['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:1px 8px; border-radius:4px; font-size:.68rem; font-weight:700; margin-left:6px;"><?= $p['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span>
          </div>
          <div style="font-size:.78rem;color:var(--admin-text-soft);">
            <?= e($p['phone'] ?: 'No phone') ?>
            <?= $p['drop_off_office_name'] ? ' · Alights ' . e($p['drop_off_office_name']) : '' ?>
          </div>
          <?php if (!empty($p['absent_reason'])): ?>
            <div style="font-size:.76rem;color:var(--admin-pink);font-weight:600;margin-top:2px;">Not on bus: <?= e($p['absent_reason']) ?></div>
          <?php endif; ?>
        </div>
        <div style="display:flex;flex-direction:column;gap:6px;flex:none;">
          <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/boarded">
            <?= csrf_field() ?>
            <input type="hidden" name="boarded" value="<?= $p['boarded'] ? '0' : '1' ?>">
            <button type="submit" class="<?= $p['boarded'] ? 'admin-btn' : 'admin-logout' ?>" style="width:100%; padding:5px 10px; font-size:0.74rem;">
              <?= $p['boarded'] ? 'Present ✓' : 'Mark present' ?>
            </button>
          </form>
          <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/absent" onsubmit="
            var reason = prompt('Why is <?= e(addslashes($p['passenger_name'])) ?> not on the bus?', <?= json_encode($p['absent_reason'] ?? '') ?>);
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
