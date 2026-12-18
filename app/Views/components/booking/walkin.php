<?php
$canLock = $trip['status'] === 'scheduled' && \App\Services\TripSeats::canLock();
$passengerSeats = array_filter($layout['seats'], fn($seat) => empty($seat['staff']));
$openCount = count(array_diff(array_column($passengerSeats, 'number'), $booked, $reserved, $locked));
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div id="seatMap" class="seat-map-actions">
    <div class="admin-card-title">Seat map</div>
    <?php if ($canLock): ?>
      <button type="button" class="admin-btn" id="toggleSeatLocks" aria-controls="lockSeatForm walkinSeatPicker" aria-pressed="false">Lock seats</button>
    <?php endif; ?>
  </div>
  <div class="seat-counts">
    <span><?= $openCount ?> open</span><span><?= count($booked) ?> booked</span>
    <span><?= count($reserved) ?> reserved</span><span><?= count($locked) ?> locked</span>
  </div>
  <?php if (($_GET['error'] ?? '') === 'seat_changed'): ?>
    <p role="alert" class="admin-auth-error">Seat availability changed. Review the updated map and try again.</p>
  <?php endif; ?>
  <?php if ($locked && $lockedComment): ?>
    <p><strong>Lock note</strong> <?= e($lockedComment) ?></p>
  <?php endif; ?>
  <?php if (isset($_GET['locks_saved'])): ?>
    <p role="status">Seat locks saved for this departure.</p>
  <?php endif; ?>
  <p id="seatInstructions">Choose open seats to book or reserve for a walk-in passenger.</p>
  <div style="overflow-x:auto; margin-top:6px;" id="walkinSeatPicker">
    <?= component('shared/seat-bus', [
        'layout' => $layout,
        'booked' => $booked,
        'reserved' => $reserved,
        'locked' => $locked,
        'selected' => [],
        'interactive' => true,
        'legend' => 'top',
    ]) ?>
  </div>

  <?php if ($canLock): ?>
    <form hidden method="post" action="/admin/bookings/trip/<?= (int)$trip['id'] ?>/lock-seats" id="lockSeatForm">
      <?= csrf_field() ?>
      <input type="hidden" name="lock_version" value="<?= \App\Services\TripSeats::version($trip) ?>">
      <div id="lockSeatInputs"></div>
      <p id="lockSummary" role="status"></p>
      <label class="field">Lock note (optional)
        <input name="comment" maxlength="255" value="<?= e($lockedComment ?? '') ?>">
      </label>
      <button type="submit" class="admin-btn">Save seat locks</button>
    </form>
  <?php endif; ?>
  <form method="post" action="/admin/bookings/trip/<?= (int)$trip['id'] ?>/add" id="walkinForm">
    <?= csrf_field() ?>
    <div id="walkinSeatInputs"></div>
    <h3>Walk-in booking</h3>
    <?php if (($_GET['error'] ?? '') === 'duplicate_passenger'): ?>
      <p class="admin-auth-error">This passenger already has a seat on this trip. Check the passenger list for this trip.</p>
    <?php endif; ?>
    <div class="field" style="margin-bottom:16px;">
      <p id="walkinSeatSummary" style="margin:8px 0 0; font-size:0.84rem; color:var(--admin-text-soft);">No seats selected yet.</p>
    </div>

    <p id="walkinPassengerHint" style="margin:0 0 16px; font-size:0.84rem; color:var(--admin-text-soft);">Select a seat above to add their passenger details.</p>

    <div class="admin-row admin-row-2b" style="margin-bottom:16px;">
      <div class="field" style="margin:0;">
        <label>Pickup</label>
        <select name="pickup_key" id="walkinPickup" required>
          <option value="direct"><?= e($trip['origin']) ?></option>
          <?php foreach ($routeStops as $stop): ?>
            <option value="<?= e($stop['key']) ?>" data-price="<?= $stop['pickup_price'] ?>"><?= e($stop['name']) ?> · KES <?= \App\Services\RouteStops::formatFare($stop['pickup_price']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label>Drop-off</label>
        <select name="dropoff_key" id="walkinDropoff" required>
          <option value="direct" data-price="<?= (float)$trip['price'] ?>"><?= e($trip['destination']) ?> · Direct KES <?= \App\Services\RouteStops::formatFare($trip['price']) ?></option>
          <?php foreach ($routeStops as $stop): ?>
            <option value="<?= e($stop['key']) ?>" data-price="<?= $stop['price'] ?>"><?= e($stop['name']) ?> · KES <?= \App\Services\RouteStops::formatFare($stop['price']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?= component('booking/stop-fares',['trip'=>$trip,'stops'=>$routeStops]) ?>
    <div id="walkinPassengerFields"></div>
    <div>
      <div class="field">
        <label><input type="checkbox" name="has_luggage" value="1" id="walkinLuggage"> Has luggage</label>
        <input type="text" name="luggage_description" id="walkinLuggageDesc" placeholder="Describe luggage" style="display:none; margin-top:6px;">
      </div>
    </div>

    <div class="admin-row admin-row-2b">
      <div class="field">
        <label><input type="checkbox" name="has_parcel" value="1" id="walkinParcel"> Has a parcel</label>
      </div>
    </div>

    <div id="walkinParcelFields" style="display:none;">
      <div class="admin-row admin-row-3">
        <div class="field">
          <label>Parcel description</label>
          <input type="text" name="parcel_description">
        </div>
        <div class="field">
          <label>Weight (kg)</label>
          <input type="number" step="0.1" name="parcel_weight">
        </div>
        <div class="field">
          <label>Items</label>
          <input type="number" min="1" name="parcel_count">
        </div>
      </div>
      <div class="field">
        <?= component('booking/parcel-price',['name'=>'parcel_price']) ?>
      </div>
    </div>

    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Payment method</label>
        <select name="payment_method" id="walkinMethod">
          <option value="cash">Cash</option>
          <option value="mpesa"><?= $mpesaEnabled ? 'M-Pesa prompt' : 'M-Pesa (record payment)' ?></option>
          <option value="manual">Record payment (reference)</option>
        </select>
      </div>
      <div class="field" id="walkinAmountField">
        <label>Amount paid now (KES) <span id="walkinFareHint" style="font-weight:400; color:var(--admin-text-soft);"></span></label>
        <input type="number" step="1" min="0" name="amount_paid" id="walkinAmountPaid" value="0">
      </div>
      <div class="field" id="walkinReferenceField" style="display:none;">
        <label>Reference / code</label>
        <input type="text" name="payment_reference" placeholder="e.g. till code, bank ref, paybill SMS code">
      </div>
    </div>

    <?php if (!$mpesaEnabled) echo component('booking/manual-mpesa'); ?>
    <input type="hidden" name="action" id="walkinAction" value="pay">
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <button type="submit" class="admin-btn" id="walkinPayBtn">Register &amp; Record Payment</button>
      <button type="submit" class="admin-logout" style="width:auto; padding:10px 16px;" id="walkinReserveBtn">
        Reserve Only (no payment yet — held until 3pm today)
      </button>
    </div>
  </form>
</div>

<style>
.passenger-matches { display:grid; gap:4px; margin-top:5px; font-size:13px; }
.passenger-matches button { padding:10px; text-align:left; background:var(--admin-bg); color:var(--admin-text); border:1px solid var(--admin-border); border-radius:5px; cursor:pointer; }
.passenger-matches button:is(:hover,:focus-visible) { outline:2px solid #2675db; }
</style>
<script>
(function () {
  const dropoffSelect = document.getElementById('walkinDropoff');
  const pickup = document.getElementById('walkinPickup');
  const directLabel = dropoffSelect.options[0].text;
  pickup.onchange = () => {
    dropoffSelect.options[0].text = pickup.selectedIndex
      ? <?= json_encode($trip['destination'], JSON_HEX_TAG) ?> + ' · KES ' + Number(pickup.selectedOptions[0].dataset.price).toLocaleString()
      : directLabel;
    [...dropoffSelect.options].forEach((opt,i) => opt.disabled = i > 0 && i <= pickup.selectedIndex);
    if (dropoffSelect.selectedOptions[0].disabled) dropoffSelect.selectedIndex = 0;
    render();
  };
  function currentFare() {
    if (!dropoffSelect.selectedIndex && pickup.selectedIndex) return Number(pickup.selectedOptions[0].dataset.price);
    const opt = dropoffSelect.options[dropoffSelect.selectedIndex];
    return opt ? parseFloat(opt.getAttribute('data-price')) || 0 : <?= (float) $trip['price'] ?>;
  }
  const seats = document.querySelectorAll('#walkinSeatPicker .js-seatbus-seat:is(.seatbus-open,.seatbus-locked)');
  const inputsBox = document.getElementById('walkinSeatInputs');
  const summary = document.getElementById('walkinSeatSummary');
  const passengerFields = document.getElementById('walkinPassengerFields');
  const passengerHint = document.getElementById('walkinPassengerHint');
  const fareHint = document.getElementById('walkinFareHint');
  const amountPaidInput = document.getElementById('walkinAmountPaid');
  const selected = new Set();
  // Keeps whatever was typed for a seat's name/phone if it's deselected and
  // reselected, instead of wiping it when the fields re-render.
  const savedValues = {};

  async function profileRequest(fields) {
    const response = await fetch('/admin/passenger-suggestions', {
      method: 'POST', cache: 'no-store',
      body: new URLSearchParams({...fields, _token: document.getElementById('walkinForm').elements._token.value})
    });
    if (!response.ok) throw new Error('Profile request failed');
    return response.json();
  }

  function connectPassenger(row, seat) {
    const fields = {};
    const saved = savedValues[seat] ||= {};
    const list = row.querySelector('.passenger-matches');
    let timer, revision = 0;
    function clear() {
      revision++;
      clearTimeout(timer);
      list.replaceChildren();
    }
    for (const key of ['name','phone','id_number','gender']) {
      const input = fields[key] = row.querySelector('[data-passenger="'+key+'"]');
      input.value = saved[key] || '';
      input.addEventListener('input', () => {
        clear();
        if (key === 'name' && saved.selected) {
          for (const other of ['phone','id_number','gender']) fields[other].value = saved[other] = '';
          saved.selected = false;
        }
        saved[key] = input.value;
      });
    }
    const failed = () => { list.textContent = 'Saved details unavailable. Enter the passenger manually.'; };
    fields.name.addEventListener('keydown', e => { if (e.key === 'Escape') clear(); });
    fields.name.addEventListener('input', () => {
      const name = fields.name.value.trim();
      if (name.length < 3) return;
      const current = revision;
      timer = setTimeout(async () => {
        if (!row.isConnected) return;
        try {
          const matches = await profileRequest({name});
          if (revision !== current || !row.isConnected) return;
          for (const match of matches) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = match.name + match.hint;
            button.onclick = async () => {
              clear();
              const request = revision;
              try {
                const passenger = await profileRequest({token:match.token});
                if (!row.isConnected || revision !== request) return;
                if (!passenger) return failed();
                for (const [key,input] of Object.entries(fields)) {
                  input.value = saved[key] = passenger[key] || '';
                }
                saved.selected = true;
                list.textContent = 'Details filled. Confirm with the passenger before booking.';
              } catch { if (revision === request) failed(); }
            };
            list.appendChild(button);
          }
        } catch { if (revision === current) failed(); }
      }, 300);
    });
  }

  function render() {
    inputsBox.innerHTML = '';
    passengerFields.innerHTML = '';

    if (selected.size === 0) {
      summary.textContent = 'No seats selected yet.';
      passengerHint.style.display = 'block';
      fareHint.textContent = '';
      amountPaidInput.value = 0;
      return;
    }

    passengerHint.style.display = 'none';
    const labels = [];
    selected.forEach((seat) => {
      const seatInput = document.createElement('input');
      seatInput.type = 'hidden';
      seatInput.name = 'seat_number[]';
      seatInput.value = seat;
      inputsBox.appendChild(seatInput);

      const btn = document.querySelector('#walkinSeatPicker .js-seatbus-seat[data-seat="' + seat + '"]');
      const label = btn ? btn.textContent.trim() : seat;
      labels.push(label);

      const row = document.createElement('div');
      row.className = 'admin-row admin-row-2b';
      row.style.marginBottom = '10px';
      row.innerHTML = `
        <div class="field"><label>Seat <span></span> · Passenger name
          <input data-passenger="name" name="passenger_name[]" maxlength="150" autocomplete="off" placeholder="Type 3 letters to find a passenger" required>
        </label><div class="passenger-matches" aria-live="polite"></div></div>
        <div class="field"><label>Phone number
          <input data-passenger="phone" type="tel" name="phone[]" maxlength="20" placeholder="07XXXXXXXX">
        </label></div>
        <div class="field"><label>ID number (optional)
          <input data-passenger="id_number" name="id_number[]" maxlength="30" autocomplete="off">
        </label></div>
        <div class="field"><label>Gender (optional)
          <select data-passenger="gender" name="gender[]"><option value="">—</option>
            <option value="male">Male</option><option value="female">Female</option>
          </select>
        </label></div>`;
      row.querySelector('span').textContent = label;
      connectPassenger(row, seat);
      passengerFields.appendChild(row);
    });

    summary.textContent = 'Selected: ' + labels.join(', ');

    const fare = currentFare();
    const total = fare * selected.size;
    fareHint.textContent = '— ' + selected.size + ' seat(s) × KES ' + fare.toLocaleString() + ' = KES ' + total.toLocaleString() + ' total';
    amountPaidInput.value = total;
  }

  dropoffSelect.addEventListener('change', render);

  const toggle = document.getElementById('toggleSeatLocks');
  const lockForm = document.getElementById('lockSeatForm');
  const originalLocks = new Set(<?= json_encode(array_values($locked)) ?>);
  let locks = new Set(originalLocks);
  let editing = false;

  function updateMap() {
    const labels = [];
    const inputs = document.getElementById('lockSeatInputs');
    if (editing) inputs.replaceChildren();
    for (const btn of seats) {
      const seat = Number(btn.dataset.seat);
      const locked = locks.has(seat);
      const state = locked ? 'locked' : selected.has(seat) ? 'selected' : 'open';
      for (const key of ['locked','open','selected']) btn.classList.toggle('seatbus-' + key, key === state);
      btn.disabled = locked && !editing;
      btn.style.cursor = btn.disabled ? 'not-allowed' : 'pointer';
      btn.setAttribute('aria-label', btn.textContent.trim() + ' · ' + state);
      if (editing && locked) {
        labels.push(btn.textContent.trim());
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'seat_number[]';
        field.value = seat;
        inputs.appendChild(field);
      }
    }
    if (editing) document.getElementById('lockSummary').textContent =
      labels.length ? 'Seats to keep locked · ' + labels.join(', ') : originalLocks.size ? 'Saving will unlock all seats.' : 'No seats selected for locking.';
    if (toggle) {
      toggle.disabled = selected.size > 0;
      document.getElementById('seatInstructions').textContent = editing
        ? 'Select open seats to lock them or locked seats to release them. Save to apply changes.'
        : selected.size ? 'Clear your selection before managing seat locks.'
        : 'Choose open seats to book or reserve for a walk-in passenger.';
    }
  }

  if (toggle) toggle.onclick = () => {
    editing = !editing;
    locks = new Set(originalLocks);
    lockForm.reset();
    lockForm.hidden = !editing;
    document.getElementById('walkinForm').hidden = editing;
    toggle.textContent = editing ? 'Cancel lock changes' : 'Lock seats';
    toggle.setAttribute('aria-pressed', String(editing));
    updateMap();
  };
  seats.forEach(btn => btn.addEventListener('click', () => {
    const seat = Number(btn.dataset.seat);
    const target = editing ? locks : selected;
    if (target.has(seat)) target.delete(seat);
    else target.add(seat);
    updateMap();
    if (!editing) render();
  }));
  updateMap();
  render();
})();

document.getElementById('walkinLuggage').addEventListener('change', function () {
  document.getElementById('walkinLuggageDesc').style.display = this.checked ? 'block' : 'none';
});
document.getElementById('walkinParcel').addEventListener('change', function () {
  document.getElementById('parcel_price').disabled = !this.checked;
  document.getElementById('walkinParcelFields').style.display = this.checked ? 'block' : 'none';
});
document.getElementById('walkinMethod').addEventListener('change', function () {
  document.getElementById('walkinAmountPaid').disabled = this.value === 'mpesa';
  document.getElementById('walkinAmountField').style.display = this.value === 'mpesa' ? 'none' : 'block';
  document.getElementById('walkinReferenceField').style.display = this.value === 'manual' ? 'block' : 'none';
});

document.getElementById('walkinReserveBtn').addEventListener('click', function () {
  document.getElementById('walkinAction').value = 'reserve';
});
document.getElementById('walkinPayBtn').addEventListener('click', function () {
  document.getElementById('walkinAction').value = 'pay';
});

</script>
