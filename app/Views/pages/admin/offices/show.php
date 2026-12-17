<?php
/** @var array $office, int $passengers, float $collected, float $expenses, array $trips, array $staff, array $officeAdmins */
$isSuperadmin = ($_SESSION['admin_role'] ?? 'admin') === 'superadmin';
?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;"><?= e($office['name']) ?> Office</div>
  <div style="display:flex; gap:8px;">
    <?php if ($isSuperadmin): ?>
      <button type="button" class="admin-btn" onclick="document.getElementById('officeEditRow').style.display='block';">Edit Office</button>
    <?php endif; ?>
    <a href="/admin/offices" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Back to Offices</a>
  </div>
</div>

<?php if ($isSuperadmin): ?>
  <div id="officeEditRow" class="admin-card" style="display:none; margin-bottom:20px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Edit Office</div>
    <form method="post" action="/admin/offices/<?= (int) $office['id'] ?>" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
      <?= csrf_field() ?>
      <div class="field" style="margin:0;">
        <label>Name</label>
        <input type="text" name="name" value="<?= e($office['name']) ?>" required>
      </div>
      <div class="field" style="margin:0;">
        <label for="town">Main location (town or city)</label>
        <input id="town" name="main_location" list="towns" required maxlength="100" placeholder="e.g. Moyale" value="<?= e($office['main_location'] ?? '') ?>">
        <datalist id="towns">
          <?php foreach ($towns as $town): ?>
            <option value="<?= e($town) ?>"></option>
          <?php endforeach; ?>
        </datalist>
      </div>
      <div class="field">
        <label>Street / landmark</label>
        <input type="text" name="location" value="<?= e($office['location'] ?? '') ?>">
      </div>
      <div class="field" style="margin:0;">
        <label><input type="checkbox" name="is_major" value="1" <?= !empty($office['is_major']) ? 'checked' : '' ?>> Major office</label>
      </div>
      <button type="submit" class="admin-btn">Save</button>
    </form>
  </div>
<?php endif; ?>

<div class="admin-row admin-row-3" style="margin-bottom:20px;">
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Passengers</div>
    <div class="value"><?= (int) $passengers ?></div>
    <p>All confirmed bookings from this office's trips.</p>
  </div>
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Collected</div>
    <div class="value">KES <?= money($collected) ?></div>
    <p>Cash + M-Pesa actually paid.</p>
  </div>
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Net (after expenses)</div>
    <div class="value">KES <?= number_format($collected - $expenses,2) ?></div>
    <p>Expenses logged · KES <?= number_format($expenses,2) ?></p>
  </div>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:14px;">Staff (<?= count($staff) + count($officeAdmins) ?>)</div>
  <?php if (empty($staff) && empty($officeAdmins)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No staff assigned to this office yet.</p>
  <?php else: ?>
    <table class="admin-table">
      <thead><tr><th>Name</th><th>Role</th><th>Phone / Email</th></tr></thead>
      <tbody>
        <?php foreach ($officeAdmins as $a): ?>
          <tr>
            <td><?= e($a['name']) ?></td>
            <td><span style="color:var(--admin-pink); font-weight:700;">Admin</span></td>
            <td><?= e($a['email']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php foreach ($staff as $s): ?>
          <tr>
            <td><?= e(trim($s['first_name'] . ' ' . ($s['last_name'] ?? ''))) ?></td>
            <td><?= e($s['profession_name'] ?? '—') ?></td>
            <td><?= e($s['phone'] ?: ($s['email'] ?: '—')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:14px;">Trips — Last 7 Days &amp; Upcoming</div>
  <?php if (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No trips for this office yet.</p>
  <?php else: ?>
    <table class="admin-table">
      <thead><tr><th>Route</th><th>Bus</th><th>Date</th><th>Departs</th><th>Fare</th><th>Seats</th><th>Status</th></tr></thead>
      <tbody>
        <?php foreach ($trips as $t): ?>
          <tr>
            <td><a href="/admin/bookings/trip/<?= (int) $t['id'] ?>"><?= e($t['origin']) ?> &rsaquo; <?= e($t['destination']) ?></a></td>
            <td><?= e($t['bus_name']) ?></td>
            <td><?= e(date('d M Y', strtotime($t['travel_date']))) ?></td>
            <td><?= e(date('H:i', strtotime($t['departure_time']))) ?></td>
            <td>KES <?= money($t['price']) ?></td>
            <td><?= (int) $t['seats_taken'] ?>/49</td>
            <td style="text-transform:capitalize;"><?= e($t['status']) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
