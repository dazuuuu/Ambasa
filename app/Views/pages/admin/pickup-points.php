<?php /** @var array $points, array $routes */
$routes = $routes ?? [];
$stopTypeLabels = ['major' => 'Major stop', 'dropoff' => 'Drop-off point'];
?>
<div class="admin-card" style="margin-bottom:20px; max-width:520px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Add a Pickup / Drop-off Point</div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 14px;">
    These are places along a route — not offices — like a street or stage where passengers like to be
    picked up or dropped off. They're offered as a choice on both the online booking form and the office
    walk-in booking form.
  </p>
  <form method="post" action="/admin/pickup-points" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
    <?= csrf_field() ?>
    <div class="field" style="margin:0;">
      <label>Town <span style="font-weight:400;">(matches the trip's origin/destination, e.g. "Nairobi")</span></label>
      <input type="text" name="town" placeholder="Nairobi" required>
    </div>
    <div class="field" style="margin:0; flex:1; min-width:200px;">
      <label>Point name</label>
      <input type="text" name="name" placeholder="Biashara Street" required>
    </div>
    <div class="field" style="margin:0;">
      <label>Fare (KES)</label>
      <input type="number" step="1" min="1" name="price" placeholder="1500" required>
    </div>
    <div class="field" style="margin:0;">
      <label>Route <span style="font-weight:400;">(optional — ties it to one route only)</span></label>
      <select name="route_id">
        <option value="">— General, any route through this town —</option>
        <?php foreach ($routes as $route): ?>
          <option value="<?= (int) $route['id'] ?>"><?= e($route['origin']) ?> &rarr; <?= e($route['destination']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin:0;">
      <label>Type</label>
      <select name="stop_type">
        <option value="dropoff">Drop-off point</option>
        <option value="major">Major stop</option>
      </select>
    </div>
    <button type="submit" class="admin-btn">Add</button>
  </form>
</div>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:12px;">All Points (<?= count($points) ?>)</div>
  <?php if (empty($points)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">None added yet.</p>
  <?php else: ?>
    <table class="admin-excel-table">
      <thead><tr><th>Town</th><th>Point</th><th>Route</th><th>Type</th><th>Fare</th><th>Status</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($points as $p): ?>
          <tr>
            <td><?= e($p['town']) ?></td>
            <td><?= e($p['name']) ?></td>
            <td style="font-size:0.82rem; color:var(--admin-text-soft);">
              <?= $p['route_id'] ? e($p['route_origin']) . ' &rarr; ' . e($p['route_destination']) : 'General (any route)' ?>
            </td>
            <td>
              <form method="post" action="/admin/pickup-points/<?= (int) $p['id'] ?>" style="display:flex; gap:6px; align-items:center;">
                <?= csrf_field() ?>
                <input type="hidden" name="price" value="<?= (float) ($p['price'] ?? 0) ?>">
                <select name="stop_type" style="font-size:0.82rem;">
                  <?php foreach ($stopTypeLabels as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $p['stop_type'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
                <input type="hidden" name="route_id" value="<?= (int) ($p['route_id'] ?? 0) ?>">
                <button type="submit" class="admin-logout" style="width:auto; padding:4px 8px; font-size:0.78rem;">Save</button>
              </form>
            </td>
            <td>
              <form method="post" action="/admin/pickup-points/<?= (int) $p['id'] ?>" style="display:flex; gap:6px; align-items:center;">
                <?= csrf_field() ?>
                <input type="number" step="1" min="0" name="price" value="<?= (float) ($p['price'] ?? 0) ?>" style="width:90px;">
                <input type="hidden" name="stop_type" value="<?= e($p['stop_type']) ?>">
                <input type="hidden" name="route_id" value="<?= (int) ($p['route_id'] ?? 0) ?>">
                <button type="submit" class="admin-logout" style="width:auto; padding:4px 8px; font-size:0.78rem;">Save</button>
              </form>
            </td>
            <td><?= $p['is_active'] ? '<span style="color:var(--admin-green);">Active</span>' : '<span style="color:var(--admin-text-soft);">Hidden</span>' ?></td>
            <td style="text-align:right; white-space:nowrap;">
              <form method="post" action="/admin/pickup-points/<?= (int) $p['id'] ?>/toggle" style="display:inline;">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:4px 10px; font-size:0.78rem;"><?= $p['is_active'] ? 'Hide' : 'Unhide' ?></button>
              </form>
              <form method="post" action="/admin/pickup-points/<?= (int) $p['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this point?');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:4px 10px; font-size:0.78rem; color:var(--admin-red, #d33);">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
