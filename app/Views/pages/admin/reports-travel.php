<?php /** @var array $trips, string $from, string $to, int $totalTraveled, int $totalAbsent */ ?>
<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Passengers Travel Report</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">
    Who actually travelled and who was marked not on bus (with the conductor's reason), as recorded at the door.
  </p>
  <form method="get" action="/admin/reports/travel" class="admin-row admin-row-2b" style="margin-bottom:6px;">
    <div class="field">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>
  <div style="display:flex;gap:18px;font-size:.85rem;margin-top:10px;">
    <div><strong><?= (int) $totalTraveled ?></strong> traveled</div>
    <div><strong><?= (int) $totalAbsent ?></strong> not on bus</div>
  </div>
</div>

<?php if (empty($trips)): ?>
  <div class="admin-card"><p style="color:var(--admin-text-soft); font-size:0.88rem;">No recorded outcomes in this date range yet.</p></div>
<?php else: ?>
  <?php foreach ($trips as $trip): ?>
    <div class="admin-card" style="margin-bottom:14px;">
      <div class="admin-card-title" style="font-size:.95rem;">
        <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?>
        <span style="font-weight:400;color:var(--admin-text-soft);font-size:.8rem;">
          &middot; <?= e(date('d M Y', strtotime($trip['travel_date']))) ?> <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
          &middot; <?= e($trip['bus_name']) ?>
        </span>
      </div>
      <div style="overflow-x:auto;margin-top:10px;">
        <table class="admin-table">
          <thead><tr><th>Seat</th><th>Passenger</th><th>Phone</th><th>Outcome</th><th>Reason</th></tr></thead>
          <tbody>
            <?php foreach ($trip['passengers'] as $p): ?>
              <tr>
                <td><?= e($p['seat_label'] ?: $p['seat_number']) ?></td>
                <td><?= e($p['passenger_name']) ?></td>
                <td><?= $p['phone'] ? '<a href="tel:'.e($p['phone']).'">'.e($p['phone']).'</a>' : '—' ?></td>
                <td>
                  <?php if (!empty($p['absent_reason'])): ?>
                    <span style="color:#c0392b;font-weight:600;">Not on bus</span>
                  <?php else: ?>
                    <span style="color:#27ae60;font-weight:600;">Traveled</span>
                  <?php endif; ?>
                </td>
                <td><?= e($p['absent_reason'] ?: '—') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
