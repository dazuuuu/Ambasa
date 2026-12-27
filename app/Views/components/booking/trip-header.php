<div class="admin-card" style="margin-bottom:20px;">
  <div style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title">Trip</div>
      <h2 style="font-size:1.1rem; margin:4px 0 10px; text-transform:none;">
        <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?> &middot; <?= e($trip['bus_name']) ?>
      </h2>
      <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:0;">
        <?= e(date('l, j F Y', strtotime($trip['travel_date']))) ?> &middot;
        Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?> &middot;
        Fare KES <?= money($trip['price']) ?>
        <?php if ($trip['status'] === 'departed'): ?> &middot; <span style="color:var(--admin-blue, #2563eb); font-weight:700;">Departed <?= $trip['actual_departure_at'] ? e(date('H:i', strtotime($trip['actual_departure_at']))) : '' ?></span>
        <?php elseif ($trip['status'] === 'arrived'): ?> &middot; <span style="color:var(--admin-green); font-weight:700;">Arrived</span><?php endif; ?>
      </p>
    </div>
    <?php if (!empty($deskBooking)): ?>
      <div class="desk-row no-print">
        <a class="admin-logout" href="/admin/travel-list?date=<?= e($trip['travel_date']) ?>&amp;trip_id=<?= (int)$trip['id'] ?>">Travel List</a>
        <a class="admin-logout" href="/admin/reports/manifest/<?= (int)$trip['id'] ?>">Passenger Manifest</a>
        <a class="admin-logout" href="/admin/bookings?date=<?= e($trip['travel_date']) ?>">Change trip</a>
      </div>
    <?php else: ?>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>/manifest.xlsx" class="admin-btn" style="padding:8px 14px; text-decoration:none;">Travel Manifest (Excel)</a>
      <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>/parcel-manifest.xlsx" class="admin-logout" style="width:auto; padding:8px 14px; text-decoration:none;">Parcel Manifest (Excel)</a>
      <?php if ($canEndTrip): ?>
        <a href="/admin/conductor/trip/<?= (int) $trip['id'] ?>" class="admin-logout" style="width:auto; padding:8px 14px; text-decoration:none;">Mark passengers present / absent</a>
      <?php endif; ?>
      <?php if ($trip['status'] === 'scheduled' && $canEndTrip): ?>
        <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/departed" onsubmit="return confirm('Check out this bus from <?= e($trip['origin']) ?> now? Every stop and the final office will be notified.');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 14px; color:#2563eb; border-color:#2563eb;">Check Out (Departed)</button>
        </form>
      <?php endif; ?>
      <?php if ($trip['status'] !== 'arrived' && $canEndTrip): ?>
        <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/arrived" onsubmit="return confirm('Check in this bus and end the trip — notify every parcel it carried, sender told it arrived safely, recipient told to come collect it?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 14px; color:var(--admin-green); border-color:var(--admin-green);">Check In (Arrived) — End Trip</button>
        </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>
