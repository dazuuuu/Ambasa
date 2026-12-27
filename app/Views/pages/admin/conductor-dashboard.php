<?php /** @var array $trips, bool $linked, array|null $bus, bool $allRoutes */
$allRoutes = $allRoutes ?? false;
?>
<?php if ($bus): ?>
  <div class="admin-card" style="display:flex;align-items:center;gap:12px;">
    <div style="width:40px;height:40px;border-radius:10px;background:#2f5fdb;display:flex;align-items:center;justify-content:center;flex:none;">
      <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:22px;height:22px;"><rect x="3" y="6" width="18" height="11" rx="2"/><path d="M3 11h18M7 17v2M17 17v2"/></svg>
    </div>
    <div>
      <div style="font-weight:700;"><?= e($bus['name']) ?></div>
      <div style="font-size:.8rem;color:var(--admin-text-soft);">Plate <?= e($bus['plate_number']) ?></div>
    </div>
    <div style="margin-left:auto;display:flex;gap:8px;">
      <a href="/admin/conductor/passengers" class="admin-btn" style="width:auto;padding:8px 14px;text-decoration:none;font-size:.82rem;">All passengers</a>
      <a href="/admin/conductor/parcels" class="admin-btn" style="width:auto;padding:8px 14px;text-decoration:none;font-size:.82rem;">All parcels</a>
    </div>
  </div>
<?php elseif ($allRoutes): ?>
  <div class="admin-card" style="color:var(--admin-text-soft);font-size:.85rem;">
    Not crewing a specific bus — showing every route's trips today. Pick any one below to open its real manifest.
  </div>
<?php endif; ?>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:12px;">Today's Trips</div>
  <?php if (!$linked): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">
      This account isn't linked to a staff record yet, so no bus assignment could be found. Ask a superadmin to check it.
    </p>
  <?php elseif (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No trips scheduled today.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Route</th><?php if ($allRoutes): ?><th>Bus</th><?php endif; ?><th>Departs</th><th>Passengers</th><th>Parcels</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($trips as $t): ?>
          <tr>
            <td><?= e($t['origin']) ?> &rsaquo; <?= e($t['destination']) ?></td>
            <?php if ($allRoutes): ?><td><?= e($t['bus_name']) ?> (<?= e($t['plate_number']) ?>)</td><?php endif; ?>
            <td><?= e(date('H:i', strtotime($t['departure_time']))) ?></td>
            <td><?= (int) $t['passenger_count'] ?></td>
            <td><?= (int) $t['parcel_count'] ?></td>
            <td><a href="/admin/conductor/trip/<?= (int) $t['id'] ?>">View manifest</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>
