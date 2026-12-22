<?php
/** @var string $date, array $routes, array $buses, array $drivers, array $assignments */
$visLabel = ['both' => 'Online + Office', 'online' => 'Online only', 'office' => 'Office only'];
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Manifest</div>
  <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:4px 0 14px;">
    Assign a car (bus) and driver to each route for a date. A route can carry more than one
    bus on the same date — each assignment can be shown to online customers, office staff, or both (default).
  </p>
  <form method="get" action="/admin/manifest" style="display:flex; gap:10px; align-items:flex-end; flex-wrap:wrap;">
    <label class="field" style="margin:0;">Date
      <input type="date" name="date" value="<?= e($date) ?>">
    </label>
    <button type="submit" class="admin-btn">View</button>
  </form>
</div>

<?php if (!empty($_SESSION['flash_error'])): ?>
  <p class="admin-auth-error"><?= e($_SESSION['flash_error']) ?></p>
  <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>

<?php foreach ($routes as $route): $routeId = (int) $route['id']; $rows = $assignments[$routeId] ?? []; ?>
  <div class="admin-card" style="margin-bottom:16px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
      <div class="admin-card-title" style="margin:0;"><?= e($route['origin']) ?> &rarr; <?= e($route['destination']) ?></div>
      <span style="font-size:0.8rem; color:var(--admin-text-soft);"><?= e($route['office_name']) ?> · <?= e(substr($route['departure_time'], 0, 5)) ?> · KES <?= money($route['price']) ?></span>
    </div>

    <?php if ($rows): ?>
      <div style="overflow-x:auto; margin-top:10px;">
        <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
          <thead>
            <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
              <th style="padding:8px;">Bus</th>
              <th style="padding:8px;">Driver</th>
              <th style="padding:8px;">Visibility</th>
              <th style="padding:8px;"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <tr style="font-size:0.85rem;">
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border); font-weight:700;"><?= e($row['bus_name']) ?> · <?= e($row['plate_number']) ?></td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e(trim((string)$row['driver_name']) ?: '—') ?></td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border);">
                  <form method="post" action="/admin/manifest/trip/<?= (int) $row['id'] ?>/visibility" style="display:inline-flex; gap:6px; align-items:center;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="/admin/manifest?date=<?= e($date) ?>">
                    <select name="visibility" onchange="this.form.requestSubmit()">
                      <?php foreach ($visLabel as $key => $label): ?>
                        <option value="<?= $key ?>" <?= $row['visibility'] === $key ? 'selected' : '' ?>><?= $label ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                </td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border); text-align:right;">
                  <a href="/admin/bookings/trip/<?= (int) $row['id'] ?>" style="font-size:0.82rem;">View manifest</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p style="color:var(--admin-text-soft); font-size:0.85rem; margin-top:10px;">No bus assigned for this date yet.</p>
    <?php endif; ?>

    <form method="post" action="/admin/manifest/assign" class="admin-row admin-row-2b" style="margin-top:14px; align-items:flex-end;">
      <?= csrf_field() ?>
      <input type="hidden" name="route_id" value="<?= $routeId ?>">
      <input type="hidden" name="date" value="<?= e($date) ?>">
      <label class="field">Bus
        <select name="bus_id" required onchange="
          var opt = this.selectedOptions[0];
          this.form.querySelector('[name=driver_staff_id]').value = opt ? opt.dataset.driver || '' : '';
        ">
          <option value="">Select a bus…</option>
          <?php foreach ($buses as $bus): ?>
            <option value="<?= (int) $bus['id'] ?>" data-driver="<?= (int) ($bus['driver_staff_id'] ?? 0) ?>">
              <?= e($bus['name']) ?> · <?= e($bus['plate_number']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">Driver (auto-picked, can change)
        <select name="driver_staff_id">
          <option value="">— None —</option>
          <?php foreach ($drivers as $driver): ?>
            <option value="<?= (int) $driver['id'] ?>"><?= e(trim($driver['first_name'].' '.($driver['last_name'] ?? ''))) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="field">Visibility
        <select name="visibility">
          <?php foreach ($visLabel as $key => $label): ?>
            <option value="<?= $key ?>" <?= $key === 'both' ? 'selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <button type="submit" class="admin-btn">+ Assign bus</button>
    </form>
  </div>
<?php endforeach; ?>
