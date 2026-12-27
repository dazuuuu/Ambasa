<?php
$deskSale = ($_SESSION['admin_account_type'] ?? '') === 'frontdesk';
// A trip whose travel date has passed: seat map stays visible (for the
// hover-to-identify-a-passenger lookup and the table below) but nothing on
// this page can sell, reserve or lock a seat on it any more.
$isPast = $isPast ?? (($trip['travel_date'] ?? date('Y-m-d')) < date('Y-m-d'));
$run = ($deskSale && !$isPast) ? ($schedule['runs'][$trip['id']] ?? null) : null;
$canLock = !$isPast && $trip['status'] === 'scheduled' && \App\Services\TripSeats::canLock();
$passengerSeats = array_filter($layout['seats'], fn($seat) => empty($seat['staff']));
$openCount = count(array_diff(array_column($passengerSeats, 'number'), $booked, $reserved, $locked));
// So staff hovering a booked/reserved seat on the map can see who holds it,
// without having to cross-reference the Travel List table below by seat number.
$seatInfo = [];
foreach ($passengers ?? [] as $p) {
    if (empty($p['seat_number'])) continue;
    $detail = ($p['channel'] ?? '') === 'office'
        ? trim(($p['booked_by_office_name'] ?? 'Office').(!empty($p['booked_by_name']) ? ' · '.$p['booked_by_name'] : ''))
        : 'Online booking';
    $destination = trim((string) ($p['dropoff_point'] ?? '')) ?: ($trip['destination'] ?? '');
    if ($destination !== '') $detail .= ' · to ' . $destination;
    $seatInfo[(int) $p['seat_number']] = ['name' => $p['passenger_name'] ?? '', 'detail' => $detail];
}
?>
<div class="<?= $deskSale ? 'fd-workspace' : 'admin-card walkin-card' ?>" style="margin-bottom:20px;">
  <div class="walkin-map <?= $deskSale ? 'admin-card' : '' ?>">
  <div id="seatMap" class="seat-map-actions">
    <div class="admin-card-title"><?= $deskSale ? 'Bus layout' : 'Seat map' ?></div>
  </div>
  <div class="seat-counts">
    <span><?= $openCount ?> open</span><span><?= count($booked) ?> booked</span>
    <span><?= count($reserved) ?> reserved</span><span><?= count($locked) ?> locked</span>
  </div>
  <?php if (($_GET['error'] ?? '') === 'seat_changed'): ?>
    <p role="alert" class="admin-auth-error">Seat availability changed. Review the updated map and try again.</p>
  <?php endif; ?>
  <?php if (isset($_GET['locks_saved'])): ?>
    <p role="status">Seat locks saved for this departure.</p>
  <?php endif; ?>
  <p id="seatInstructions"><?php if ($isPast): ?>This trip has already travelled — the map is read-only. Hover a seat to see who was on it.<?php else: ?>Select an open seat to book or reserve.<?php if ($canLock): ?> Select open seats to lock them. A locked seat can only be unlocked from Staff Seats.<?php endif; ?><?php endif; ?></p>
  <div style="overflow-x:auto; margin-top:6px;" id="walkinSeatPicker">
    <?= component('shared/seat-bus', [
        'layout' => $layout,
        'booked' => $booked,
        'reserved' => $reserved,
        'locked' => $locked,
        'seatInfo' => $seatInfo,
        'selected' => [],
        'interactive' => !$isPast,
        'legend' => $deskSale ? 'bottom' : 'top',
        'deskLegend' => $deskSale,
        'lockToggle' => $canLock,
    ]) ?>
  </div>
  <?php if ($canLock): ?>
    <form method="post" action="/admin/bookings/trip/<?= (int)$trip['id'] ?>/lock-seats" id="lockSeatForm" style="display:none">
      <?= csrf_field() ?>
      <input type="hidden" name="lock_version" value="<?= \App\Services\TripSeats::version($trip) ?>">
      <?php if ($run): ?>
        <input type="hidden" name="pickup" value="<?= e($schedule['pickup']) ?>">
        <input type="hidden" name="dropoff" value="<?= e($schedule['dropoff']) ?>">
      <?php endif; ?>
      <div id="lockSeatInputs"></div>
    </form>
    <div class="seat-lock-panel">
      <label class="field">Seat lock comment
        <input form="lockSeatForm" name="comment" id="lockComment" maxlength="255">
      </label>
      <button type="submit" form="lockSeatForm" class="admin-btn seat-lock-btn" id="lockSeatsBtn" disabled>Lock Seats</button>
    </div>
  <?php endif; ?>

  </div>
  <div <?= $isPast ? 'style="display:none;" aria-hidden="true"' : '' ?>>
  <?php if ($deskSale): ?>
    <section class="admin-card fd-ticket">
      <?php if ($run) require __DIR__.'/../frontdesk/ticket-information.php'; ?>
  <?php endif; ?>
  <form method="post" action="/admin/bookings/trip/<?= (int)$trip['id'] ?>/add" id="walkinForm" <?= $deskSale ? 'data-no-loading' : '' ?>>
    <?= csrf_field() ?>
    <div id="walkinSeatInputs"></div>
    <h3 class="admin-card-title"><?= $deskSale ? 'Booking details' : 'Passenger and payment' ?></h3>
    <?php if (($_GET['error'] ?? '') === 'duplicate_passenger'): ?>
      <p class="admin-auth-error">This passenger already has a seat on this trip. Check the passenger list for this trip.</p>
    <?php endif; ?>
    <div class="field" style="margin-bottom:16px;">
      <p id="walkinSeatSummary" style="margin:8px 0 0; font-size:0.84rem; color:var(--admin-text-soft);">No seats selected yet.</p>
    </div>

    <p id="walkinPassengerHint" style="margin:0 0 16px; font-size:0.84rem; color:var(--admin-text-soft);">Select a seat above to add their passenger details.</p>

    <?php if ($deskSale): ?>
      <label class="fd-reserve">Is this a reservation?
        <input type="checkbox" id="deskReservation" role="switch">
      </label>
      <small>Reserve without payment until 3 pm on the travel date.</small>
    <?php endif; ?>
    <div id="walkinDetails">
    <div class="admin-row admin-row-2b" style="margin-bottom:16px;">
      <div class="field" style="margin:0;">
        <label for="walkinPickup"><?= $deskSale ? 'Boarding point' : 'Pickup' ?></label>
        <select name="pickup_key" id="walkinPickup" required>
          <option value="direct"><?= e($trip['origin']) ?></option>
          <?php foreach ($routeStops as $stop): ?>
            <option value="<?= e($stop['key']) ?>" data-price="<?= $stop['pickup_price'] ?>" <?= ($run['start'] ?? '') === $stop['key'] ? 'selected' : '' ?>><?= e($stop['name']) ?> · KES <?= \App\Services\RouteStops::formatFare($stop['pickup_price']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="walkinDropoff"><?= $deskSale ? 'Drop off point' : 'Drop-off' ?></label>
        <select name="dropoff_key" id="walkinDropoff" required>
          <option value="direct" data-price="<?= (float)$trip['price'] ?>"><?= e($trip['destination']) ?> · Direct KES <?= \App\Services\RouteStops::formatFare($trip['price']) ?></option>
          <?php foreach ($routeStops as $stop): ?>
            <option value="<?= e($stop['key']) ?>" data-price="<?= $stop['price'] ?>" <?= ($run['end'] ?? '') === $stop['key'] ? 'selected' : '' ?>><?= e($stop['name']) ?> · KES <?= \App\Services\RouteStops::formatFare($stop['price']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php if (!$deskSale) echo component('booking/stop-fares',['trip'=>$trip,'stops'=>$routeStops]); ?>
    <button type="button" id="walkinCopyDetails" class="admin-btn" style="width:auto; padding:10px 18px; margin-bottom:12px; display:none;">Copy passenger details to all seats</button>
    <div id="walkinPassengerFields"></div>
    <?php if ($deskSale): ?><details style="margin:12px 0"><summary>Add luggage or a parcel</summary><?php endif; ?>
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

    <?php if ($deskSale): ?></details><?php endif; ?>
    <?php if ($deskSale): ?>
      <h3 class="admin-card-title">Payment details</h3>
      <fieldset id="deskPayment">
    <?php endif; ?>
    <div class="<?= $deskSale ? 'fd-payment' : 'admin-row admin-row-2b' ?>">
      <?php if ($deskSale): ?>
        <label>Total fare<input id="deskFare" readonly value="0.00"></label>
        <label>Total discount<input type="number" step="0.01" min="0" id="deskDiscount" name="discount" value="0" title="Reduces the fare paid below the total fare"></label>
      <?php endif; ?>
      <div class="field fd-method">
        <label for="walkinMethod"><?= $deskSale ? 'Choose a payment method' : 'Payment method' ?></label>
        <select name="payment_method" id="walkinMethod">
          <option value="cash">Cash</option>
          <option value="mpesa"><?= $mpesaEnabled ? 'M-Pesa prompt' : 'M-Pesa (record payment)' ?></option>
          <option value="manual">Record payment (reference)</option>
        </select>
      </div>
      <div class="field" id="walkinAmountField">
        <label for="walkinAmountPaid"><?= $deskSale ? 'Fare paid' : 'Amount paid now (KES)' ?> <span id="walkinFareHint" style="font-weight:400; color:var(--admin-text-soft);"></span></label>
        <input type="number" step="0.01" min="0" name="amount_paid" id="walkinAmountPaid" value="0">
      </div>
      <div class="field" id="walkinReferenceField" style="display:none;">
        <label>Reference / code</label>
        <input type="text" name="payment_reference" placeholder="e.g. till code, bank ref, paybill SMS code">
      </div>
    </div>

    <?php if (!$mpesaEnabled) echo component('booking/manual-mpesa'); ?>
    <?php if ($deskSale): ?></fieldset><p><strong id="walkinTotal" aria-live="polite"></strong></p><?php endif; ?>
    <input type="hidden" name="action" id="walkinAction" value="pay">
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <button type="submit" class="admin-btn" id="walkinPayBtn" <?= $deskSale ? 'disabled' : '' ?>><?= $deskSale ? 'Issue ticket &amp; print' : 'Register &amp; Record Payment' ?></button>
      <button type="submit" class="admin-logout" style="width:auto; padding:10px 16px;" id="walkinReserveBtn" <?= $deskSale ? 'disabled' : '' ?>>
        <?= $deskSale ? 'Reserve seats' : 'Reserve only · Held until 3 pm on travel day' ?>
      </button>
    </div>
    </div>
  </form>
  <?php if ($deskSale): ?></section><?php endif; ?>
  </div>
</div>

<?php if ($deskSale): ?>
<div id="makeBookingBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center; padding:16px;">
  <div class="admin-card" style="width:100%; max-width:720px; max-height:90vh; overflow:auto;">
    <div class="admin-card-title" style="margin-bottom:16px;">Make Booking(s)</div>
    <div class="admin-row admin-row-3" style="margin-bottom:16px; font-size:0.86rem;">
      <p style="margin:0;"><strong>Pickup point:</strong> <span id="mbPickup"></span></p>
      <p style="margin:0;"><strong>Dropoff point:</strong> <span id="mbDropoff"></span></p>
      <p style="margin:0;"><strong>Departure Time:</strong> <?= e(date('h:i A', strtotime($trip['departure_time']))) ?></p>
      <p style="margin:0;"><strong>Route:</strong> <?= e($trip['origin']) ?>-<?= e($trip['destination']) ?></p>
      <p style="margin:0;"><strong>Travel Day:</strong> <?= e(date('D', strtotime($trip['travel_date']))) ?></p>
      <p style="margin:0;"><strong>Travel Date:</strong> <?= e($trip['travel_date']) ?></p>
    </div>
    <table style="width:100%; border-collapse:collapse; font-size:0.86rem;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:8px;">#</th><th style="padding:8px;">Name</th><th style="padding:8px;">Phone No.</th>
          <th style="padding:8px;">Seat No.</th><th style="padding:8px;">Seat Price</th><th style="padding:8px;">Fare Paid</th>
        </tr>
      </thead>
      <tbody id="mbRows"></tbody>
      <tfoot>
        <tr><td colspan="4"></td><td style="padding:8px; font-weight:600;">Total</td><td id="mbTotal" style="padding:8px; font-weight:600;"></td></tr>
      </tfoot>
    </table>
    <div style="display:flex; gap:10px; margin-top:18px;">
      <button type="button" class="admin-btn" id="mbConfirm" style="background:#7cb305;">Confirm</button>
      <button type="button" class="admin-logout" id="mbCancel" style="width:auto; padding:10px 16px;">Cancel</button>
    </div>
  </div>
</div>
<?php endif; ?>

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
  const seats = document.querySelectorAll('#walkinSeatPicker .js-seatbus-seat.seatbus-open');
  const inputsBox = document.getElementById('walkinSeatInputs');
  const summary = document.getElementById('walkinSeatSummary');
  const passengerFields = document.getElementById('walkinPassengerFields');
  const passengerHint = document.getElementById('walkinPassengerHint');
  const copyDetailsBtn = document.getElementById('walkinCopyDetails');
  copyDetailsBtn.addEventListener('click', () => {
    const rows = passengerFields.querySelectorAll('.admin-row-2b');
    if (rows.length < 2) return;
    const first = rows[0];
    const name = first.querySelector('[data-passenger="name"]').value;
    const phone = first.querySelector('[data-passenger="phone"]').value;
    const idNumber = first.querySelector('[data-passenger="id_number"]').value;
    const gender = first.querySelector('[data-passenger="gender"]').value;
    for (let i = 1; i < rows.length; i++) {
      rows[i].querySelector('[data-passenger="name"]').value = name;
      rows[i].querySelector('[data-passenger="phone"]').value = phone;
      rows[i].querySelector('[data-passenger="id_number"]').value = idNumber;
      rows[i].querySelector('[data-passenger="gender"]').value = gender;
    }
  });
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

  const deskSale = <?= json_encode($deskSale) ?>;
  const parcel = document.getElementById('walkinParcel');
  const parcelPrice = document.getElementById('parcel_price');
  const method = document.getElementById('walkinMethod');
  const pay = document.getElementById('walkinPayBtn');
  function grossFare() {
    return currentFare() * selected.size + (parcel.checked ? Number(parcelPrice.value) || 0 : 0);
  }
  function totalDue() {
    const gross = grossFare();
    const discountInput = deskSale ? document.getElementById('deskDiscount') : null;
    const discount = discountInput ? Math.min(Number(discountInput.value) || 0, gross) : 0;
    return gross - discount;
  }
  function updateTotal() {
    const gross = grossFare();
    const due = totalDue();
    amountPaidInput.value = deskSale && document.getElementById('deskReservation').checked ? '0.00' : due.toFixed(2);
    fareHint.textContent = '· KES ' + due.toLocaleString() + ' total';
    if (deskSale) {
      document.getElementById('deskFare').value = currentFare().toFixed(2);
      document.getElementById('walkinTotal').textContent = 'Total due · KES ' + due.toLocaleString();
      const confirmation = document.querySelector('#manualMpesa [type=checkbox]');
      if (confirmation) confirmation.checked = false;
    }
    updateAction();
  }
  function updateAction() {
    if (!deskSale) return;
    const hold = document.getElementById('deskReservation').checked;
    const reserve = document.getElementById('walkinReserveBtn');
    document.getElementById('deskPayment').disabled = hold;
    document.getElementById('walkinAction').value = hold ? 'reserve' : 'pay';
    pay.hidden = hold;
    pay.disabled = hold || selected.size === 0;
    reserve.disabled = selected.size === 0;
    reserve.textContent = 'Reserve seats';
    const prompt = method.value === 'mpesa' && <?= json_encode($mpesaEnabled) ?>;
    pay.textContent = prompt ? 'Send M-Pesa prompt' :
      method.value === 'cash' && Number(amountPaidInput.value) < totalDue()
        ? 'Save partial payment' : 'Issue ticket & print';
  }
  parcel.addEventListener('change', updateTotal);
  parcelPrice.addEventListener('input', updateTotal);
  method.addEventListener('change', updateAction);
  if (deskSale) {
    document.getElementById('deskDiscount').addEventListener('input', updateTotal);
    const form = document.getElementById('walkinForm');
    document.getElementById('deskReservation').addEventListener('change', updateTotal);
    const reserve = document.getElementById('walkinReserveBtn');
    reserve.addEventListener('click', () => {
      document.getElementById('deskReservation').checked = true;
      updateTotal();
    });
    const mbBackdrop = document.getElementById('makeBookingBackdrop');
    let confirmed = false;

    function openMakeBookingModal() {
      document.getElementById('mbPickup').textContent = pickup.selectedOptions[0].text.split(' · ')[0];
      document.getElementById('mbDropoff').textContent = dropoffSelect.selectedOptions[0].text.split(' · ')[0];
      const fare = currentFare();
      const farePaidEach = selected.size ? Number(amountPaidInput.value) / selected.size : 0;
      const rows = document.getElementById('mbRows');
      rows.innerHTML = '';
      let i = 0;
      selected.forEach(seat => {
        i++;
        const row = document.querySelector('#walkinPassengerFields .admin-row-2b:nth-of-type(' + i + ')');
        const name = row ? row.querySelector('[data-passenger="name"]').value : '';
        const phone = row ? row.querySelector('[data-passenger="phone"]').value : '';
        const btn = document.querySelector('#walkinSeatPicker .js-seatbus-seat[data-seat="' + seat + '"]');
        const label = btn ? btn.textContent.trim() : seat;
        const tr = document.createElement('tr');
        tr.innerHTML = '<td style="padding:8px;">' + i + '</td><td style="padding:8px;"></td><td style="padding:8px;"></td>'
          + '<td style="padding:8px;">' + label + '</td><td style="padding:8px;">' + fare.toLocaleString() + '</td>'
          + '<td style="padding:8px;">' + farePaidEach.toLocaleString() + '</td>';
        tr.children[1].textContent = name;
        tr.children[2].textContent = phone;
        rows.appendChild(tr);
      });
      document.getElementById('mbTotal').textContent = Number(amountPaidInput.value).toLocaleString();
      mbBackdrop.style.display = 'flex';
    }
    document.getElementById('mbCancel').addEventListener('click', () => { mbBackdrop.style.display = 'none'; });
    document.getElementById('mbConfirm').addEventListener('click', () => {
      confirmed = true;
      mbBackdrop.style.display = 'none';
      form.requestSubmit();
    });

    form.addEventListener('submit', event => {
      if (!selected.size) return event.preventDefault();
      if (!confirmed) {
        event.preventDefault();
        openMakeBookingModal();
        return;
      }
      document.getElementById('walkinAction').value = document.getElementById('deskReservation').checked ? 'reserve' : 'pay';
      pay.disabled = reserve.disabled = true;
      (document.getElementById('deskReservation').checked ? reserve : pay).textContent = 'Processing…';
    });
    window.addEventListener('pageshow', () => {
      confirmed = false;
      pay.disabled = reserve.disabled = false;
      updateAction();
    });
  }
  amountPaidInput.addEventListener('input', updateAction);
  function render() {
    inputsBox.innerHTML = '';
    passengerFields.innerHTML = '';

    if (selected.size === 0) {
      summary.textContent = deskSale ? 'You have selected 0 seats' : 'No seats selected yet.';
      passengerHint.style.display = deskSale ? 'none' : 'block';
      copyDetailsBtn.style.display = 'none';
      fareHint.textContent = '';
      amountPaidInput.value = 0;
      if (deskSale) updateTotal();
      return;
    }

    passengerHint.style.display = 'none';
    copyDetailsBtn.style.display = selected.size > 1 ? 'inline-block' : 'none';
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
          <input <?= $deskSale ? 'required' : '' ?> data-passenger="phone" type="tel" data-local-mobile name="phone[]" maxlength="20" placeholder="07XXXXXXXX">
        </label></div>
        <div class="field"><label>ID number
          <input data-passenger="id_number" name="id_number[]" maxlength="30" autocomplete="off" required>
        </label></div>
        <div class="field"><label>Gender (optional)
          <select data-passenger="gender" name="gender[]"><option value="">—</option>
            <option value="male">Male</option><option value="female">Female</option>
          </select>
        </label></div>`;
      row.querySelector('span').textContent = label;
      if (deskSale) {
        const phone = row.querySelector('[data-passenger="phone"]');
        phone.pattern = '(?:0|[+]?254)[17][0-9]{8}';
        phone.title = 'Enter a Kenyan mobile number, for example 0712345678.';
        phone.addEventListener('input', () => { phone.value = phone.value.replace(/[^+0-9]/g, ''); });
      }
      connectPassenger(row, seat);
      passengerFields.appendChild(row);
    });

    summary.textContent = (deskSale ? 'You have selected ' + labels.length + (labels.length === 1 ? ' seat · ' : ' seats · ') : 'Selected: ') + labels.join(', ');

    updateTotal();
  }

  dropoffSelect.addEventListener('change', render);

  const lockComment = document.getElementById('lockComment');

  // Locking shares the same seat map and the same `selected` set as booking:
  // click an open seat to select it, for a ticket or to lock it — whichever
  // button is pressed. A seat already locked isn't in this clickable set at
  // all, so it can't be toggled off here; unlocking is a deliberate action
  // restricted to Staff Seats, never an accidental side effect of this page.
  function updateMap() {
    for (const btn of seats) {
      const seat = Number(btn.dataset.seat);
      const state = selected.has(seat) ? 'selected' : 'open';
      btn.classList.toggle('seatbus-selected', state === 'selected');
      btn.classList.toggle('seatbus-open', state === 'open');
      btn.setAttribute('aria-label', btn.textContent.trim() + ' · ' + state);
    }
    if (lockComment) {
      const inputs = document.getElementById('lockSeatInputs');
      inputs.replaceChildren();
      for (const seat of selected) {
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'seat_number[]';
        field.value = seat;
        inputs.appendChild(field);
      }
      lockComment.required = selected.size > 0;
      document.getElementById('lockSeatsBtn').disabled = selected.size === 0;
    }
  }

  seats.forEach(btn => btn.addEventListener('click', () => {
    const seat = Number(btn.dataset.seat);
    if (selected.has(seat)) selected.delete(seat);
    else selected.add(seat);
    updateMap();
    render();
  }));
  updateMap();
  pickup.onchange();
})();

document.getElementById('walkinLuggage').addEventListener('change', function () {
  document.getElementById('walkinLuggageDesc').style.display = this.checked ? 'block' : 'none';
});
document.getElementById('walkinParcel').addEventListener('change', function () {
  document.getElementById('parcel_price').disabled = !this.checked;
  document.getElementById('walkinParcelFields').style.display = this.checked ? 'block' : 'none';
});
document.getElementById('walkinMethod').addEventListener('change', function () {
  document.querySelector('#walkinReferenceField input').required = this.value === 'manual';
  document.getElementById('walkinAmountPaid').disabled = this.value !== 'cash';
  document.getElementById('walkinAmountField').style.display = this.value !== 'cash' ? 'none' : 'block';
  document.getElementById('walkinReferenceField').style.display = this.value === 'manual' ? 'block' : 'none';
});

document.getElementById('walkinReserveBtn').addEventListener('click', function () {
  document.querySelector('#walkinReferenceField input').required = false;
  document.getElementById('walkinAction').value = 'reserve';
});
document.getElementById('walkinPayBtn').addEventListener('click', function () {
  document.querySelector('#walkinReferenceField input').required = document.getElementById('walkinMethod').value === 'manual';
  document.getElementById('walkinAction').value = 'pay';
});

</script>
