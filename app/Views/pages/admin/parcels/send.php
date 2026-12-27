<?php
/** @var array $routes, bool $mpesaEnabled, array $errors, array $old */
?>
<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-card-title">New parcel</div>
</div>

<?php if (!empty($errors)): ?>
  <div class="admin-auth-error" style="margin-bottom:16px;">
    <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="admin-card parcel-consignment">
  <?php
    $oldRows = [];
    if (!empty($old)) {
      $oldRows[] = ['item_name'=>$old['item_name']??'','packaging_type'=>$old['packaging_type']??'','item_quantity'=>$old['item_quantity']??1,'delivered_at'=>$old['delivered_at']??'Office','cost'=>$old['cost']??''];
      foreach ((array)($old['additional'] ?? []) as $row) {
        $oldRows[] = ['item_name'=>$row['item_name']??'','packaging_type'=>$row['packaging_type']??'','item_quantity'=>$row['item_quantity']??1,'delivered_at'=>$row['delivered_at']??'Office','cost'=>$row['cost']??''];
      }
    }
  ?>
  <script type="application/json" id="oldItemsData"><?= json_encode($oldRows, JSON_HEX_TAG) ?></script>
  <form method="post" action="/admin/parcels" id="parcelForm">
    <?= csrf_field() ?>
    <input type="hidden" id="parcelQuantity" name="quantity" value="1">

    <div class="parcel-consignment-grid">
      <div>
        <h3 class="parcel-section-title">Parcel Details</h3>
        <?php if (!$routes): ?><p class="admin-auth-error">No active routes are available for parcels.</p><?php endif; ?>
        <div class="field" style="margin-bottom:16px">
          <label for="routeSelect">Route</label>
          <select name="route_select" id="routeSelect" required data-office="<?= (int)($_SESSION['admin_office_id'] ?? 0) ?>">
            <?php foreach ($routes as $r):
              $points = ['office_'.$r['office_id']=>$r['origin']]
                  + array_column($r['stops'],'name','key')
                  + ['office_'.$r['arrival_office_id']=>$r['destination']];
            ?>
              <option value="<?= (int)$r['id'] ?>" data-points="<?= e(json_encode($points, JSON_THROW_ON_ERROR)) ?>"
                      <?= (int)($old['route_select'] ?? 0) === (int)$r['id'] ? 'selected' : '' ?>>
                <?= e($r['origin']) ?> - <?= e($r['destination']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <small>Select a route to populate pickup &amp; dropoff point respectively</small>
          <select id="parcelPickup" name="pickup_key" required hidden data-old="<?= old($old,'pickup_key') ?>"></select>
        </div>
        <div class="field" style="margin-bottom:16px">
          <label for="parcelDrop">Destination</label>
          <select id="parcelDrop" name="dropoff_key" required data-old="<?= old($old,'dropoff_key') ?>"></select>
        </div>
        <div class="field" style="margin-bottom:16px">
          <label for="parcelDate">Travel date</label>
          <input id="parcelDate" type="date" name="travel_date" value="<?= old($old,'travel_date') ?: date('Y-m-d') ?>" min="<?= e(date('Y-m-d')) ?>" required>
        </div>

        <h3 class="parcel-section-title">Sender Name</h3>
        <div class="field" style="margin-bottom:16px">
          <input type="text" name="sender_name" value="<?= old($old, 'sender_name') ?>" required>
        </div>
        <div class="field" style="margin-bottom:16px">
          <label>Sender ID number</label>
          <input type="text" name="sender_id_number" value="<?= old($old, 'sender_id_number') ?>">
        </div>
        <div class="field" style="margin-bottom:16px">
          <label>Sender phone number <small>(Format: 7********)</small></label>
          <input type="tel" data-local-mobile name="sender_phone" placeholder="07XXXXXXXX" value="<?= old($old, 'sender_phone') ?>" required>
        </div>

        <h3 class="parcel-section-title">Receiver Name</h3>
        <div class="field" style="margin-bottom:16px">
          <input type="text" name="recipient_name" value="<?= old($old, 'recipient_name') ?>" required>
        </div>
        <div class="field" style="margin-bottom:16px">
          <label>Receiver ID number</label>
          <input type="text" name="recipient_id_number" value="<?= old($old, 'recipient_id_number') ?>">
        </div>
        <div class="field">
          <label>Receiver phone number <small>(Format: 7********)</small></label>
          <input type="tel" data-local-mobile name="recipient_phone" placeholder="07XXXXXXXX" value="<?= old($old, 'recipient_phone') ?>" required>
        </div>
      </div>

      <div>
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px;">
          <h3 class="parcel-section-title" style="margin:0;">Booking</h3>
          <button type="button" id="addItemBtn" class="admin-btn" style="width:auto; padding:8px 14px;">+ Add item</button>
        </div>
        <p style="color:var(--admin-text-soft); font-size:0.82rem; margin-top:0;">Click <strong>+ Add Item</strong> button to add new parcel items</p>
        <div style="overflow-x:auto;">
        <table class="admin-table parcel-items-table">
          <thead><tr><th>#</th><th>Name</th><th>Type</th><th>Quantity</th><th>Delivered At</th><th>Price</th><th></th></tr></thead>
          <tbody id="parcelItems"></tbody>
        </table>
        </div>

        <h3 class="parcel-section-title" style="margin-top:24px;">Payment</h3>
        <div class="admin-row admin-row-2b">
          <div class="field">
            <label>Total amount</label>
            <input type="text" id="sendingTotal" readonly value="0.00">
          </div>
          <div class="field" style="align-self:center;">
            <label style="display:flex; align-items:center; gap:8px; font-weight:400;">
              <input type="checkbox" name="at_owners_risk" value="1" <?= !empty($old['at_owners_risk']) ? 'checked' : '' ?>> At owners risk
            </label>
          </div>
          <div class="field">
            <label>Payment type</label>
            <select name="payment_method" id="parcelPaymentMethod">
              <option value="cash">Cash</option>
              <option value="mpesa" <?= ($old['payment_method'] ?? '')==='mpesa'?'selected':'' ?>><?= $mpesaEnabled ? 'M-Pesa prompt' : 'M-Pesa (record payment)' ?></option>
            </select>
          </div>
          <div class="field" id="parcelAmountField">
            <label>Amount paid now (KES)</label>
            <input type="number" step="0.01" min="0" name="amount_paid" id="parcelAmountPaid" value="<?= old($old,'amount_paid','0') ?>">
          </div>
        </div>
        <p id="allocationNote" hidden>Partial cash payments apply to parcels in the order listed.</p>
        <?php if (!$mpesaEnabled) echo component('booking/manual-mpesa',['reference'=>$old['mpesa_reference'] ?? '']); ?>

        <div class="field" style="margin-top:16px;">
          <label>Additional description</label>
          <textarea name="description" rows="3"><?= e($old['description'] ?? '') ?></textarea>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
          <a href="/admin/parcels" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
          <button type="submit" class="admin-btn" style="background:#3cb043; width:auto; padding:10px 20px;">Create Parcel</button>
        </div>
      </div>
    </div>
  </form>
</div>

<div id="createParcelBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center; padding:16px;">
  <div class="admin-card" style="width:100%; max-width:720px; max-height:90vh; overflow:auto;">
    <div class="admin-card-title" style="margin-bottom:16px;">Create Parcel(s)</div>
    <div class="admin-row admin-row-2b" style="margin-bottom:16px; font-size:0.86rem;">
      <p style="margin:0;"><strong>Sender Name:</strong> <span id="cpSenderName"></span></p>
      <p style="margin:0;"><strong>Receiver Name:</strong> <span id="cpRecipientName"></span></p>
      <p style="margin:0;"><strong>Sender Phone:</strong> <span id="cpSenderPhone"></span></p>
      <p style="margin:0;"><strong>Receiver Phone:</strong> <span id="cpRecipientPhone"></span></p>
      <p style="margin:0;"><strong>Pickup:</strong> <span id="cpPickup"></span></p>
      <p style="margin:0;"><strong>Dropoff:</strong> <span id="cpDropoff"></span></p>
    </div>
    <table class="admin-table" style="width:100%;">
      <thead><tr><th>#</th><th>Description</th><th>Type</th><th>Quantity</th><th>Delivered At</th><th>Total Price</th></tr></thead>
      <tbody id="cpRows"></tbody>
      <tfoot><tr><td colspan="5" style="font-weight:700;">Total Amount</td><td id="cpTotal" style="font-weight:700;"></td></tr></tfoot>
    </table>
    <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:16px;">
      <button type="button" id="cpCancel" class="admin-logout" style="width:auto; padding:10px 16px;">Cancel</button>
      <button type="button" id="cpConfirm" class="admin-btn" style="background:#3cb043; width:auto; padding:10px 20px;">Confirm</button>
    </div>
  </div>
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
    // Keep both directions selectable at all times — only silently swap the
    // posted route when the current one no longer matches the chosen
    // pickup/dropoff, instead of hiding the other direction from the list.
    const current = route.value;
    const matches = runs.filter(run => onward(run).includes(drop.value));
    if (!matches.some(run => run.option.value === current)) {
      const best = matches[0] || runs.find(run => run.option.value === current) || runs[0];
      if (best) route.value = best.option.value;
    }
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
  const body = document.getElementById('parcelItems');
  const method = document.getElementById('parcelPaymentMethod');
  const payment = document.getElementById('parcelAmountField');
  const minPrice = <?= \App\Services\ParcelPrice::MINIMUM ?>;

  function rowHtml(i) {
    const prefix = i === 0 ? '' : 'additional['+(i-1)+']';
    const name = key => i === 0 ? key : prefix+'['+key+']';
    return `<tr>
      <td>${i+1}</td>
      <td><input data-field="item_name" type="text" name="${name('item_name')}" maxlength="191" placeholder="Name" required></td>
      <td><input data-field="packaging_type" type="text" name="${name('packaging_type')}" maxlength="100" placeholder="Type" required></td>
      <td><input data-field="item_quantity" type="number" min="1" max="9999" name="${name('item_quantity')}" value="1" placeholder="Quantity" style="width:70px;"></td>
      <td>
        <select data-field="delivered_at" name="${name('delivered_at')}">
          <option value="Office">Office</option>
          <option value="Door">Door delivery</option>
        </select>
      </td>
      <td><input data-field="cost" type="text" inputmode="decimal" autocomplete="off" name="${name('cost')}" placeholder="Price" required></td>
      <td><button type="button" class="admin-logout parcel-remove-row" style="width:auto; padding:5px 10px; color:#c0271f;">Remove</button></td>
    </tr>`;
  }

  function renumber() {
    [...body.children].forEach((row,i) => {
      row.children[0].textContent = i+1;
      const prefix = i === 0 ? '' : 'additional['+(i-1)+']';
      const name = key => i === 0 ? key : prefix+'['+key+']';
      row.querySelectorAll('[data-field]').forEach(input => { input.name = name(input.dataset.field); });
    });
    quantity.value = body.children.length;
  }

  document.getElementById('addItemBtn').addEventListener('click', () => {
    body.insertAdjacentHTML('beforeend', rowHtml(body.children.length));
    renumber();
    updateTotal();
  });
  body.addEventListener('click', event => {
    if (!event.target.classList.contains('parcel-remove-row')) return;
    if (body.children.length <= 1) return;
    event.target.closest('tr').remove();
    renumber();
    updateTotal();
  });

  const amountPaid = document.getElementById('parcelAmountPaid');
  let amountPaidTouched = false;
  amountPaid.addEventListener('input', () => { amountPaidTouched = true; });

  function updateTotal() {
    let cents = 0;
    for (const input of body.querySelectorAll('[data-field="cost"]')) {
      const valid = /^\d{1,8}(?:\.\d{1,2})?$/.test(input.value) && Number(input.value) >= minPrice;
      input.setCustomValidity(input.value && !valid ? 'Enter a valid parcel price.' : '');
      if (valid) cents += Math.round(Number(input.value)*100);
    }
    const total = cents/100;
    document.getElementById('sendingTotal').value = total.toLocaleString('en-KE',{minimumFractionDigits:2,maximumFractionDigits:2});
    payment.hidden = method.value === 'mpesa';
    payment.querySelector('input').disabled = payment.hidden;
    payment.querySelector('input').max = String(total);
    document.getElementById('allocationNote').hidden = payment.hidden || body.children.length===1;
    // One amount by default — the price entered IS what's paid, so keep
    // "Amount paid now" mirroring the total unless staff deliberately edits
    // it (e.g. to take a smaller, partial cash payment).
    if (!amountPaidTouched && !payment.hidden) amountPaid.value = total.toFixed(2);
  }
  const oldItems = JSON.parse(document.getElementById('oldItemsData').textContent || '[]');
  if (oldItems.length) {
    oldItems.forEach((item, i) => {
      body.insertAdjacentHTML('beforeend', rowHtml(i));
      const row = body.lastElementChild;
      row.querySelector('[data-field="item_name"]').value = item.item_name;
      row.querySelector('[data-field="packaging_type"]').value = item.packaging_type;
      row.querySelector('[data-field="item_quantity"]').value = item.item_quantity;
      row.querySelector('[data-field="delivered_at"]').value = item.delivered_at;
      row.querySelector('[data-field="cost"]').value = item.cost;
    });
    renumber();
  } else {
    body.insertAdjacentHTML('beforeend', rowHtml(0));
  }
  body.addEventListener('input', updateTotal);
  method.addEventListener('change', updateTotal);
  updateTotal();

  const form = document.getElementById('parcelForm');
  const backdrop = document.getElementById('createParcelBackdrop');
  let confirmed = false;
  form.addEventListener('submit', event => {
    if (confirmed) return;
    event.preventDefault();
    document.getElementById('cpSenderName').textContent = form.elements.sender_name.value;
    document.getElementById('cpRecipientName').textContent = form.elements.recipient_name.value;
    document.getElementById('cpSenderPhone').textContent = form.elements.sender_phone.value;
    document.getElementById('cpRecipientPhone').textContent = form.elements.recipient_phone.value;
    document.getElementById('cpPickup').textContent = form.elements.pickup_key.selectedOptions[0]?.text || '';
    document.getElementById('cpDropoff').textContent = form.elements.dropoff_key.selectedOptions[0]?.text || '';
    const rows = document.getElementById('cpRows');
    rows.innerHTML = '';
    [...body.children].forEach((row,i) => {
      const name = row.querySelector('[data-field="item_name"]').value;
      const type = row.querySelector('[data-field="packaging_type"]').value;
      const qty = row.querySelector('[data-field="item_quantity"]').value;
      const deliveredAt = row.querySelector('[data-field="delivered_at"]').value;
      const price = row.querySelector('[data-field="cost"]').value;
      rows.insertAdjacentHTML('beforeend', `<tr><td>${i+1}</td><td>${name}</td><td>${type}</td><td>${qty}</td><td>${deliveredAt}</td><td>${price}</td></tr>`);
    });
    document.getElementById('cpTotal').textContent = document.getElementById('sendingTotal').value;
    backdrop.style.display = 'flex';
  });
  document.getElementById('cpCancel').addEventListener('click', () => { backdrop.style.display = 'none'; });
  document.getElementById('cpConfirm').addEventListener('click', () => {
    confirmed = true;
    backdrop.style.display = 'none';
    form.requestSubmit();
  });
})();
</script>
