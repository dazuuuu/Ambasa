<?php
/** @var array $routes, bool $mpesaEnabled, array $errors, array $old */
?>
<div class="admin-card" style="max-width:640px;">
  <div class="admin-card-title">Send a Parcel</div>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/parcels" id="parcelForm">
    <?= csrf_field() ?>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:16px;margin-bottom:16px">
      <div class="field">
        <label for="parcelPickup">Pickup point</label>
        <select id="parcelPickup" name="pickup_key" required data-old="<?= old($old,'pickup_key') ?>"></select>
      </div>
      <div class="field">
        <label for="parcelDrop">Drop-off point</label>
        <select id="parcelDrop" name="dropoff_key" required data-old="<?= old($old,'dropoff_key') ?>"></select>
      </div>
    </div>
    <?php if (!$routes): ?><p class="admin-auth-error">No active routes are available for parcels.</p><?php endif; ?>
    <div class="field" style="margin-bottom:16px">
      <label for="routeSelect">Bus route and departure</label>
      <select name="route_select" id="routeSelect" required data-office="<?= (int)($_SESSION['admin_office_id'] ?? 0) ?>">
        <?php foreach ($routes as $r):
          $points = ['office_'.$r['office_id']=>$r['origin']]
              + array_column($r['stops'],'name','key')
              + ['office_'.$r['arrival_office_id']=>$r['destination']];
        ?>
          <option value="<?= (int)$r['id'] ?>" data-points="<?= e(json_encode($points, JSON_THROW_ON_ERROR)) ?>"
                  <?= (int)($old['route_select'] ?? 0) === (int)$r['id'] ? 'selected' : '' ?>>
            <?= e($r['origin']) ?> → <?= e($r['destination']) ?> · <?= e(substr($r['departure_time'],0,5)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin-bottom:16px">
      <label for="parcelDate">Travel date</label>
      <input id="parcelDate" type="date" name="travel_date" value="<?= old($old,'travel_date') ?: date('Y-m-d') ?>" min="<?= e(date('Y-m-d')) ?>" required>
    </div>

    <?php
      $limit = \App\Services\ParcelBatch::MAX_ITEMS;
      $count = max(1,min($limit,(int)($old['quantity'] ?? 1)));
      $additional = is_array($old['additional'] ?? null) ? $old['additional'] : [];
    ?>
    <div class="field">
      <label for="parcelQuantity">Quantity</label>
      <input type="number" min="1" max="<?= $limit ?>" id="parcelQuantity" name="quantity" value="<?= $count ?>" required>
      <small>Each parcel gets a separate tracking code and receipt.</small>
    </div>
    <div id="parcelItems">
      <?php for ($i=0;$i<$count;$i++):
        $row = $i ? ($additional[$i-1] ?? []) : $old;
        $field = static fn($key)=>$i ? 'additional['.($i-1).']['.$key.']' : $key; ?>
        <fieldset style="min-width:0;border:1px solid var(--admin-border);border-radius:10px;padding:14px;margin:14px 0">
          <legend style="padding:0 6px;font-weight:700">Parcel <?= $i+1 ?></legend>
          <div class="field">
            <label>Item name
              <input data-field="item_name" type="text" name="<?= $field('item_name') ?>" maxlength="191" value="<?= e((string)($row['item_name'] ?? '')) ?>" required>
            </label>
          </div>
          <div class="admin-row admin-row-2b">
            <div class="field">
              <label>Packaging description
                <input data-field="packaging_type" type="text" name="<?= $field('packaging_type') ?>" maxlength="100" placeholder="e.g. Blue sack tied with rope" value="<?= e((string)($row['packaging_type'] ?? '')) ?>" required>
              </label>
            </div>
            <div class="field">
              <label>Sending cost (KES)
                <input data-field="cost" type="text" inputmode="decimal" autocomplete="off" name="<?= $field('cost') ?>" value="<?= e((string)($row['cost'] ?? '')) ?>" required>
              </label>
            </div>
          </div>
        </fieldset>
      <?php endfor; ?>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Sender</div>
    <div class="admin-row admin-row-3">
      <div class="field">
        <label>Full name</label>
        <input type="text" name="sender_name" value="<?= old($old, 'sender_name') ?>" required>
      </div>
      <div class="field">
        <label>ID number</label>
        <input type="text" name="sender_id_number" value="<?= old($old, 'sender_id_number') ?>">
      </div>
      <div class="field">
        <label>Phone</label>
        <input type="tel" name="sender_phone" placeholder="07XXXXXXXX" value="<?= old($old, 'sender_phone') ?>" required>
      </div>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Recipient</div>
    <div class="admin-row admin-row-3">
      <div class="field">
        <label>Full name</label>
        <input type="text" name="recipient_name" value="<?= old($old, 'recipient_name') ?>" required>
      </div>
      <div class="field">
        <label>ID number</label>
        <input type="text" name="recipient_id_number" value="<?= old($old, 'recipient_id_number') ?>">
      </div>
      <div class="field">
        <label>Phone</label>
        <input type="tel" name="recipient_phone" placeholder="07XXXXXXXX" value="<?= old($old, 'recipient_phone') ?>" required>
      </div>
    </div>

    <div class="admin-card-title" style="margin:20px 0 14px;">Total sending cost · KES <output id="sendingTotal" aria-live="polite"></output></div>
    <p id="allocationNote" hidden>Partial cash payments apply to parcels in the order listed.</p>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Payment method</label>
        <select name="payment_method" id="parcelPaymentMethod">
          <option value="cash">Cash</option>
          <option value="mpesa" <?= ($old['payment_method'] ?? '')==='mpesa'?'selected':'' ?>><?= $mpesaEnabled ? 'M-Pesa prompt' : 'M-Pesa (record payment)' ?></option>
        </select>
      </div>
      <div class="field" id="parcelAmountField">
        <label>Amount paid now (KES)</label>
        <input type="number" step="0.01" min="0" name="amount_paid" value="<?= old($old,'amount_paid','0') ?>">
      </div>
    </div>

    <?php if (!$mpesaEnabled) echo component('booking/manual-mpesa',['reference'=>$old['mpesa_reference'] ?? '']); ?>
    <div style="display:flex; gap:10px; margin-top:16px;">
      <button type="submit" class="admin-btn">Send &amp; record payment</button>
      <a href="/admin/parcels" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>

<script>
(() => {
  const route = document.getElementById('routeSelect');
  const {pickup_key: pickup, dropoff_key: drop} = route.form.elements;
  const runs = [...route.options].map(option => {
    const points = JSON.parse(option.dataset.points);
    return {option, points, keys: Object.keys(points)};
  });
  if (!runs.length) return;
  const office = 'office_' + route.dataset.office;
  const initial = runs.find(run => run.option.defaultSelected)
    || runs.find(run => run.keys[0] === office)
    || runs.find(run => run.keys.slice(0,-1).includes(office)) || runs[0];

  function fill(select, choices, preferred) {
    select.replaceChildren(...[...choices].map(([key,name]) => new Option(name,key)));
    if (choices.has(preferred)) select.value = preferred;
  }
  const origins = new Map();
  for (const {keys,points} of runs) origins.set(keys[0],points[keys[0]]);
  for (const {keys,points} of runs) {
    for (const key of keys.slice(1,-1)) origins.set(key,points[key]);
  }
  const preferred = initial.keys.slice(0,-1).includes(office) ? office : initial.keys[0];
  fill(pickup, origins, pickup.dataset.old === 'direct' ? initial.keys[0] : pickup.dataset.old || preferred);

  function onward(run) {
    const index = run.keys.indexOf(pickup.value);
    return index < 0 ? [] : run.keys.slice(index+1);
  }
  function matchRoute() {
    const current = route.value;
    const matches = runs.filter(run => onward(run).includes(drop.value));
    route.replaceChildren(...matches.map(run => run.option));
    if (matches.some(run => run.option.value === current)) route.value = current;
  }
  function destinations(restore) {
    const available = runs.filter(run => onward(run).length);
    const best = available.find(run => run.option.value === route.value) || available[0];
    const choices = new Map();
    for (const {keys,points} of available) choices.set(keys.at(-1),points[keys.at(-1)]);
    for (const run of available) {
      for (const key of onward(run)) choices.set(key,run.points[key]);
    }
    const saved = restore && drop.dataset.old !== 'direct' && drop.dataset.old;
    fill(drop, choices, choices.has(saved) ? saved : best.keys.at(-1));
    matchRoute();
  }
  route.value = initial.option.value;
  pickup.onchange = () => destinations(false);
  drop.onchange = matchRoute;
  destinations(true);
})();

(() => {
  const quantity = document.getElementById('parcelQuantity');
  const list = document.getElementById('parcelItems');
  const rows = [...list.children];
  const method = document.getElementById('parcelPaymentMethod');
  const payment = document.getElementById('parcelAmountField');
  function updateTotal() {
    let cents = 0;
    for (const input of list.querySelectorAll('[data-field="cost"]')) {
      const valid = /^\d{1,8}(?:\.\d{1,2})?$/.test(input.value) && Number(input.value) >= <?= \App\Services\ParcelPrice::MINIMUM ?>;
      input.setCustomValidity(input.value && !valid ? 'Enter a valid parcel price.' : '');
      if (valid) cents += Math.round(Number(input.value)*100);
    }
    document.getElementById('sendingTotal').textContent = (cents/100).toLocaleString('en-KE',{minimumFractionDigits:2,maximumFractionDigits:2});
    payment.hidden = method.value === 'mpesa';
    payment.querySelector('input').disabled = payment.hidden;
    payment.querySelector('input').max = String(cents/100);
    document.getElementById('allocationNote').hidden = payment.hidden || list.children.length===1;
  }
  function resize() {
    if (!quantity.validity.valid) return;
    const count = quantity.valueAsNumber;
    while (list.children.length > count) list.lastElementChild.remove();
    while (list.children.length < count) {
      const i = list.children.length;
      if (!rows[i]) {
        const row = rows[0].cloneNode(true);
        row.querySelector('legend').textContent = 'Parcel '+(i+1);
        for (const input of row.querySelectorAll('[data-field]')) {
          input.name = 'additional['+(i-1)+']['+input.dataset.field+']';
          input.defaultValue = input.value = '';
        }
        rows[i] = row;
      }
      list.append(rows[i]);
    }
    updateTotal();
  }
  quantity.addEventListener('input',resize);
  quantity.addEventListener('change',resize);
  list.addEventListener('input',updateTotal);
  method.addEventListener('change',updateTotal);
  resize();
})();
</script>
