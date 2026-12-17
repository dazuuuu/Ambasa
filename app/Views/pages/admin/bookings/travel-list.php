<?php
/** @var array $trip, array $passengers, array $layout, array $seatLabels, array $booked, array $reserved, array $locked, string|null $lockedComment, bool $mpesaEnabled, array $stopOffices, array $pickupPoints, array $dropoffPoints, array $pickupPointFares, bool $isOwnOfficeTrip, string|null $myOfficeName, string|null $myOfficeLocation */
$reserved = $reserved ?? [];
$locked = $locked ?? [];
$pickupPoints = $pickupPoints ?? [];
$dropoffPoints = $dropoffPoints ?? [];
$pickupPointFares = $pickupPointFares ?? [];
$isOwnOfficeTrip = $isOwnOfficeTrip ?? false;
$myOfficeName = $myOfficeName ?? null;
$allSeatNumbers = array_column($layout['seats'], 'number');
$freeSeats = array_diff($allSeatNumbers, $booked, $reserved, $locked);
$stopOffices = $stopOffices ?? [];
$canMarkDeparted = ($_SESSION['admin_role'] ?? null) === 'superadmin'
    || in_array('mark_departed', $_SESSION['admin_permissions'] ?? [], true);
// Ending a trip (check-out at departure, check-in on return) is Admin/Superadmin
// only — not Manager, Frontdesk or Conductor, even with mark_departed ticked.
$canEndTrip = in_array($_SESSION['admin_account_type'] ?? '', ['admin', 'superadmin'], true);
?>
<?php if (isset($_GET['transferred'])): ?>
  <p role="status">Seat transferred. Use Notify to send a trip reminder to the new passenger.</p>
<?php endif; ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title">Trip</div>
      <h2 style="font-size:1.1rem; margin:4px 0 10px; text-transform:none;">
        <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?> &middot; <?= e($trip['bus_name']) ?>
      </h2>
      <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:0;">
        <?= e(date('l, j F Y', strtotime($trip['travel_date']))) ?> &middot;
        Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?> &middot;
        <?= count($booked) ?>/<?= (int) $trip['total_seats'] ?> seats booked (<?= count($reserved) ?> reserved, unpaid) &middot;
        Fare KES <?= money($trip['price']) ?>
        <?php if ($trip['status'] === 'departed'): ?> &middot; <span style="color:var(--admin-blue, #2563eb); font-weight:700;">Departed <?= $trip['actual_departure_at'] ? e(date('H:i', strtotime($trip['actual_departure_at']))) : '' ?></span>
        <?php elseif ($trip['status'] === 'arrived'): ?> &middot; <span style="color:var(--admin-green); font-weight:700;">Arrived</span><?php endif; ?>
      </p>
    </div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>/manifest.xlsx" class="admin-btn" style="padding:8px 14px; text-decoration:none;">Travel Manifest (Excel)</a>
      <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>/parcel-manifest.xlsx" class="admin-logout" style="width:auto; padding:8px 14px; text-decoration:none;">Parcel Manifest (Excel)</a>
      <?php if ($trip['status'] === 'scheduled' && $canEndTrip): ?>
        <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/departed" onsubmit="return confirm('Check out this bus from <?= e($trip['origin']) ?> now? Every stop and the final office will be notified.');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 14px; color:#2563eb; border-color:#2563eb;">Check Out (Departed)</button>
        </form>
      <?php endif; ?>
      <?php if ($trip['status'] !== 'arrived' && $canEndTrip): ?>
        <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/arrived" onsubmit="return confirm('Check in this bus and end the trip — notify every parcel it carried, sender told it arrived safely, recipient told to come collect it?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 14px; color:var(--admin-green); border-color:var(--admin-green);">Check In (Arrived) — End Trip</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div style="overflow-x:auto; padding-top:10px;">
    <?= component('shared/seat-bus', [
        'layout' => $layout,
        'booked' => $booked,
        'reserved' => $reserved,
        'locked' => $locked,
        'selected' => [],
        'interactive' => false,
        'legend' => 'bottom',
    ]) ?>
  </div>
  <?php if ($locked && $lockedComment): ?>
    <p style="margin:10px 0 0; font-size:0.84rem; color:var(--admin-pink);"><strong>Locked seats note:</strong> <?= e($lockedComment) ?></p>
  <?php endif; ?>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Lock Seats</div>
  <h3 style="font-size:1rem; margin:4px 0 14px; text-transform:none;">Block open seats from sale on this trip (mechanical fault, VIP hold, etc.) — untick a seat to unlock it again.</h3>

  <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/lock-seats" id="lockSeatForm">
    <?= csrf_field() ?>
    <div id="lockSeatInputs"></div>
    <div style="overflow-x:auto;" id="lockSeatPicker">
      <?= component('shared/seat-bus', [
          'layout' => $layout,
          'booked' => $booked,
          'reserved' => $reserved,
          'selected' => $locked,
          'interactive' => true,
          'legend' => 'bottom',
      ]) ?>
    </div>
    <div class="field" style="margin:14px 0;">
      <label>Seat lock comment</label>
      <input type="text" name="comment" value="<?= e($lockedComment ?? '') ?>" placeholder="e.g. Seat 5A — broken reclining mechanism">
    </div>
    <button type="submit" class="admin-logout" style="width:auto; padding:10px 16px; color:var(--admin-pink); border-color:var(--admin-pink);">Save Locked Seats</button>
  </form>
</div>

<script>
(function () {
  const seats = document.querySelectorAll('#lockSeatPicker .js-seatbus-seat:not([disabled])');
  const inputsBox = document.getElementById('lockSeatInputs');
  function render() {
    inputsBox.innerHTML = '';
    document.querySelectorAll('#lockSeatPicker .seatbus-selected').forEach((btn) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'seat_number[]';
      input.value = btn.dataset.seat;
      inputsBox.appendChild(input);
    });
  }
  seats.forEach((btn) => {
    btn.addEventListener('click', () => {
      btn.classList.toggle('seatbus-selected');
      btn.classList.toggle('seatbus-open');
      render();
    });
  });
  render();
})();
</script>

