<?php /** @var string $q, array $rows, array|null $trip, string $mode, string $date */ ?>
<?php if (!empty($trip)): ?>
  <div class="admin-card" style="margin-bottom:20px;">
    <div class="admin-card-title" style="margin-bottom:6px;">
      Booked Customers — <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?>
    </div>
    <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0;">
      <?= e(date('d M Y', strtotime($trip['travel_date']))) ?> at <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
      &middot; <?= e($trip['office_name'] ?? 'All offices') ?>
      &middot; <a href="/admin/travel-list">Back to Travel List</a>
    </p>
  </div>
<?php else: ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Travel List</div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 14px;">
    Browse bookings by travel date, or look up a specific booking by passenger name, phone number, receipt number, or PNR.
  </p>
  <?php $prevDate = date('Y-m-d', strtotime($date . ' -1 day')); $nextDate = date('Y-m-d', strtotime($date . ' +1 day')); ?>
  <form method="get" action="/admin/travel-list" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-bottom:12px;">
    <div class="field" style="margin:0;">
      <label>Travel date</label>
      <div style="display:flex; gap:6px; align-items:center;">
        <a href="/admin/travel-list?date=<?= e($prevDate) ?>" class="admin-logout" style="width:auto; padding:6px 10px; text-decoration:none;">&lsaquo;</a>
        <input type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit();">
        <a href="/admin/travel-list?date=<?= e($nextDate) ?>" class="admin-logout" style="width:auto; padding:6px 10px; text-decoration:none;">&rsaquo;</a>
      </div>
    </div>
    <?php if ($date !== date('Y-m-d')): ?>
      <a href="/admin/travel-list" class="admin-btn" style="align-self:end; text-decoration:none;">Today</a>
    <?php endif; ?>
  </form>
  <form method="get" action="/admin/travel-list" style="display:flex; gap:10px; flex-wrap:wrap;">
    <div class="field" style="margin:0; flex:1; min-width:220px;">
      <label>Name, phone, receipt or PNR</label>
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="e.g. John Kamau, 0722xxxxxx, BC01, PNRxxxxxxxx">
    </div>
    <button type="submit" class="admin-btn" style="align-self:end;">Search</button>
  </form>
</div>
<?php endif; ?>

<div class="admin-card">
  <?php if (empty($rows) && $mode === 'trip'): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No one has booked this trip yet.</p>
  <?php elseif (empty($rows) && $mode === 'search'): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings found matching "<?= e($q) ?>".</p>
  <?php elseif (empty($rows)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings for <?= e(date('d M Y', strtotime($date))) ?>.</p>
  <?php else: ?>
    <p style="color:var(--admin-text-soft); font-size:0.82rem; margin:0 0 12px;">
      <?php if ($mode === 'trip'): ?>
        <?= count($rows) ?> booked customer(s).
      <?php elseif ($mode === 'search'): ?>
        <?= count($rows) ?> result(s) for "<?= e($q) ?>".
      <?php else: ?>
        <?= count($rows) ?> booking(s) for <?= e(date('d M Y', strtotime($date))) ?>.
      <?php endif; ?>
    </p>
    <div style="overflow-x:auto;">
      <table class="admin-excel-table">
        <thead>
          <tr>
            <th>Passenger</th>
            <th>Phone</th>
            <th>Route</th>
            <th>Office</th>
            <th>Channel</th>
            <th>Travel Date</th>
            <th>Departs</th>
            <th>Seat</th>
            <th>PNR</th>
            <th>Receipt No.</th>
            <th>Pickup</th>
            <th>Amount</th>
            <th>Payment</th>
            <th>Receipt</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e($r['passenger_name']) ?></td>
              <td><?= e($r['phone'] ?: '—') ?></td>
              <td><?= e($r['origin']) ?> &rsaquo; <?= e($r['destination']) ?></td>
              <td><?= e($r['office_name'] ?? '—') ?></td>
              <td>
                <span style="background:<?= $r['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.74rem; font-weight:700; white-space:nowrap;"><?= $r['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span>
                <?php if ($r['channel']==='office'): ?>
                  <div style="margin-top:3px; font-size:0.74rem; color:var(--admin-text-soft); white-space:nowrap;"><?= e($r['booked_by_office_name'] ?? 'Unknown office') ?><?= !empty($r['booked_by_name']) ? ' · '.e($r['booked_by_name']) : '' ?></div>
                <?php endif; ?>
              </td>
              <td><?= e(date('d M Y', strtotime($r['travel_date']))) ?></td>
              <td><?= e(date('H:i', strtotime($r['departure_time']))) ?></td>
              <td><?= e($r['seat_label'] ?: $r['seat_number']) ?></td>
              <td><?= e($r['pnr'] ?: '—') ?></td>
              <td><?= e($r['receipt_number'] ?: '—') ?></td>
              <td><?= e($r['pickup_point'] ?: '—') ?></td>
              <td>KES <?= money($r['amount']) ?></td>
              <td>
                <?php if ($r['payment_status'] === 'failed'): ?>
                  <span style="color:var(--admin-pink); font-weight:700;">Reset</span>
                <?php else: ?>
                  <?= e(ucfirst($r['payment_status'])) ?>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap;">
                <?php if ($r['payment_status'] === 'failed'): ?>
                  <form method="post" action="/admin/bookings/passenger/<?= (int) $r['id'] ?>/undo-reset" style="display:inline;" onsubmit="return confirm('Undo this reset and restore the booking?');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/travel-list') ?>">
                    <button type="submit" class="admin-btn" style="padding:4px 10px; font-size:0.78rem;">Undo Reset</button>
                  </form>
                <?php else: ?>
                  <a href="/admin/receipt/ticket/<?= (int) $r['id'] ?>?reprint=1" target="_blank" class="admin-btn" style="padding:4px 10px; font-size:0.78rem; text-decoration:none;">Print</a>
                  <form method="post" action="/admin/bookings/passenger/<?= (int) $r['id'] ?>/reset" style="display:inline;" onsubmit="return confirm('Reset this booking? The seat frees up again for someone else, but the record stays on file — this does not remove the passenger.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/travel-list') ?>">
                    <button type="submit" class="admin-logout" style="padding:4px 10px; font-size:0.78rem; color:var(--admin-orange); border-color:var(--admin-orange);">Reset Booking</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
