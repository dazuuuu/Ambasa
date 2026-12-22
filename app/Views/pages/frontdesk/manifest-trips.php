<?php /** @var string $date, array $trips */ ?>
<div class="admin-card">
  <div class="admin-card-title">Daily Schedule</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">You can filter buses schedules.</p>
  <form method="get" action="/admin/reports/manifest-trips" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>Buses on date</label>
      <input type="date" name="date" value="<?= e($date) ?>" required>
    </div>
    <div class="field">
      <label>From</label>
      <select disabled><option><?= e($officeName) ?></option></select>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>

  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead><tr><th>Bus</th><th>Bus Type</th><th>Series</th><th>Departure</th><th>Arrival</th><th>Total Tickets</th></tr></thead>
    <tbody>
      <?php if (!$date): ?>
        <tr><td colspan="6" style="background:#5bc0de; color:#fff; font-weight:600;">Please select a date and branch to fetch buses</td></tr>
      <?php elseif (!$trips): ?>
        <tr><td colspan="6">No buses scheduled for this date.</td></tr>
      <?php else: ?>
        <?php foreach ($trips as $trip): ?>
          <tr>
            <td><a href="/admin/reports?tab=passengers&from=<?= e($date) ?>&to=<?= e($date) ?>&trip_id=<?= (int) $trip['id'] ?>"><?= e($trip['bus_name']) ?></a></td>
            <td><?= (int) $trip['total_seats'] ?> Seater</td>
            <td><?= e($trip['plate_number']) ?></td>
            <td><?= e(date('h:i A', strtotime($trip['departure_time']))) ?></td>
            <td><?= $trip['arrived_at'] ? e(date('h:i A', strtotime($trip['arrived_at']))) : '—' ?></td>
            <td><?= (int) $trip['total_tickets'] ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
  </div>
</div>
