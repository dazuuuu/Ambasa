<?php /** @var array $points, array $routes */
$routes = $routes ?? [];
$stopTypeLabels = ['major' => 'Major stop', 'dropoff' => 'Drop-off point'];
?>
<?php
$general = array_filter($points, static fn($p) => !$p['route_id']);
usort($general, static fn($a,$b) => [($fares[$a['id']]['position'] ?? $a['id']*10),$a['id']]
    <=> [($fares[$b['id']]['position'] ?? $b['id']*10),$b['id']]);
?>
<div class="admin-card" style="flex:none">
  <div class="admin-card-title">Pickup &amp; drop-off fares</div>
  <?php if (!$pair): ?>
    <p>Mark at least two <a href="/admin/offices">offices</a> as major to set fares.</p>
  <?php elseif (!$general): ?>
    <p>Add a general point below to set fares in both directions.</p>
  <?php else: [$first,$second] = $pairs[$pair]; ?>
    <?php if (count($pairs)>1): ?>
      <form method="get" class="field">
        <label for="farePair">Major offices</label>
        <select id="farePair" name="pair">
          <?php foreach ($pairs as $key=>[$a,$b]): ?>
            <option value="<?= e($key) ?>" <?= $pair===$key?'selected':'' ?>><?= e($a['town'].' ('.$a['name'].') ↔ '.$b['town'].' ('.$b['name'].')') ?></option>
          <?php endforeach; ?>
        </select>
        <button class="admin-btn">Load fares</button>
      </form>
    <?php endif; ?>
    <p>Set each leg separately in KES. Order stops from <?= e($first['town']) ?> to <?= e($second['town']) ?>.</p>
    <p style="color:var(--admin-text-soft);font-size:.85rem">Enter the fare to the stop to enable that direction. A blank onward fare uses the return fare to the stop, or the first leg’s fare if no return fare is set. Changes apply to all matching departures.</p>
    <form method="post" action="/admin/pickup-points/fares">
      <?= csrf_field() ?>
      <input type="hidden" name="revision" value="<?= hash('sha256',json_encode($fares)) ?>">
      <input type="hidden" name="first" value="<?= (int)$first['id'] ?>">
      <input type="hidden" name="second" value="<?= (int)$second['id'] ?>">
      <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;margin:12px 0">
        <button class="admin-btn">Save fares</button>
        <a href="/admin/routes">Set up routes</a>
        <a href="#addPoint">Add a point</a>
      </div>
      <div style="overflow:auto;max-height:62vh">
        <table class="admin-table">
          <thead style="position:sticky;top:0;background:var(--admin-panel)">
            <tr><th>Order</th><th>Stop</th>
            <?php foreach ([[$first,$second],[$second,$first]] as [$from,$to]): ?>
              <th><?= e($from['town']) ?> → <?= e($to['town']) ?></th>
            <?php endforeach; ?></tr>
          </thead>
          <tbody>
          <?php foreach ($general as $point):
              $id=(int)$point['id'];
              $row=$fares[$id] ?? []; ?>
            <tr>
              <td><input style="width:72px;padding:7px" type="number" min="1" max="999999" required name="fares[<?= $id ?>][position]" value="<?= (int)($row['position'] ?? $id*10) ?>" aria-label="Order for <?= e($point['name']) ?>"></td>
              <td><?= e($point['name']) ?><?= $point['is_active']?'':' (hidden)' ?></td>
              <?php foreach ([['first','second',$first,$second],['second','first',$second,$first]] as [$side,$other,$from,$to]): ?>
                <td>
                  <div style="display:flex;flex-wrap:wrap;gap:10px">
                    <?php foreach ([$side=>[$from['town'],$point['name'],'from_'.$side], 'to_'.$other=>[$point['name'],$to['town'],'to_'.$other]] as $key=>[$start,$end,$field]): ?>
                      <label style="display:grid;gap:4px;flex:1 0 128px;font-size:.78rem">
                        <?= e($start.' → '.$end) ?>
                        <input style="box-sizing:border-box;width:100%;min-width:106px;padding:8px" type="number" inputmode="decimal" min="0.01" max="999999.99" step="0.01"
                          placeholder="<?= $key===$side?'Unset':'Auto' ?>" name="fares[<?= $id ?>][<?= $key ?>]" value="<?= e($row[$field] ?? '') ?>">
                      </label>
                    <?php endforeach; ?>
                  </div>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <input type="hidden" name="complete" value="1">
    </form>
  <?php endif; ?>
</div>
<div id="addPoint" class="admin-card" style="flex:none;max-width:720px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Add a Pickup / Drop-off Point</div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 14px;">
    Choose General to price the point in both directions in the grid above. A route-specific point needs a fare here.
  </p>
  <form method="post" action="/admin/pickup-points" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
    <?= csrf_field() ?>
    <div class="field" style="margin:0;">
      <label>Town</label>
      <input type="text" name="town" placeholder="Nairobi" required>
    </div>
    <div class="field" style="margin:0; flex:1; min-width:200px;">
      <label>Point name</label>
      <input type="text" name="name" placeholder="Biashara Street" required>
    </div>
    <div class="field" style="margin:0;">
      <label>Manual route fare (KES)</label>
      <input type="number" step="0.01" min="0.01" max="999999.99" name="price" placeholder="Leave blank for general">
    </div>
    <div class="field" style="margin:0;">
      <label>Route <span style="font-weight:400;">(optional — ties it to one route only)</span></label>
      <select name="route_id" onchange="this.form.elements.price.required=!!this.value">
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
  <div class="admin-card-title" style="margin-bottom:12px;">Manage points and manual fares (<?= count($points) ?>)</div>
  <?php if (empty($points)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">None added yet.</p>
  <?php else: ?>
    <p>Manual fares are defaults for stops you add by hand on the Routes page. Use the grid above for automatic fares.</p>
    <table class="admin-excel-table">
      <thead><tr><th>Town</th><th>Point</th><th>Route</th><th>Type</th><th>Manual fare</th><th>Status</th><th></th></tr></thead>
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
