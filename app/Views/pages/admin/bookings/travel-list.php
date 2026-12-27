<?php
/** @var array $trip, array $passengers, array $layout, array $seatLabels, array $booked, array $reserved, array $locked, string|null $lockedComment, bool $mpesaEnabled, array $stopOffices, array $pickupPoints, array $dropoffPoints, array $pickupPointFares, bool $isOwnOfficeTrip, string|null $myOfficeName, string|null $myOfficeLocation */
$reserved = $reserved ?? [];
$locked = $locked ?? [];
$undoableResets = $undoableResets ?? [];
$pickupPoints = $pickupPoints ?? [];
$dropoffPoints = $dropoffPoints ?? [];
$pickupPointFares = $pickupPointFares ?? [];
$isOwnOfficeTrip = $isOwnOfficeTrip ?? false;
$myOfficeName = $myOfficeName ?? null;
$stopOffices = $stopOffices ?? [];
$canMarkDeparted = ($_SESSION['admin_role'] ?? null) === 'superadmin'
    || in_array('mark_departed', $_SESSION['admin_permissions'] ?? [], true);
// Ending a trip (check-out at departure, check-in on return) is Admin/Superadmin
// only — not Manager, Frontdesk or Conductor, even with mark_departed ticked.
$canEndTrip = in_array($_SESSION['admin_account_type'] ?? '', ['admin', 'superadmin'], true);
$isFrontdeskUser = ($_SESSION['admin_account_type'] ?? '') === 'frontdesk';
$canApproveCancelRequests = in_array($_SESSION['admin_account_type'] ?? '', ['manager', 'admin', 'superadmin'], true);
$pendingCancelRequests = $pendingCancelRequests ?? [];
$pendingCancelCount = 0;
foreach ($pendingCancelRequests as $reqs) {
    foreach ($reqs as $r) {
        if ($r['status'] === 'pending') $pendingCancelCount++;
    }
}
$isPast = $isPast ?? false;
?>
<?php if (isset($_GET['transferred'])): ?>
  <p role="status">Seat changed.</p>
<?php endif; ?>
<?= component('booking/trip-header', compact('trip','canEndTrip')) ?>
<?php if ($pendingCancelCount > 0): ?>
  <div class="admin-card" style="margin-bottom:20px; border-color:var(--admin-orange); background:rgba(242,151,51,0.08);">
    <strong style="color:var(--admin-orange);">⚠ <?= (int) $pendingCancelCount ?> pending cancel request<?= $pendingCancelCount === 1 ? '' : 's' ?></strong>
    <span style="color:var(--admin-text-soft); font-size:0.85rem;">on this trip — see the passenger row(s) marked below.</span>
  </div>
<?php endif; ?>
<?php require __DIR__.'/../../../components/booking/walkin.php'; ?>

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

<?php if ($undoableResets): ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin:0 0 10px;">Recently reset bookings</div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 14px;">
    These seats were reset on this trip and can still be undone, unless someone else has since booked that seat.
  </p>
  <?php foreach ($undoableResets as $r): $backup = $r['reset_backup'] !== null ? json_decode($r['reset_backup'], true) : null; ?>
    <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 0; border-bottom:1px solid var(--admin-border); flex-wrap:wrap;">
      <div style="font-size:0.86rem;">
        <strong><?= e($r['seat_label'] ?? (string) $r['seat_number']) ?></strong> · <?= e($r['passenger_name']) ?>
        <span style="color:var(--admin-text-soft);"><?= e($r['phone'] ?: '—') ?></span>
        <span style="color:var(--admin-text-soft);"> · will restore to paid, KES <?= number_format((float) ($backup['amount_paid'] ?? $r['amount']), 2) ?></span>
      </div>
      <form method="post" action="/admin/bookings/passenger/<?= (int) $r['id'] ?>/undo-reset" onsubmit="return confirm('Undo this reset and restore the booking?');">
        <?= csrf_field() ?>
        <button type="submit" class="admin-btn" style="width:auto; padding:6px 14px; font-size:0.82rem;">Undo Reset</button>
      </form>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($isPast): ?>
  <?= component('shared/past-bookings-table', ['trip' => $trip, 'passengers' => $passengers]) ?>