<?php if ($stopOffices): ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Stops along the way</div>
  <?php if (!$canMarkDeparted): ?>
    <p style="color:var(--admin-text-soft); font-size:0.86rem; margin:4px 0 0;">
      Your account doesn't have the "Mark bus departed" right — ask a Manager, Admin, or the Superadmin to
      record arrivals/departures for this trip, or ask the Superadmin to grant you that right.
    </p>
  <?php else: ?>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:4px 0 14px;">
    Tick arrived/departed as the bus physically reaches each office. Marking a stop arrived also lets you bulk-release
    any parcels waiting for pickup there — each recipient gets an SMS to come collect theirs.
  </p>
  <?php foreach ($stopOffices as $stop): ?>
    <?php $ev = $stop['events'] ?? null; ?>
    <div style="border:1px solid var(--admin-border); border-radius:10px; padding:12px 14px; margin-bottom:10px;">
      <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
        <div>
          <strong><?= e($stop['name']) ?></strong>
          <?php if (!empty($ev['arrived_at'])): ?>
            &middot; <span style="color:var(--admin-green);">Arrived <?= e(date('H:i', strtotime($ev['arrived_at']))) ?></span>
          <?php endif; ?>
          <?php if (!empty($ev['departed_at'])): ?>
            &middot; <span style="color:#2563eb;">Departed <?= e(date('H:i', strtotime($ev['departed_at']))) ?></span>
          <?php endif; ?>
        </div>
        <div style="display:flex; gap:8px;">
          <?php if (empty($ev['arrived_at'])): ?>
            <button type="button" class="admin-btn" style="padding:6px 12px;" onclick="document.getElementById('stopArrivedForm<?= (int) $stop['id'] ?>').style.display='block'; this.style.display='none';">Mark Arrived</button>
          <?php elseif (empty($ev['departed_at'])): ?>
            <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/stop/<?= (int) $stop['id'] ?>/departed" onsubmit="return confirm('Mark the bus departed from <?= e($stop['name']) ?>?');">
              <?= csrf_field() ?>
              <button type="submit" class="admin-logout" style="width:auto; padding:6px 12px; color:#2563eb; border-color:#2563eb;">Mark Departed</button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <?php if (empty($ev['arrived_at'])): ?>
      <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/stop/<?= (int) $stop['id'] ?>/arrived" id="stopArrivedForm<?= (int) $stop['id'] ?>" style="display:none; margin-top:10px;" onsubmit="return confirm('Mark the bus arrived at <?= e($stop['name']) ?> and release any ticked parcels to their owners?');">
        <?= csrf_field() ?>
        <?php if ($stop['pendingParcels']): ?>
          <p style="font-size:0.82rem; color:var(--admin-text-soft); margin:0 0 6px;">Parcels waiting for this stop — tick to release and SMS the recipient:</p>
          <?php foreach ($stop['pendingParcels'] as $pcl): ?>
            <label style="display:block; font-size:0.86rem; margin-bottom:4px;">
              <input type="checkbox" name="parcel_ids[]" value="<?= (int) $pcl['id'] ?>" checked>
              <?= e($pcl['parcel_code']) ?> — <?= e($pcl['item_name']) ?> for <?= e($pcl['recipient_name']) ?> (<?= e($pcl['recipient_phone']) ?>)
            </label>
          <?php endforeach; ?>
        <?php else: ?>
          <p style="font-size:0.82rem; color:var(--admin-text-soft); margin:0 0 6px;">No parcels waiting here on this run.</p>
        <?php endif; ?>
        <button type="submit" class="admin-btn" style="padding:6px 12px;">Confirm Arrived<?= $stop['pendingParcels'] ? ' &amp; Release Ticked Parcels' : '' ?></button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($_GET['ticket'])): ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">Ticket issued — receipt</div>
    <div style="display:flex; gap:8px;">
      <button type="button" class="admin-btn" id="ticketPrintBtn">Print</button>
      <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>" class="admin-logout" style="width:auto; padding:8px 14px; text-decoration:none;">Close</a>
    </div>
  </div>
  <p style="color:var(--admin-text-soft); font-size:0.82rem; margin:0 0 10px;">
    Each passenger's "Download PDF" link below is the same receipt their SMS points to — print it now, or hand them
    the printed copy from your office printer via your browser's print dialog.
  </p>
  <iframe id="ticketReceiptFrame" src="/book/receipts/<?= e($_GET['ticket']) ?>" style="width:100%; min-height:520px; border:1px solid var(--admin-border); border-radius:10px; background:#fff;"></iframe>
