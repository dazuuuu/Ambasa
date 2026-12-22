<?php /** @var array $trips, bool $linked, string $date, bool $isToday */ ?>
<div class="admin-card">
  <div class="admin-card-title">Passengers</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">Every passenger on your assigned bus's trip(s) for the date below — your route only.</p>
  <form method="get" action="/admin/conductor/passengers" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>Date</label>
      <input type="date" name="date" value="<?= e($date) ?>" required>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>

  <?php if (!$linked): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">This account isn't linked to a staff record yet, so no bus assignment could be found. Ask a superadmin to check it.</p>
  <?php elseif (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No trips assigned to you on this date.</p>
  <?php else: ?>
    <?php foreach ($trips as $trip): ?>
      <div class="admin-card-title" style="font-size:.95rem;margin:18px 0 10px;">
        <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?>
        <span style="font-weight:400;color:var(--admin-text-soft);font-size:.8rem;">
          &middot; <?= e($trip['bus_name']) ?> (<?= e($trip['plate_number']) ?>) &middot; Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
        </span>
      </div>
      <?php if (empty($trip['passengers'])): ?>
        <p style="color:var(--admin-text-soft); font-size:0.85rem;">No passengers booked on this trip.</p>
      <?php else: ?>
        <div style="overflow-x:auto;">
        <table class="admin-table">
          <thead><tr><th>Seat</th><th>Passenger</th><th>Channel</th><th>Phone</th><th>Alights</th><th>Present</th><th>Not on bus</th><th>Got off</th></tr></thead>
          <tbody>
            <?php foreach ($trip['passengers'] as $p): ?>
              <tr>
                <td><?= e($p['seat_label'] ?: $p['seat_number']) ?></td>
                <td><?= e($p['passenger_name']) ?></td>
                <td><span style="background:<?= $p['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:1px 8px; border-radius:4px; font-size:.72rem; font-weight:700; white-space:nowrap;"><?= $p['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span></td>
                <td><?= e($p['phone'] ?: '—') ?></td>
                <td><?= e($p['drop_off_office_name'] ?: '—') ?></td>
                <td>
                  <?php if ($isToday): ?>
                  <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/boarded">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="/admin/conductor/passengers">
                    <input type="hidden" name="boarded" value="<?= $p['boarded'] ? '0' : '1' ?>">
                    <button type="submit" class="<?= $p['boarded'] ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:5px 10px; font-size:0.74rem;">
                      <?= $p['boarded'] ? 'Present ✓' : 'Mark present' ?>
                    </button>
                  </form>
                  <?php else: ?>
                    <?= $p['boarded'] ? 'Yes' : 'No' ?>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($isToday): ?>
                  <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/absent" onsubmit="
                    var reason = prompt('Why is <?= e(addslashes($p['passenger_name'])) ?> not on the bus?', <?= json_encode($p['absent_reason'] ?? '') ?>);
                    if (reason === null || reason.trim() === '') return false;
                    this.querySelector('[name=reason]').value = reason.trim();
                  ">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="/admin/conductor/passengers">
                    <input type="hidden" name="reason">
                    <button type="submit" class="<?= !empty($p['absent_reason']) ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:5px 10px; font-size:0.74rem; <?= !empty($p['absent_reason']) ? 'background:#d33;' : '' ?>">
                      <?= !empty($p['absent_reason']) ? 'Not on bus ✓' : 'Not on bus' ?>
                    </button>
                  </form>
                  <?php if (!empty($p['absent_reason'])): ?>
                    <div style="font-size:.72rem;color:var(--admin-pink);margin-top:2px;"><?= e($p['absent_reason']) ?></div>
                  <?php endif; ?>
                  <?php else: ?>
                    <?= !empty($p['absent_reason']) ? e($p['absent_reason']) : '—' ?>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($isToday): ?>
                  <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/alighted">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="/admin/conductor/passengers">
                    <input type="hidden" name="alighted" value="<?= $p['alighted_at'] ? '0' : '1' ?>">
                    <button type="submit" class="<?= $p['alighted_at'] ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:5px 10px; font-size:0.74rem;">
                      <?= $p['alighted_at'] ? 'Got off ✓' : 'Mark got off' ?>
                    </button>
                  </form>
                  <?php else: ?>
                    <?= $p['alighted_at'] ? 'Yes' : 'No' ?>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
