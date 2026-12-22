<?php
/** @var array $ticket, array $passengers, bool $canCancel, bool $canTransfer */
$t = $ticket;
$status = $t['payment_status'] === 'failed' ? 'Inactive' : 'Active';
?>
<div class="admin-card">
  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:18px;">
    <div class="admin-card-title" style="margin:0;">Ticket information - <strong><?= e($t['receipt_number']) ?></strong></div>
  </div>
  <?php if (isset($_GET['prompt_failed'])): ?>
    <p role="alert" class="admin-auth-error" style="margin-bottom:18px;">The M-Pesa prompt could not be sent. Payment is outstanding — collect it below.</p>
  <?php endif; ?>

  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:24px;">
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <?php if ($canTransfer): ?>
        <button type="button" class="admin-logout js-ticket-swap" style="width:auto; padding:8px 18px;">Swap seat</button>
      <?php endif; ?>
      <?php if ($canCancel): ?>
        <form method="post" action="/admin/bookings/passenger/<?= (int) $t['id'] ?>/delete" onsubmit="return confirm('Cancel this ticket seat? This cannot be undone.');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 18px; background:#d33; color:white; border:none;">Cancel</button>
        </form>
      <?php endif; ?>
      <?php if ($t['payment_status'] === 'pending'): ?>
        <form method="post" action="/admin/bookings/passenger/<?= (int) $t['id'] ?>/collect-payment" onsubmit="return confirm('Mark KES <?= money($t['amount']) ?> collected for this seat and text the ticket?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 18px; background:#2f7bd6; color:white; border:none;">Complete payment</button>
        </form>
      <?php endif; ?>
      <?php if ($t['payment_status'] === 'paid'): ?>
        <form method="post" action="/admin/bookings/passenger/<?= (int) $t['id'] ?>/notify" onsubmit="return confirm('Resend the ticket SMS to this passenger?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; padding:8px 18px;">Resend SMS</button>
        </form>
        <a href="/admin/receipt/ticket/<?= (int) $t['id'] ?>?reprint=1" target="_blank" class="admin-logout" style="width:auto; padding:8px 18px; background:#d33; color:white; border:none; text-decoration:none;">🖨 Print</a>
      <?php endif; ?>
    </div>
    <div style="display:flex; align-items:center; gap:10px;">
      <a href="/admin/bookings" class="admin-logout" style="width:auto; padding:8px 18px; background:#7cb305; color:white; border:none; text-decoration:none;">Add a booking</a>
      <button type="button" class="admin-logout js-ticket-edit-pickup" style="width:auto; padding:8px 18px;">Edit Pickup</button>
      <?php if ($t['payment_status'] === 'paid'): ?>
        <strong style="color:#52c41a;">PAID</strong>
      <?php else: ?>
        <strong style="color:#d33;">UNPAID</strong>
      <?php endif; ?>
    </div>
  </div>

  <div class="admin-card-title" style="margin-bottom:12px;">Ticket information</div>
  <div class="admin-row admin-row-2b" style="margin-bottom:24px; font-size:0.9rem;">
    <div>
      <p style="margin:0 0 10px;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Travel date</span> <?= e(date('M j, Y', strtotime($t['travel_date']))) ?></p>
      <p style="margin:0 0 10px;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Pickup point</span> <?= e($t['pickup_point'] ?: $t['origin']) ?></p>
      <p style="margin:0 0 10px;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Drop-off point</span> <?= e($t['dropoff_point'] ?: $t['destination']) ?></p>
      <p style="margin:0;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Reprints</span> <?= (int) $t['reprint_count'] ?></p>
    </div>
    <div>
      <p style="margin:0 0 10px;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Booked on</span> <?= e(date('M j, Y, g:i a', strtotime($t['created_at']))) ?></p>
      <p style="margin:0 0 10px;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Booked by</span> <?= e($t['booked_by_name'] ?: 'Online booking') ?></p>
      <p style="margin:0 0 10px;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Booking channel</span>
        <span style="background:<?= $t['channel']==='online' ? '#2f7bd6' : '#722ed1' ?>; color:white; padding:2px 12px; border-radius:4px; font-size:0.8rem; font-weight:700;"><?= $t['channel']==='online' ? 'ONLINE' : 'OFFICE' ?></span>
      </p>
      <p style="margin:0;"><span style="color:var(--admin-text-soft); display:inline-block; width:120px;">Booking status</span>
        <span style="background:<?= $status==='Active' ? '#52c41a' : '#d33' ?>; color:white; padding:2px 12px; border-radius:4px; font-size:0.8rem;"><?= e($status) ?></span>
      </p>
    </div>
  </div>

  <div class="admin-card-title" style="margin-bottom:12px;">Passenger details</div>
  <div style="overflow-x:auto;">
  <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
    <thead>
      <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">PNR number</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Seat number</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Name</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Phone number</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">ID number</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Open ticket</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Status</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($passengers as $p): ?>
        <tr style="font-size:0.85rem;">
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($p['pnr']) ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($p['seat_label']) ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($p['passenger_name']) ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($p['phone'] ?: '—') ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($p['id_number'] ?: '—') ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
            <span style="background:<?= $p['boarded'] ? '#52c41a' : '#1b2a3c' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.78rem;"><?= $p['boarded'] ? 'Opened' : 'Not Opened' ?></span>
          </td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
            <span style="background:<?= $p['payment_status']==='failed' ? '#d33' : '#52c41a' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.78rem;"><?= $p['payment_status']==='failed' ? 'Inactive' : 'Active' ?></span>
          </td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
            <button type="button" class="admin-logout js-pax-edit-btn" style="width:auto; padding:5px 10px;"
                    data-id="<?= (int) $p['id'] ?>" data-name="<?= e($p['passenger_name']) ?>" data-phone="<?= e($p['phone']) ?>">Edit</button>
            <?php if ($canCancel): ?>
              <form method="post" action="/admin/bookings/passenger/<?= (int) $p['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Cancel this ticket seat?');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:#d33; border-color:#d33;">Cancel ticket seat</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<div class="admin-card" style="margin-top:20px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Receipt sample</div>
  <iframe src="/admin/receipt/ticket/<?= (int) $t['id'] ?>?preview=1" style="width:100%; max-width:380px; height:600px; border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; display:block;" title="Receipt sample"></iframe>