</div>
<script>
document.getElementById('ticketPrintBtn').addEventListener('click', function () {
  const frame = document.getElementById('ticketReceiptFrame');
  frame.contentWindow.focus();
  frame.contentWindow.print();
});
</script>
<?php endif; ?>

<div class="admin-card" style="margin-bottom:20px;">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">Travel List (<?= count($passengers) ?>)</div>
    <form method="post" action="/admin/bookings/trip/<?= (int) $trip['id'] ?>/notify-all" onsubmit="return confirm('Notify every passenger with a phone number on this trip?');">
      <?= csrf_field() ?>
      <button type="submit" class="admin-btn">Notify All</button>
    </form>
  </div>

  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No passengers booked yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Seat</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Name</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Phone</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Parcel</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Channel</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Payment</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Boarded</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($passengers as $p): ?>
          <tr style="font-size:0.85rem;">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); font-weight:700;"><?= e($p['seat_label'] ?? $p['seat_number']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);" id="pax-name-<?= (int) $p['id'] ?>"><?= e($p['passenger_name']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);" id="pax-phone-<?= (int) $p['id'] ?>"><?= e($p['phone'] ?: '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
              <?php if ($p['has_parcel']): ?>
                <?= e($p['parcel_description'] ?: 'Yes') ?><?= $p['parcel_weight_kg'] ? ' (' . $p['parcel_weight_kg'] . 'kg)' : '' ?>
                <?= $p['parcel_price'] ? '<br><span style="color:var(--admin-text-soft);">KES ' . money($p['parcel_price']) . '</span>' : '' ?>
              <?php else: ?>
                <span style="color:var(--admin-text-soft);">—</span>
              <?php endif; ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-transform:capitalize;"><?= e($p['channel']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
              <?php if ($p['payment_status'] === 'paid'): ?>
                <span style="color:var(--admin-green); font-weight:700;">Paid</span>
              <?php elseif ($p['payment_status'] === 'failed'): ?>
                <span style="color:var(--admin-pink); font-weight:700;">Failed</span>
              <?php else: ?>
                <span style="color:var(--admin-text-soft); font-weight:700;">Reserved</span>
                <?php if ((float) $p['amount_paid'] > 0): ?>
                  <br><span style="color:var(--admin-text-soft); font-size:0.76rem;">Balance KES <?= money($p['amount'] - $p['amount_paid']) ?></span>
                <?php endif; ?>
                <br>
                <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/collect-payment" style="display:inline; margin-top:4px;" onsubmit="return confirm('Mark KES <?= money($p['amount']) ?> collected for this seat and text the ticket?');">
                  <?= csrf_field() ?>
                  <button type="submit" class="admin-btn" style="padding:4px 10px; font-size:0.76rem;">Collect Payment</button>
                </form>
              <?php endif; ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
              <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/board">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; <?= $p['boarded'] ? 'color:var(--admin-green); border-color:var(--admin-green);' : '' ?>">
                  <?= $p['boarded'] ? 'Boarded' : 'Mark boarded' ?>
                </button>
              </form>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right;">
              <?php if (\App\Services\SeatTransfer::allowed($_SESSION, $trip, $p)): ?>
                <a href="/admin/extra-sales?ticket=<?= rawurlencode($p['receipt_number']) ?>">Upgrade or add luggage</a>
                <details style="margin:6px 0">
                  <summary style="cursor:pointer">Transfer seat</summary>
                  <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/transfer"
                        style="display:grid;gap:8px;text-align:left;padding:10px"
                        onsubmit="return confirm('Transfer this paid seat to the new passenger at no extra charge?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="previous_name" value="<?= e($p['passenger_name']) ?>">
                    <label>New passenger name <input name="passenger_name" maxlength="150" required></label>
                    <label>New phone <input type="tel" name="phone" maxlength="20" required></label>
                    <button class="admin-btn">Confirm transfer</button>
                  </form>
                </details>
              <?php endif; ?>
              <button type="button" class="admin-logout js-pax-edit-btn" style="width:auto; padding:5px 10px;"
                      data-id="<?= (int) $p['id'] ?>" data-name="<?= e($p['passenger_name']) ?>" data-phone="<?= e($p['phone']) ?>">Edit</button>
              <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/notify" style="display:inline;">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px;">Notify</button>
              </form>
              <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/reset" style="display:inline;" onsubmit="return confirm('Reset this booking? The seat frees up again for someone else, but the record stays on file — this does not remove the passenger.');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-orange); border-color:var(--admin-orange);">Reset Booking</button>
              </form>
              <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Remove this passenger?');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-pink); border-color:var(--admin-pink);">Remove</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__.'/../../../components/booking/walkin.php'; ?>
<div id="paxEditBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:360px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Edit Passenger</div>
    <form method="post" id="paxEditForm">
      <?= csrf_field() ?>
      <div class="field" style="margin-bottom:14px;">
        <label>Name</label>
        <input type="text" name="passenger_name" id="paxEditName" required>
      </div>
      <div class="field" style="margin-bottom:18px;">
        <label>Phone</label>
        <input type="tel" name="phone" id="paxEditPhone">
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="admin-btn">Save</button>
        <button type="button" class="admin-logout" id="paxEditCancel" style="width:auto; padding:10px 16px;">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const backdrop = document.getElementById('paxEditBackdrop');
  const form = document.getElementById('paxEditForm');
  const nameInput = document.getElementById('paxEditName');
  const phoneInput = document.getElementById('paxEditPhone');

  document.querySelectorAll('.js-pax-edit-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      form.action = '/admin/bookings/passenger/' + btn.dataset.id + '/update';
      nameInput.value = btn.dataset.name;
      phoneInput.value = btn.dataset.phone;
      backdrop.style.display = 'flex';
    });
  });

  document.getElementById('paxEditCancel').addEventListener('click', () => {
    backdrop.style.display = 'none';
  });
})();
</script>