<?php else: ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin:0 0 16px;">Travel List (<?= count($passengers) ?>)</div>

  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No passengers booked yet.</p>
  <?php else: ?>
    <div style="display:flex; gap:8px; align-items:center; margin-bottom:12px; flex-wrap:wrap;">
      <label for="seatSearchInput" style="font-size:0.85rem; color:var(--admin-text-soft);">Check a seat</label>
      <input type="text" id="seatSearchInput" placeholder="e.g. 16A or 31" style="padding:7px 10px; border:1px solid var(--admin-border); border-radius:6px; font-size:0.85rem; width:140px;">
      <span id="seatSearchResult" style="font-size:0.84rem;"></span>
    </div>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse:collapse; white-space:nowrap;" id="travelListTable">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Seat</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Name</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Phone</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Parcel</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Channel</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Payment</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Boarded</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Requests</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($passengers as $p): ?>
          <tr style="font-size:0.85rem;" data-seat-number="<?= (int) $p['seat_number'] ?>" data-seat-label="<?= e(strtoupper((string) ($p['seat_label'] ?? ''))) ?>">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); font-weight:700;"><?= e($p['seat_label'] ?? $p['seat_number']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);" id="pax-name-<?= (int) $p['id'] ?>">
              <?= e($p['passenger_name']) ?>
              <?php $paxRequests = $pendingCancelRequests[$p['id']] ?? []; ?>
              <?php if (array_filter($paxRequests, fn($r) => $r['status'] === 'pending')): ?>
                <div style="margin-top:4px; font-size:0.74rem; color:var(--admin-orange); font-weight:700;">⚠ Cancel request pending</div>
              <?php endif; ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);" id="pax-phone-<?= (int) $p['id'] ?>"><?= e($p['phone'] ?: '—') ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
              <?php if ($p['has_parcel']): ?>
                <?= e($p['parcel_description'] ?: 'Yes') ?><?= $p['parcel_weight_kg'] ? ' (' . $p['parcel_weight_kg'] . 'kg)' : '' ?>
                <?= $p['parcel_price'] ? '<br><span style="color:var(--admin-text-soft);">KES ' . money($p['parcel_price']) . '</span>' : '' ?>
              <?php else: ?>
                <span style="color:var(--admin-text-soft);">—</span>
              <?php endif; ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
              <span style="background:<?= $p['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.76rem; font-weight:700; white-space:nowrap;"><?= $p['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span>
              <?php if ($p['channel']==='office'): ?>
                <div style="margin-top:4px; font-size:0.76rem; color:var(--admin-text-soft);"><?= e($p['booked_by_office_name'] ?? 'Unknown office') ?><?= !empty($p['booked_by_name']) ? ' · '.e($p['booked_by_name']) : '' ?></div>
              <?php endif; ?>
            </td>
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
              <?php if (!empty($p['absent_reason'])): ?>
                <div style="margin-top:4px; font-size:0.76rem; color:var(--admin-pink); font-weight:600;">Not on bus: <?= e($p['absent_reason']) ?></div>
              <?php endif; ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); font-size:0.78rem;">
              <?php if (!$paxRequests): ?>
                <span style="color:var(--admin-text-soft);">—</span>
              <?php else: ?>
                <?php foreach ($paxRequests as $r): ?>
                  <div style="margin-bottom:6px;">
                    <span style="font-weight:700; color:<?= $r['status']==='pending' ? 'var(--admin-orange)' : ($r['status']==='approved' ? 'var(--admin-pink)' : 'var(--admin-text-soft)') ?>;">
                      <?= ucfirst($r['status']) ?>
                    </span>
                    <?php if (!empty($r['reason'])): ?><div style="color:var(--admin-text-soft);"><?= e($r['reason']) ?></div><?php endif; ?>
                    <?php if ($r['status'] === 'pending' && $canApproveCancelRequests): ?>
                      <div style="display:flex; gap:6px; margin-top:4px;">
                        <form method="post" action="/admin/cancel-requests/<?= (int) $r['id'] ?>/approve" onsubmit="return confirm('Approve this cancel request and free seat <?= e($p['seat_label'] ?: $p['seat_number']) ?>?');">
                          <?= csrf_field() ?>
                          <button type="submit" class="admin-logout" style="width:auto; padding:3px 8px; font-size:0.72rem; color:var(--admin-green); border-color:var(--admin-green);">Approve</button>
                        </form>
                        <form method="post" action="/admin/cancel-requests/<?= (int) $r['id'] ?>/reject" onsubmit="return confirm('Reject this cancel request?');">
                          <?= csrf_field() ?>
                          <button type="submit" class="admin-logout" style="width:auto; padding:3px 8px; font-size:0.72rem; color:var(--admin-pink); border-color:var(--admin-pink);">Reject</button>
                        </form>
                      </div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right;">
              <?php if (\App\Services\SeatTransfer::allowed($_SESSION, $trip, $p)): ?>
                <a href="/admin/extra-sales?ticket=<?= rawurlencode($p['receipt_number']) ?>">Upgrade or add luggage</a>
                <details style="margin:6px 0">
                  <summary style="cursor:pointer">Swap seat</summary>
                  <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/transfer"
                        style="display:grid;gap:8px;text-align:left;padding:10px"
                        onsubmit="return confirm('Move <?= e($p['passenger_name']) ?> to the seat you clicked?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="previous_name" value="<?= e($p['passenger_name']) ?>">
                    <p style="margin:0;color:var(--admin-text-soft);font-size:0.85rem;">Click an empty seat:</p>
                    <div style="display:flex;flex-wrap:wrap;gap:6px;">
                      <?php foreach (array_filter($layout['seats'], fn($seat) => empty($seat['staff'])) as $seat): ?>
                        <?php if (!in_array($seat['number'], $booked, true)): ?>
                          <button type="submit" name="seat_number" value="<?= (int) $seat['number'] ?>" class="admin-btn" style="width:auto;padding:8px 12px;"><?= e($seatLabels[$seat['number']] ?? (string) $seat['number']) ?></button>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </div>
                  </form>
                </details>
              <?php endif; ?>
              <button type="button" class="admin-logout js-pax-edit-btn" style="width:auto; padding:5px 10px;"
                      data-id="<?= (int) $p['id'] ?>" data-name="<?= e($p['passenger_name']) ?>" data-phone="<?= e($p['phone']) ?>">Edit</button>
              <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/notify" style="display:inline;">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px;">Notify</button>
              </form>
              <?php if ($isFrontdeskUser): ?>
                <?php $alreadyTwice = count($paxRequests) >= 2; ?>
                <?php $hasPending = array_filter($paxRequests, fn($r) => $r['status'] === 'pending'); ?>
                <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/cancel-request" class="js-cancel-request-form" data-passenger="<?= e($p['passenger_name']) ?>" data-seat="<?= e($p['seat_label'] ?: $p['seat_number']) ?>" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="reason" class="js-cancel-reason-input">
                  <button type="submit" class="admin-logout js-cancel-request-btn" style="width:auto; padding:5px 10px; color:var(--admin-orange); border-color:var(--admin-orange);"
                          <?= ($alreadyTwice || $hasPending) ? 'disabled title="Already requested"' : '' ?>>Request Cancel</button>
                </form>
              <?php else: ?>
                <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/reset" class="js-reset-form" data-passenger="<?= e($p['passenger_name']) ?>" data-seat="<?= e($p['seat_label'] ?: $p['seat_number']) ?>" style="display:inline;">
                  <?= csrf_field() ?>
                  <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-orange); border-color:var(--admin-orange);">Reset Booking</button>
                </form>
              <?php endif; ?>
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
    <script>
    (function () {
      var input = document.getElementById('seatSearchInput');
      var result = document.getElementById('seatSearchResult');
      var rows = document.querySelectorAll('#travelListTable tbody tr[data-seat-number]');
      input.addEventListener('input', function () {
        var q = input.value.trim().toUpperCase();
        var match = null;
        rows.forEach(function (row) {
          row.style.outline = '';
          row.style.background = '';
        });
        if (q === '') { result.textContent = ''; return; }
        rows.forEach(function (row) {
          if (row.dataset.seatLabel === q || row.dataset.seatNumber === q) match = row;
        });
        if (match) {
          match.style.outline = '2px solid #2f7bd6';
          match.style.background = 'rgba(47,123,214,0.08)';
          match.scrollIntoView({ behavior: 'smooth', block: 'center' });
          var name = match.querySelector('td:nth-child(2)').textContent.trim();
          result.style.color = 'var(--admin-green)';
          result.textContent = 'Found: ' + name;
        } else {
          result.style.color = 'var(--admin-pink)';
          result.textContent = 'No booking found for that seat.';
        }
      });
    })();
    </script>
  <?php endif; ?>
</div>
<?php endif; ?>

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
        <input type="tel" data-local-mobile name="phone" id="paxEditPhone">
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

<?= component('shared/trip-summary', ['summary' => $tripSummary]) ?>
<?= component('booking/reset-confirm') ?>
<?= component('booking/cancel-request-confirm') ?>
