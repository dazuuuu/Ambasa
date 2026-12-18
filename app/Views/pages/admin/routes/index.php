<?php
/** @var array $offices, array $buses, array $routes, array $globalPickupPoints, array $pickupPointsByRoute, array $stopsByRoute, array $rotationByRoute */
$stopsByRoute = $stopsByRoute ?? [];
$rotationByRoute = $rotationByRoute ?? [];
$globalPickupPoints = $globalPickupPoints ?? [];
$pickupPointsByRoute = $pickupPointsByRoute ?? [];
// Renders the stop selector shared by the existing-route rows and the
// new-route template: real offices, then this route's own linked major
// stops and drop-off points, then any general-purpose (unlinked) points.
$renderStopOptions = function ($selectedType, $selectedId, $routeId = null) use ($offices, $globalPickupPoints, $pickupPointsByRoute) {
    $routePoints = $routeId ? ($pickupPointsByRoute[(int) $routeId] ?? []) : [];
    $majorPoints = array_values(array_filter($routePoints, fn ($p) => $p['stop_type'] === 'major'));
    $dropoffPoints = array_values(array_filter($routePoints, fn ($p) => $p['stop_type'] === 'dropoff'));

    echo '<option value="">— Remove this stop —</option>';
    echo '<optgroup label="Offices">';
    foreach ($offices as $office) {
        if ($office["is_major"]) continue;
        $sel = ($selectedType === 'office' && (int) $selectedId === (int) $office['id']) ? 'selected' : '';
        echo '<option value="office:' . (int) $office['id'] . '" ' . $sel . '>' . e($office['name']) . '</option>';
    }
    echo '</optgroup>';

    $renderPointGroup = function (string $label, array $points) use ($selectedType, $selectedId) {
        if (!$points) {
            return;
        }
        echo '<optgroup label="' . e($label) . '">';
        foreach ($points as $point) {
            $sel = ($selectedType === 'point' && (int) $selectedId === (int) $point['id']) ? 'selected' : '';
            echo '<option data-price="' . (float)$point['price'] . '" value="point:' . (int) $point['id'] . '" ' . $sel . '>' . e($point['town']) . ' — ' . e($point['name']) . '</option>';
        }
        echo '</optgroup>';
    };

    $renderPointGroup('Major Stops (this route)', $majorPoints);
    $renderPointGroup('Drop-off Points (this route)', $dropoffPoints);
    $renderPointGroup('Pickup / Drop-off Points (general)', $globalPickupPoints);
};
?>
<div class="admin-card" style="margin-bottom:20px;flex:none;">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">Scheduled Routes (<?= count($routes) ?>)</div>
    <form method="post" action="/admin/routes/generate-trips" onsubmit="return confirm('Generate any missing trips for the next few days from the active routes below?');">
      <?= csrf_field() ?>
      <button type="submit" class="admin-btn">Generate trips now</button>
    </form>
  </div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 16px;">
    Each route is a recurring template — "Bus X leaves this office at this time for this destination, at this price,
    every day". A route can also pass through stops along the way (offices, or named pickup/drop-off points), in travel order. Use a small office for parcel collection.
    A daily cron job (or the button above) turns every active route into the next few days' actual trips automatically.
  </p>

  <?php if (empty($routes)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No routes yet — add one below.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Office</th>
          <th>Bus</th>
          <th>Origin</th>
          <th>Destination</th>
          <th>Stops</th>
          <th>Departs</th>
          <th>Fare</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($routes as $route): $stops = $stopsByRoute[$route['id']] ?? []; $rotation = $rotationByRoute[$route['id']] ?? []; ?>
          <tr>
            <td><?= e($route['office_name']) ?></td>
            <td>
              <?php if (empty($rotation)): ?>
                <?= e($route['bus_name']) ?>
              <?php else: ?>
                <span title="Rotates daily between these buses"><?= e(implode(' / ', array_column($rotation, 'bus_name'))) ?></span>
              <?php endif; ?>
            </td>
            <td><?= e($route['origin']) ?></td>
            <td><?= e($route['destination']) ?></td>
            <td style="font-size:0.78rem; color:var(--admin-text-soft);">
              <?php if (empty($stops)): ?>
                —
              <?php else: ?>
                <?php foreach ($stops as $stop): ?>
                  <?php $place=$stop['stop_display_name'] ?? $stop['stop_name']; ?>
                  <div><?= e($route['origin'].' → '.$place) ?> · KES <?= \App\Services\RouteStops::formatFare($stop['price']) ?></div>
                  <div style="margin-bottom:8px"><?= e($place.' → '.$route['destination']) ?> · KES <?= \App\Services\RouteStops::formatFare($stop['pickup_price'] ?? $stop['price']) ?></div>
                <?php endforeach; ?>
              <?php endif; ?>
            </td>
            <td><?= e(date('H:i', strtotime($route['departure_time']))) ?></td>
            <td>KES <?= \App\Services\RouteStops::formatFare($route['price']) ?></td>
            <td>
              <?= $route['is_active'] ? '<span style="color:var(--admin-green); font-weight:700;">Active</span>' : '<span style="color:var(--admin-text-soft);">Paused</span>' ?>
            </td>
            <td style="text-align:right; white-space:nowrap;">
              <button type="button" class="admin-logout js-return" style="width:auto" data-source="<?= (int)$route['id'] ?>">Set up return</button>
              <form method="post" action="/admin/routes/<?= (int) $route['id'] ?>/toggle" style="display:inline;">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px;"><?= $route['is_active'] ? 'Pause' : 'Resume' ?></button>
              </form>
              <button type="button" class="admin-logout" style="width:auto; padding:5px 10px;" onclick="document.getElementById('routeEdit<?= (int) $route['id'] ?>').style.display='table-row';">Edit</button>
              <form method="post" action="/admin/routes/<?= (int) $route['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this route?');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-red, #d33);">Delete</button>
              </form>
            </td>
          </tr>
          <tr id="routeEdit<?= (int) $route['id'] ?>" style="display:none; background:var(--admin-bg-muted, rgba(127,127,127,0.04));">
            <td colspan="9">
              <form method="post" action="/admin/routes/<?= (int) $route['id'] ?>" style="padding:10px 0;">
                <?= csrf_field() ?>
                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
                  <div class="field" style="margin:0;">
                    <label>Office (major)</label>
                    <select name="office_id" required>
                      <?php foreach ($majorOffices as $office): ?>
                        <option value="<?= (int) $office['id'] ?>" <?= (int) $office['id'] === (int) $route['office_id'] ? 'selected' : '' ?>><?= e(($office['main_location'] ?: $office['name']).' · '.$office['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field" style="margin:0;">
                    <label>Arrives at (major)</label>
                    <select name="arrival_office_id" required>
                      <option value="">Select major office</option>
                      <?php foreach ($majorOffices as $office): ?>
                        <option value="<?= (int) $office['id'] ?>" <?= (int) ($route['arrival_office_id'] ?? 0) === (int) $office['id'] ? 'selected' : '' ?>><?= e(($office['main_location'] ?: $office['name']).' · '.$office['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field" style="margin:0;">
                    <label>Bus (used if no rotation below)</label>
                    <select name="bus_id" required>
                      <?php foreach ($buses as $bus): ?>
                        <option value="<?= (int) $bus['id'] ?>" <?= (int) $bus['id'] === (int) $route['bus_id'] ? 'selected' : '' ?>><?= e($bus['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="field" style="margin:0;">
                    <label>Origin</label>
                    <input type="text" readonly name="origin" value="<?= e($route['origin']) ?>" required>
                  </div>
                  <div class="field" style="margin:0;">
                    <label>Destination</label>
                    <input type="text" readonly name="destination" value="<?= e($route['destination']) ?>" required>
                  </div>
                  <div class="field" style="margin:0;">
                    <label>Departs</label>
                    <input type="time" name="departure_time" value="<?= e(date('H:i', strtotime($route['departure_time']))) ?>" required>
                  </div>
                  <div class="field" style="margin:0;">
                    <label>Fare (full route)</label>
                    <input type="number" step="0.01" min="0.01" name="price" value="<?= (float) $route['price'] ?>" required>
                  </div>
                </div>

                <div style="margin-top:14px;">
                  <label style="display:block; font-size:0.72rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--admin-text-soft); margin-bottom:6px;">Stops along the way (in travel order)</label>
                  <div data-auto-fares></div>
                  <div class="js-stop-rows" data-rows>
                    <?php foreach ($stops as $stop): if ($stop['automatic']) continue; ?>
                      <div class="admin-row admin-row-2b js-stop-row" style="margin-bottom:8px;">
                        <div class="field" style="margin:0;">
                          <select name="stop_office_id[]">
                            <?php $renderStopOptions($stop['pickup_point_id'] ? 'point' : 'office', $stop['pickup_point_id'] ?: $stop['office_id'], $route['id']); ?>
                          </select>
                        </div>
                        <div class="field" style="margin:0;">
                          <label>Origin → stop (KES)<input type="number" step="0.01" min="0.01" name="stop_price[]" placeholder="Fare from origin (KES)" value="<?= (float) $stop['price'] ?>"></label>
                          <label>Stop → destination (KES)<input type="number" step="0.01" min="0.01" max="999999.99" name="stop_onward[]" placeholder="Same as first leg" value="<?= e((string)($stop['pickup_price'] ?? '')) ?>"></label>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <button type="button" class="admin-logout js-add-stop" data-route-id="<?= (int) $route['id'] ?>" style="width:auto; padding:6px 12px;">+ Add stop</button>
                  <template id="routeStopRowTemplate-<?= (int) $route['id'] ?>">
                    <div class="admin-row admin-row-2b js-stop-row" style="margin-bottom:8px;">
                      <div class="field" style="margin:0;">
                        <select name="stop_office_id[]">
                          <?php $renderStopOptions(null, null, $route['id']); ?>
                        </select>
                      </div>
                      <div class="field" style="margin:0;">
                        <label>Origin → stop (KES)<input type="number" step="0.01" min="0.01" name="stop_price[]" placeholder="Fare from origin (KES)"></label>
                        <label>Stop → destination (KES)<input type="number" step="0.01" min="0.01" max="999999.99" name="stop_onward[]" placeholder="Same as first leg"></label>
                      </div>
                    </div>
                  </template>
                </div>

                <div style="margin-top:14px;">
                  <label style="display:block; font-size:0.72rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--admin-text-soft); margin-bottom:6px;">
                    Bus rotation (optional — buses take turns running this route, day by day, in the order below)
                  </label>
                  <div class="js-rotation-rows" data-rows>
                    <?php foreach ($rotation as $r): ?>
                      <div class="js-rotation-row" style="margin-bottom:8px; max-width:260px;">
                        <select name="rotation_bus_id[]">
                          <option value="">— Remove from rotation —</option>
                          <?php foreach ($buses as $bus): ?>
                            <option value="<?= (int) $bus['id'] ?>" <?= (int) $bus['id'] === (int) $r['bus_id'] ? 'selected' : '' ?>><?= e($bus['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <button type="button" class="admin-logout js-add-rotation" style="width:auto; padding:6px 12px;">+ Add bus to rotation</button>
                </div>

                <button type="submit" class="admin-btn" style="margin-top:14px;">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<div class="admin-card" style="margin-bottom:20px;flex:none;">
  <div class="admin-card-title" style="margin-bottom:14px;">Add a Route</div>
  <form method="post" action="/admin/routes">
    <?= csrf_field() ?>
    <div class="admin-row admin-row-3">
      <div class="field">
        <label>Office (origin, major only)</label>
        <select name="office_id" id="newRouteOfficeId" required>
          <option value="">Select office</option>
          <?php foreach ($majorOffices as $office): ?>
            <option value="<?= (int) $office['id'] ?>" data-name="<?= e($office['name']) ?>"><?= e(($office['main_location'] ?: $office['name']).' · '.$office['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (empty($majorOffices)): ?>
          <p style="color:var(--admin-pink, #d33); font-size:0.78rem; margin:4px 0 0;">No major offices yet — mark at least one office "Major" on the <a href="/admin/offices">Offices page</a> first.</p>
        <?php endif; ?>
      </div>
      <div class="field">
        <label>Arrives at (major office)</label>
        <select name="arrival_office_id" required id="newRouteArrivalId">
          <option value="">Select major office</option>
          <?php foreach ($majorOffices as $office): ?>
            <option value="<?= (int) $office['id'] ?>" data-name="<?= e($office['name']) ?>"><?= e(($office['main_location'] ?: $office['name']).' · '.$office['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Bus (used if no rotation below)</label>
        <select name="bus_id" required>
          <option value="">Select bus</option>
          <?php foreach ($buses as $bus): ?>
            <option value="<?= (int) $bus['id'] ?>"><?= e($bus['name']) ?> (<?= e($bus['plate_number']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="admin-row admin-row-3">
      <div class="field">
        <label>Origin <span style="font-weight:400;">(auto-filled from office above)</span></label>
        <input type="text" readonly name="origin" id="newRouteOrigin" placeholder="e.g. Nairobi" required>
      </div>
      <div class="field">
        <label>Destination <span style="font-weight:400;">(auto-filled)</span></label>
        <input type="text" readonly name="destination" id="newRouteDestination" placeholder="e.g. Moyale" required>
      </div>
      <div class="field">
        <label>Departure time</label>
        <input type="time" name="departure_time" value="19:00" required>
      </div>
    </div>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Fare (KES) — full route, origin to final destination</label>
        <input type="number" step="0.01" min="0.01" name="price" value="2500" required>
      </div>
    </div>

    <div style="margin-bottom:16px;">
      <label style="display:block; font-size:0.72rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--admin-text-soft); margin-bottom:6px;">
        Stops along the way (optional, in travel order)
      </label>
      <div data-auto-fares></div>
      <div id="newRouteStopRows"></div>
      <button type="button" class="admin-logout" id="addNewRouteStop" style="width:auto; padding:6px 12px;">+ Add stop</button>
    </div>

    <div style="margin-bottom:16px;">
      <label style="display:block; font-size:0.72rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:var(--admin-text-soft); margin-bottom:6px;">
        Bus rotation (optional — e.g. two buses alternating this route every other day, in the order added)
      </label>
      <div id="newRouteRotationRows"></div>
      <button type="button" class="admin-logout" id="addNewRouteRotation" style="width:auto; padding:6px 12px;">+ Add bus to rotation</button>
    </div>

    <button type="submit" class="admin-btn">Add Route</button>
  </form>
</div>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:10px;">Offices</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 12px;">
    Creating offices, staff and performance now live on their own page.
  </p>
  <a href="/admin/offices" class="admin-btn" style="text-decoration:none; display:inline-block;">Open Offices</a>
</div>

<template id="routeStopRowTemplate">
  <div class="admin-row admin-row-2b js-stop-row" style="margin-bottom:8px;">
    <div class="field" style="margin:0;">
      <select name="stop_office_id[]">
        <?php $renderStopOptions(null, null, null); ?>
      </select>
    </div>
    <div class="field" style="margin:0;">
      <label>Origin → stop (KES)<input type="number" step="0.01" min="0.01" name="stop_price[]" placeholder="Fare from origin (KES)"></label>
      <label>Stop → destination (KES)<input type="number" step="0.01" min="0.01" max="999999.99" name="stop_onward[]" placeholder="Same as first leg"></label>
    </div>
  </div>
</template>

<template id="routeRotationRowTemplate">
  <div class="js-rotation-row" style="margin-bottom:8px; max-width:260px;">
    <select name="rotation_bus_id[]">
      <option value="">Select bus</option>
      <?php foreach ($buses as $bus): ?>
        <option value="<?= (int) $bus['id'] ?>"><?= e($bus['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
</template>

<script>
(function () {
  const schedules = <?= json_encode(array_map('array_values',$schedules), JSON_HEX_TAG|JSON_THROW_ON_ERROR) ?>;
  function showFares(form, from, to) {
    const preview = form.querySelector('[data-auto-fares]');
    if (!preview) return;
    preview.replaceChildren();
    const link = document.createElement('a');
    link.href = '/admin/pickup-points';
    link.textContent = 'Set pickup and drop-off fares';
    preview.append(link);
    if (!from || !to) return;
    const pair = [from,to].sort((a,b)=>a-b).join('-');
    link.href += '?pair=' + pair;
    const rows = [...(schedules[pair] || [])];
    if (from > to) rows.reverse();
    const list = document.createElement('ol');
    for (const row of rows) {
      const fare = from > to ? row.from_second : row.from_first;
      if (!fare || !Number(row.is_active)) continue;
      const item = document.createElement('li');
      const onward = from > to ? row.to_first ?? row.from_first : row.to_second ?? row.from_second;
      item.textContent = form.elements.origin.value + ' → ' + row.name + ' · KES ' + Number(fare).toLocaleString()
        + ' / ' + row.name + ' → ' + form.elements.destination.value + ' · KES ' + Number(onward ?? fare).toLocaleString();
      list.append(item);
    }
    if (list.children.length) {
      link.textContent = 'Edit automatic stops (' + list.children.length + ')';
      preview.append(list);
    }
  }
  const stopTemplate = document.getElementById('routeStopRowTemplate');
  const rotationTemplate = document.getElementById('routeRotationRowTemplate');

  const form = document.querySelector('form[action="/admin/routes"]');
  document.querySelectorAll('select[name="arrival_office_id"]').forEach(to => {
    const fields = to.form.elements;
    const from = fields.office_id;
    function sync() {
      const choices = [...to.options].filter(o => o.value && o.value !== from.value);
      if (from.value && choices.length === 1) to.value = choices[0].value;
      [...to.options].forEach(o => o.disabled = !!from.value && o.value === from.value);
      if (from.value === to.value) to.value = '';
      fields.origin.value = from.value ? from.selectedOptions[0].text.split(' · ')[0] : '';
      fields.destination.value = to.value ? to.selectedOptions[0].text.split(' · ')[0] : '';
      showFares(to.form, Number(from.value), Number(to.value));
    }
    from.onchange = to.onchange = sync;
    sync();
  });
  document.addEventListener('change', event => {
    const select = event.target;
    if (select.name !== 'stop_office_id[]') return;
    const price = select.closest('.js-stop-row').querySelector('input');
    select.closest('.js-stop-row').querySelector('[name="stop_onward[]"]').value = '';
    price.required = !!select.value;
    price.value = Number(select.selectedOptions[0].dataset.price) || '';
  });
  document.querySelectorAll('.js-return').forEach(button => button.onclick = () => {
    const source = document.querySelector('form[action="/admin/routes/' + button.dataset.source + '"]');
    const rows = document.getElementById('newRouteStopRows');
    if (form.elements.office_id.value && !confirm('Replace the new route draft with this return route?')) return;
    form.reset();
    form.elements.office_id.value = source.elements.arrival_office_id.value;
    form.elements.arrival_office_id.value = source.elements.office_id.value;
    form.elements.office_id.onchange();
    form.elements.departure_time.value = form.elements.price.value = '';
    rows.replaceChildren();
    const missing = [];
    [...source.querySelectorAll('select[name="stop_office_id[]"]')].reverse().forEach(original => {
      if (!original.value) return;
      const row = stopTemplate.content.cloneNode(true);
      const select = row.querySelector('select');
      select.value = original.value;
      if (!select.value) {
        const name = original.selectedOptions[0].text.split(' — ').pop();
        const match = [...select.options].find(o => o.value.startsWith('office:') && o.text === name);
        if (!match) { missing.push(name); return; }
        select.value = match.value;
      }
      row.querySelector('input').required = true;
      rows.appendChild(row);
    });
    if (missing.length) alert('Add these route-specific stops manually: ' + missing.join(', '));
    form.scrollIntoView({block:'center'});
    form.elements.bus_id.focus({preventScroll:true});
  });

  document.getElementById('addNewRouteStop').addEventListener('click', function () {
    document.getElementById('newRouteStopRows').appendChild(stopTemplate.content.cloneNode(true));
  });
  document.getElementById('addNewRouteRotation').addEventListener('click', function () {
    document.getElementById('newRouteRotationRows').appendChild(rotationTemplate.content.cloneNode(true));
  });

  document.querySelectorAll('.js-add-stop').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const routeId = btn.getAttribute('data-route-id');
      const perRouteTemplate = routeId ? document.getElementById('routeStopRowTemplate-' + routeId) : null;
      const useTemplate = perRouteTemplate || stopTemplate;
      btn.previousElementSibling.appendChild(useTemplate.content.cloneNode(true));
    });
  });
  document.querySelectorAll('.js-add-rotation').forEach(function (btn) {
    btn.addEventListener('click', function () {
      btn.previousElementSibling.appendChild(rotationTemplate.content.cloneNode(true));
    });
  });
})();
</script>
