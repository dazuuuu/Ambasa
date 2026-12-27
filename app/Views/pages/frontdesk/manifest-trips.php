<?php /** @var string $date, array $trips, array $offices, int $officeId, array $buses, array $driverStaff, array $crewStaff */ ?>
<div class="admin-card">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title">Daily Schedule</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">You can filter buses schedules.</p>
    </div>
    <button type="button" class="admin-btn" style="width:auto; padding:8px 16px;" onclick="document.getElementById('assignManifestModal').style.display='flex';">Assign Manifest</button>
  </div>
  <form method="get" action="/admin/reports/manifest-trips" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>Buses on date</label>
      <input type="date" name="date" value="<?= e($date) ?>" required>
    </div>
    <div class="field">
      <label>From</label>
      <select name="office_id">
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === $officeId ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>

  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead><tr><th>Bus</th><th>Bus Type</th><th>Series</th><th>Driver</th><th>Conductor</th><th>Departure</th><th>Arrival</th><th>Total Tickets</th><th></th></tr></thead>
    <tbody>
      <?php if (!$date): ?>
        <tr><td colspan="9" style="background:#5bc0de; color:#fff; font-weight:600;">Please select a date and branch to fetch buses</td></tr>
      <?php elseif (!$trips): ?>
        <tr><td colspan="9">No buses scheduled for this date.</td></tr>
      <?php else: ?>
        <?php foreach ($trips as $trip): ?>
          <tr>
            <td><?= $trip['bus_name'] ? e($trip['bus_name']) : e($trip['origin'] . ' → ' . $trip['destination']) . ' (no bus assigned)' ?></td>
            <td><?= (int) $trip['total_seats'] ?> Seater</td>
            <td><?= e($trip['plate_number']) ?></td>
            <td><?= e($trip['driver_name'] ?: '—') ?></td>
            <td><?= e($trip['conductor_name'] ?: '—') ?></td>
            <td><?= e(date('h:i A', strtotime($trip['departure_time']))) ?></td>
            <td><?= $trip['arrived_at'] ? e(date('h:i A', strtotime($trip['arrived_at']))) : '—' ?></td>
            <td><?= (int) $trip['total_tickets'] ?></td>
            <td style="white-space:nowrap;">
              <a href="/admin/reports/manifest/<?= (int) $trip['id'] ?>?amt=1" class="admin-logout" style="width:auto;padding:5px 10px;font-size:0.76rem;color:#8a1f1f;border-color:#8a1f1f;text-decoration:none;">View Manifest With Amt</a>
              <a href="/admin/reports/manifest/<?= (int) $trip['id'] ?>?amt=0" class="admin-btn" style="width:auto;padding:5px 10px;font-size:0.76rem;text-decoration:none;">View Manifest</a>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <?php if ($trips): ?>
      <tfoot>
        <tr>
          <th colspan="7" style="text-align:right;">Total (<?= count($trips) ?> bus<?= count($trips) === 1 ? '' : 'es' ?>)</th>
          <th><?= array_sum(array_column($trips,'total_tickets')) ?></th>
          <th></th>
        </tr>
      </tfoot>
    <?php endif; ?>
  </table>
  </div>
</div>

<div id="assignManifestModal" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.45); z-index:1000; align-items:center; justify-content:center;">
  <div style="background:#fff; border-radius:6px; padding:20px 24px; width:100%; max-width:380px;">
    <div style="font-weight:700; font-size:1.05rem; margin-bottom:14px;">Assign Manifest</div>
    <form method="post" action="/admin/manifest/assign-vehicle">
      <?= csrf_field() ?>
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <input type="hidden" name="office_id" value="<?= (int) $officeId ?>">
      <input type="hidden" name="return" value="/admin/reports/manifest-trips?date=<?= e($date) ?>&office_id=<?= (int) $officeId ?>">

      <div class="field" style="margin-bottom:12px;">
        <label>Fleet</label>
        <select name="bus_id" required>
          <option value="">---------</option>
          <?php foreach ($buses as $b): ?>
            <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['plate_number']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" style="margin-bottom:12px;">
        <label>Driver</label>
        <select name="driver_staff_id">
          <option value="">---------</option>
          <?php foreach ($driverStaff as $d): ?>
            <option value="<?= (int) $d['id'] ?>"><?= e(trim($d['first_name'] . ' ' . ($d['last_name'] ?? ''))) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field" style="margin-bottom:18px;">
        <label>Conductor</label>
        <select name="conductor_staff_id">
          <option value="">---------</option>
          <?php foreach ($crewStaff as $c): ?>
            <option value="<?= (int) $c['id'] ?>"><?= e(trim($c['first_name'] . ' ' . ($c['last_name'] ?? ''))) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div style="display:flex; justify-content:space-between;">
        <button type="button" class="admin-logout" style="width:auto; padding:8px 18px;" onclick="document.getElementById('assignManifestModal').style.display='none';">Close</button>
        <button type="submit" class="admin-btn" style="width:auto; padding:8px 18px;">Assign</button>
      </div>
    </form>
  </div>
</div>
