<?php /** @var array $trips, bool $linked */ ?>
<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:12px;">Today's Trips</div>

  <?php if (!$linked): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">
      This account isn't linked to a staff record yet, so no bus assignment could be found. Ask a superadmin to check it.
    </p>
  <?php elseif (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No trips assigned to you today.</p>
  <?php else: ?>
    <?php foreach ($trips as $t): ?>
      <div style="display:flex; align-items:center; justify-content:space-between; padding:12px 0; border-bottom:1px solid var(--admin-border);">
        <div>
          <div style="font-weight:600;"><?= e($t['origin']) ?> &rsaquo; <?= e($t['destination']) ?></div>
          <div style="font-size:0.8rem; color:var(--admin-text-soft);">
            <?= e($t['bus_name']) ?> (<?= e($t['plate_number']) ?>) &middot; Departs <?= e(date('H:i', strtotime($t['departure_time']))) ?>
            &middot; <?= (int) $t['passenger_count'] ?> passenger(s)
          </div>
        </div>
        <a href="/admin/conductor/trip/<?= (int) $t['id'] ?>" class="admin-btn" style="text-decoration:none;">View Manifest</a>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
