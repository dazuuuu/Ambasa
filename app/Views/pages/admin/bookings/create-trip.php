<?php
/** @var array $buses, array $routes, array $errors, array $old */
$routes = $routes ?? [];
?>
<div class="admin-card" style="max-width:520px;">
  <div class="admin-card-title">Schedule a Trip</div>
  <h2 style="font-size:1.05rem; margin:4px 0 20px; text-transform:none;">Make a bus visible for online &amp; office booking</h2>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div>
  <?php endif; ?>

  <form method="post" action="/admin/bookings/trips">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:16px;">
      <label>Bus (optional — leave blank to book now, assign the vehicle later)</label>
      <select name="bus_id">
        <option value="">No vehicle yet</option>
        <?php foreach ($buses as $b): ?>
          <option value="<?= (int) $b['id'] ?>"><?= e($b['name']) ?> (<?= e($b['plate_number']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Route</label>
      <select name="route_id" required>
        <option value="">Select a configured route</option>
        <?php foreach ($routes as $route): ?>
          <option value="<?= (int) $route['id'] ?>" <?= (int) old($old, 'route_id') === (int) $route['id'] ? 'selected' : '' ?>>
            <?= e($route['origin']) ?> &rarr; <?= e($route['destination']) ?> (KES <?= money($route['price']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
      <?php if (empty($routes)): ?>
        <p style="color:var(--admin-pink, #d33); font-size:0.78rem; margin:6px 0 0;">
          No active routes yet. Add the route and stops on the <a href="/admin/routes">Routes page</a> first.
        </p>
      <?php endif; ?>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Travel date</label>
      <input type="date" name="travel_date" value="<?= old($old, 'travel_date') ?>" min="<?= e(date('Y-m-d')) ?>" required>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Departure time</label>
      <input type="time" name="departure_time" value="<?= old($old, 'departure_time') ?>" required>
    </div>

    <div style="display:flex; gap:10px;">
      <button type="submit" class="admin-btn">Schedule Trip</button>
      <a href="/admin/bookings" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>
