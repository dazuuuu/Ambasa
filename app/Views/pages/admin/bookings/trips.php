<?php
/** @var array $trips, array $buses, bool $isSuperadmin, bool $canAssignBus, string $browseDate, bool $isToday, bool $showAll, bool $hasOwnOffice */
$canAssignBus = $canAssignBus ?? false;
$browseDate = $browseDate ?? date('Y-m-d');
$isToday = $isToday ?? ($browseDate === date('Y-m-d'));
$showAll = $showAll ?? false;
$hasOwnOffice = $hasOwnOffice ?? false;
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Jump to a date</div>
  <form method="get" action="/admin/bookings" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap;">
    <div class="field" style="margin:0;">
      <label for="travelDate">Date</label>
      <input id="travelDate" type="date" name="date" value="<?= e($browseDate) ?>" min="<?= e(date('Y-m-d')) ?>">
    </div>
    <?php if (!$showAll): ?><input type="hidden" name="all" value="0"><?php endif; ?>
    <button type="submit" class="admin-btn">View trips on this date</button>
    <?php if (!$isToday): ?>
      <a href="/admin/bookings" class="admin-logout" style="width:auto; padding:10px 16px; text-decoration:none;">Back to today</a>
    <?php endif; ?>
  </form>
</div>

<div class="admin-card">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">
      <?= $isToday ? "Today's Trips — " . e(date('l, j F Y', strtotime($browseDate))) : 'Trips on ' . e(date('l, j F Y', strtotime($browseDate))) ?>
    </div>
    <?php if ($isSuperadmin): ?>
      <a href="/admin/bookings/trips/create" class="admin-btn">Schedule Trip</a>
    <?php endif; ?>
  </div>

  <?php if ($hasOwnOffice): ?>
    <p style="font-size:0.84rem; margin:0 0 16px;">
      <?php if ($showAll): ?>
        Showing all offices.
        <a href="?<?= http_build_query(array_filter(['date' => $isToday ? null : $browseDate, 'all' => '0'], fn($v) => $v !== null)) ?>">Show only my office's trips</a>
      <?php else: ?>
        Showing only your office's trips.
        <a href="?<?= http_build_query(array_filter(['date' => $isToday ? null : $browseDate])) ?>">Show every office's trips</a>
      <?php endif; ?>
    </p>
  <?php endif; ?>

  <?php if (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">
      No trips available on this date. Try another date.
    </p>
  <?php else: ?>
    <table style="width:100%; border-collapse:collapse;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Office</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Route</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Bus</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Date</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Departs</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Fare</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Seats</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($trips as $t): ?>
          <tr style="font-size:0.85rem;">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e($t['office_name'] ?? '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($t['origin']) ?> &rsaquo; <?= e($t['destination']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e($t['bus_name']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(date('d M Y', strtotime($t['travel_date']))) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e(date('H:i', strtotime($t['departure_time']))) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">KES <?= money($t['price']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= (int) $t['seats_taken'] ?>/<?= (int) $t['total_seats'] ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right; white-space:nowrap;">
              <a href="/admin/bookings/trip/<?= (int) $t['id'] ?>#seatMap" class="admin-btn" style="padding:6px 14px;">Book</a>
              <a href="/admin/travel-list?trip_id=<?= (int) $t['id'] ?>" class="admin-logout" style="width:auto; padding:6px 14px; text-decoration:none;">Travel List</a>
              <?php if ($canAssignBus): ?>
                <button type="button" class="admin-logout" style="width:auto; padding:6px 10px;" onclick="document.getElementById('tripAssignBus<?= (int) $t['id'] ?>').style.display='table-row';">Assign Bus</button>
              <?php endif; ?>
              <?php if ($isSuperadmin): ?>
                <button type="button" class="admin-logout" style="width:auto; padding:6px 10px;" onclick="document.getElementById('tripEdit<?= (int) $t['id'] ?>').style.display='table-row';">Edit</button>
                <form method="post" action="/admin/bookings/trips/<?= (int) $t['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this trip and its bookings?');">
                  <?= csrf_field() ?>
                  <button type="submit" class="admin-logout" style="width:auto; padding:6px 10px; color:var(--admin-red, #d33);">Delete</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php if ($canAssignBus): ?>
          <tr id="tripAssignBus<?= (int) $t['id'] ?>" style="display:none; background:var(--admin-bg-muted, rgba(127,127,127,0.04));">
            <td colspan="8">
              <form method="post" action="/admin/bookings/trips/<?= (int) $t['id'] ?>/assign-bus" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; padding:10px 0;">
                <?= csrf_field() ?>
                <div class="field" style="margin:0;">
                  <label>Bus travelling today</label>
                  <select name="bus_id" required>
                    <?php foreach ($buses as $bus): ?>
                      <option value="<?= (int) $bus['id'] ?>" <?= (int) $bus['id'] === (int) $t['bus_id'] ? 'selected' : '' ?>><?= e($bus['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="submit" class="admin-btn">Save Assignment</button>
              </form>
            </td>
          </tr>
          <?php endif; ?>
          <?php if ($isSuperadmin): ?>
          <tr id="tripEdit<?= (int) $t['id'] ?>" style="display:none; background:var(--admin-bg-muted, rgba(127,127,127,0.04));">
            <td colspan="8">
              <form method="post" action="/admin/bookings/trips/<?= (int) $t['id'] ?>/edit" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; padding:10px 0;">
                <?= csrf_field() ?>
                <div class="field" style="margin:0;">
                  <label>Bus</label>
                  <select name="bus_id" required>
                    <?php foreach ($buses as $bus): ?>
                      <option value="<?= (int) $bus['id'] ?>" <?= (int) $bus['id'] === (int) $t['bus_id'] ? 'selected' : '' ?>><?= e($bus['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="field" style="margin:0;">
                  <label>Origin</label>
                  <input type="text" name="origin" value="<?= e($t['origin']) ?>" required>
                </div>
                <div class="field" style="margin:0;">
                  <label>Destination</label>
                  <input type="text" name="destination" value="<?= e($t['destination']) ?>" required>
                </div>
                <div class="field" style="margin:0;">
                  <label>Date</label>
                  <input type="date" name="travel_date" value="<?= e($t['travel_date']) ?>" required>
                </div>
                <div class="field" style="margin:0;">
                  <label>Departs</label>
                  <input type="time" name="departure_time" value="<?= e(date('H:i', strtotime($t['departure_time']))) ?>" required>
                </div>
                <div class="field" style="margin:0;">
                  <label>Fare</label>
                  <input type="number" step="1" min="0" name="price" value="<?= (float) $t['price'] ?>" required>
                </div>
                <button type="submit" class="admin-btn">Save</button>
              </form>
            </td>
          </tr>
          <?php endif; ?>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