</div>

<div id="paxEditBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:360px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Edit Passenger</div>
    <form method="post" id="paxEditForm">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="/admin/bookings/ticket/<?= (int) $t['id'] ?>">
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

<div id="pickupEditBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:360px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Edit Pickup / Drop-off</div>
    <form method="post" action="/admin/bookings/passenger/<?= (int) $t['id'] ?>/edit-pickup">
      <?= csrf_field() ?>
      <input type="hidden" name="redirect" value="/admin/bookings/ticket/<?= (int) $t['id'] ?>">
      <div class="field" style="margin-bottom:14px;">
        <label>Pickup point</label>
        <input type="text" name="pickup_point" value="<?= e($t['pickup_point'] ?: $t['origin']) ?>">
      </div>
      <div class="field" style="margin-bottom:18px;">
        <label>Drop-off point</label>
        <input type="text" name="dropoff_point" value="<?= e($t['dropoff_point'] ?: $t['destination']) ?>">
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="admin-btn">Save</button>
        <button type="button" class="admin-logout" id="pickupEditCancel" style="width:auto; padding:10px 16px;">Cancel</button>
      </div>
    </form>
  </div>
</div>

<?php if ($canTransfer): ?>
<div id="swapBackdrop" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:360px;">
    <div class="admin-card-title" style="margin-bottom:4px;">Swap seat</div>
    <p style="margin:0 0 14px; color:var(--admin-text-soft); font-size:0.85rem;">Click an empty seat to move <?= e($t['passenger_name']) ?> there.</p>
    <form method="post" action="/admin/bookings/passenger/<?= (int) $t['id'] ?>/transfer" onsubmit="return confirm('Move <?= e($t['passenger_name']) ?> to the seat you clicked?')">
      <?= csrf_field() ?>
      <input type="hidden" name="previous_name" value="<?= e($t['passenger_name']) ?>">
      <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:18px;">
        <?php foreach ($availableSeats as $seatNumber => $seatLabel): ?>
          <button type="submit" name="seat_number" value="<?= (int) $seatNumber ?>" class="admin-btn" style="width:auto; padding:10px 14px;"><?= e($seatLabel) ?></button>
        <?php endforeach; ?>
      </div>
      <button type="button" class="admin-logout" id="swapCancel" style="width:auto; padding:10px 16px;">Cancel</button>
    </form>
  </div>
</div>
<?php endif; ?>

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
  document.getElementById('paxEditCancel').addEventListener('click', () => { backdrop.style.display = 'none'; });

  const pickupBackdrop = document.getElementById('pickupEditBackdrop');
  const pickupBtn = document.querySelector('.js-ticket-edit-pickup');
  if (pickupBtn) pickupBtn.addEventListener('click', () => { pickupBackdrop.style.display = 'flex'; });
  document.getElementById('pickupEditCancel').addEventListener('click', () => { pickupBackdrop.style.display = 'none'; });

  const swapBackdrop = document.getElementById('swapBackdrop');
  const swapBtn = document.querySelector('.js-ticket-swap');
  if (swapBtn) swapBtn.addEventListener('click', () => { swapBackdrop.style.display = 'flex'; });
  const swapCancel = document.getElementById('swapCancel');
  if (swapCancel) swapCancel.addEventListener('click', () => { swapBackdrop.style.display = 'none'; });
})();
</script>
