<?php
/** @var string $q, array $rows, array|null $trip, string $mode, string $from, string $to
 * @var string|null $backUrl, string|null $backLabel, bool $showCsv
 */
$backUrl ??= '/admin/travel-list';
$backLabel ??= 'Back to Travel List';
$showCsv ??= true;
// Frontdesk sees every office's passengers here, not just its own — resetting
// or undoing someone else's booking stays an admin-only action, so those
// controls are left out instead of rendering a button that would just 403.
$readOnlyActions ??= false;
$showAmt ??= true;
$isPassengerManifest ??= false;
$routes ??= [];
$merged ??= false;
$buses ??= [];
$driverStaff ??= [];
$crewStaff ??= [];
?>
<?php if ($isPassengerManifest && !empty($trip)): ?>
  <div class="admin-card" style="margin-bottom:20px;">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px;">
      <div>
        <div class="admin-card-title" style="margin-bottom:2px;">Passenger manifest</div>
        <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0;">Use the filters below to get the passenger manifest for different trips.</p>
      </div>
      <div style="white-space:nowrap;">
        <a href="?amt=1<?= $merged ? '&merge=1' : '' ?>" class="admin-logout" style="width:auto; padding:7px 14px; background:#2c3e50; color:#fff; border-color:#2c3e50; text-decoration:none; <?= $showAmt ? 'font-weight:700;' : '' ?>">&#128424; Manifest with amt</a>
        <button type="button" class="admin-logout" style="width:auto; padding:7px 14px; background:#52c41a; color:#fff; border-color:#52c41a;" onclick="document.getElementById('assignManifestModal').style.display='flex';">Driver's Manifest</button>
        <a href="/admin/reports/manifest/compare?a_from=<?= e($trip['travel_date']) ?>&a_to=<?= e($trip['travel_date']) ?>&b_from=<?= e($trip['travel_date']) ?>&b_to=<?= e($trip['travel_date']) ?>" class="admin-logout" style="width:auto; padding:7px 14px; background:#2f7bd6; color:#fff; border-color:#2f7bd6; text-decoration:none;">Merge Manifest</a>
      </div>
    </div>

    <form method="get" action="/admin/reports/manifest/find" class="admin-row" style="margin-top:16px; display:flex; gap:14px; flex-wrap:wrap; align-items:end;">
      <input type="hidden" name="amt" value="<?= $showAmt ? '1' : '0' ?>">
      <div class="field" style="margin:0;">
        <label>Date</label>
        <input type="date" name="date" value="<?= e($trip['travel_date']) ?>">
      </div>
      <div class="field" style="margin:0; min-width:180px;">
        <label>Trip</label>
        <select name="route_id">
          <?php foreach ($routes as $r): ?>
            <option value="<?= (int) $r['id'] ?>" <?= (int) $r['id'] === (int) $trip['route_id'] ? 'selected' : '' ?>><?= e(mb_strtoupper($r['origin'])) ?>-<?= e(mb_strtoupper($r['destination'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin:0; min-width:160px;">
        <label>Schedule</label>
        <select>
          <option selected><?= e(date('H:i:s', strtotime($trip['departure_time']))) ?> - 06:00:00</option>
        </select>
      </div>
      <div class="field" style="margin:0; min-width:180px;">
        <label>currency</label>
        <div style="border:1px solid var(--admin-border,#2a2d3d); border-radius:4px; padding:8px 10px; font-size:0.82rem; display:flex; align-items:center; gap:6px; background:#fff;">
          <span style="background:#eee; border-radius:3px; padding:2px 8px;">&times; Kenyan Shilling</span>
        </div>
      </div>
      <div class="field" style="margin:0;">
        <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px; background:#7cb305; border-color:#7cb305;">Search</button>
      </div>
    </form>
  </div>

  <div class="admin-card" style="margin-bottom:20px;">
    <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0;">
      <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?> &middot;
      <?= e(date('d M Y', strtotime($trip['travel_date']))) ?> at <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
      &middot; <?= e($trip['office_name'] ?? 'All offices') ?>
      <?php if ($merged): ?>&middot; <strong>Merged manifest</strong><?php endif; ?>
      &middot; <a href="<?= e($backUrl) ?>"><?= e($backLabel) ?></a>
      <?php if (!$merged): ?>
        &middot; <a href="/admin/travel-list/trip.xlsx?trip_id=<?= (int) $trip['id'] ?>" style="color:var(--admin-pink,#d33); font-weight:700;">Download Excel</a>
        &middot; <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>/manifest.xlsx" style="color:var(--admin-pink,#d33); font-weight:700;">Boarding Sheet (Present/Absent)</a>
      <?php endif; ?>
    </p>
  </div>

  <?php
    $assignedBus = null;
    foreach ($buses as $b) { if ((int) $b['id'] === (int) ($trip['bus_id'] ?? 0)) { $assignedBus = $b; break; } }
    $assignedDriver = null;
    foreach ($driverStaff as $d) { if ((int) $d['id'] === (int) ($trip['driver_staff_id'] ?? 0)) { $assignedDriver = $d; break; } }
    $assignedConductor = null;
    foreach ($crewStaff as $c) { if ((int) $c['id'] === (int) ($trip['conductor_staff_id'] ?? 0)) { $assignedConductor = $c; break; } }
    $manifestReturn = $_SERVER['REQUEST_URI'] ?? ('/admin/reports/manifest/' . (int) $trip['id']);
  ?>
  <div id="assignManifestModal" style="display:none; position:fixed; inset:0; background:rgba(15,20,30,0.55); z-index:1000; align-items:center; justify-content:center; padding:16px;">
    <div style="background:#fff; border-radius:12px; box-shadow:0 20px 50px rgba(0,0,0,0.25); width:100%; max-width:420px; overflow:hidden;">
      <div style="padding:18px 22px; border-bottom:1px solid var(--admin-border,#eceff3); display:flex; align-items:center; justify-content:space-between;">
        <div style="font-weight:700; font-size:1.05rem;">Assign Fleet · Driver · Conductor</div>
        <button type="button" onclick="document.getElementById('assignManifestModal').style.display='none';" style="background:none; border:none; font-size:1.3rem; line-height:1; cursor:pointer; color:var(--admin-text-soft,#888);">&times;</button>
      </div>

      <div style="padding:18px 22px 4px;">
        <div style="font-size:0.78rem; color:var(--admin-text-soft); text-transform:uppercase; letter-spacing:.04em; margin-bottom:8px;">Currently assigned</div>
        <div style="display:flex; flex-direction:column; gap:4px; font-size:0.86rem; margin-bottom:16px; padding:10px 12px; border-radius:8px; background:var(--admin-panel-alt,#f6f7fb);">
          <div>Fleet: <strong><?= $assignedBus ? e($assignedBus['name'] . ' (' . $assignedBus['plate_number'] . ')') : 'Not assigned' ?></strong></div>
          <div>Driver: <strong><?= $assignedDriver ? e(trim($assignedDriver['first_name'] . ' ' . ($assignedDriver['last_name'] ?? ''))) : 'Not assigned' ?></strong></div>
          <div>Conductor: <strong><?= $assignedConductor ? e(trim($assignedConductor['first_name'] . ' ' . ($assignedConductor['last_name'] ?? ''))) : 'Not assigned' ?></strong></div>
        </div>
      </div>

      <form method="post" action="/admin/manifest/trip/<?= (int) $trip['id'] ?>/assign" style="padding:0 22px 20px;">
        <?= csrf_field() ?>
        <input type="hidden" name="return" value="<?= e($manifestReturn) ?>">
        <p style="font-size:0.78rem; color:var(--admin-text-soft); margin:0 0 12px;">Leave any field on "— Leave as is —" to assign only the others, e.g. a conductor alone.</p>

        <div class="field" style="margin-bottom:12px;">
          <label>Fleet</label>
          <select name="bus_id">
            <option value="">— Leave as is —</option>
            <?php foreach ($buses as $b): ?>
              <option value="<?= (int) $b['id'] ?>" <?= (int) ($trip['bus_id'] ?? 0) === (int) $b['id'] ? 'selected' : '' ?>><?= e($b['name']) ?> (<?= e($b['plate_number']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field" style="margin-bottom:12px;">
          <label>Driver</label>
          <select name="driver_staff_id">
            <option value="">— Leave as is —</option>
            <?php foreach ($driverStaff as $d): ?>
              <option value="<?= (int) $d['id'] ?>" <?= (int) ($trip['driver_staff_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e(trim($d['first_name'] . ' ' . ($d['last_name'] ?? ''))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field" style="margin-bottom:18px;">
          <label>Conductor</label>
          <select name="conductor_staff_id">
            <option value="">— Leave as is —</option>
            <?php foreach ($crewStaff as $c): ?>
              <option value="<?= (int) $c['id'] ?>" <?= (int) ($trip['conductor_staff_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e(trim($c['first_name'] . ' ' . ($c['last_name'] ?? ''))) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:8px;">
          <button type="button" class="admin-logout" style="width:auto; padding:9px 16px;" onclick="document.getElementById('assignManifestModal').style.display='none';">Cancel</button>
          <button type="submit" class="admin-btn" style="width:auto; padding:9px 18px;">Save assignment</button>
        </div>
      </form>

      <form method="post" action="/admin/manifest/trip/<?= (int) $trip['id'] ?>/unassign" style="padding:14px 22px 20px; border-top:1px solid var(--admin-border,#eceff3);" onsubmit="return confirm('Unassign fleet, driver and conductor from this trip?');">
        <?= csrf_field() ?>
        <input type="hidden" name="return" value="<?= e($manifestReturn) ?>">
        <button type="submit" class="admin-logout" style="width:100%; padding:9px 16px; color:#d33; border-color:#d33;">Unassign all (fleet, driver, conductor)</button>
      </form>
    </div>
  </div>
<?php elseif (!empty($trip)): ?>
  <div class="admin-card" style="margin-bottom:20px;">
    <div class="admin-card-title" style="margin-bottom:6px;">
      Booked Customers — <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?>
    </div>
    <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0;">
      <?= e(date('d M Y', strtotime($trip['travel_date']))) ?> at <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
      &middot; <?= e($trip['office_name'] ?? 'All offices') ?>
      &middot; <a href="<?= e($backUrl) ?>"><?= e($backLabel) ?></a>
      <?php if ($showCsv): ?>&middot; <a href="/admin/travel-list.csv?trip_id=<?= (int) $trip['id'] ?>">Download CSV</a><?php endif; ?>
      &middot; <a href="/admin/travel-list/trip.xlsx?trip_id=<?= (int) $trip['id'] ?>" style="color:var(--admin-pink,#d33); font-weight:700;">Download Excel</a>
      &middot; <a href="/admin/bookings/trip/<?= (int) $trip['id'] ?>/manifest.xlsx" style="color:var(--admin-pink,#d33); font-weight:700;">Boarding Sheet (Present/Absent)</a>
    </p>
  </div>
<?php else: ?>
<div class="admin-card" style="margin-bottom:20px;">
  <div style="display:flex; align-items:flex-start; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:12px;">
    <div class="admin-card-title" style="margin:0;">Travel List</div>
    <a href="/admin/travel-list.csv?<?= e(http_build_query(['q'=>$q,'from'=>$from,'to'=>$to])) ?>" class="admin-logout" style="width:auto; padding:7px 16px; text-decoration:none;">Download CSV</a>
  </div>
  <p style="color:var(--admin-text-soft); font-size:0.84rem; margin:0 0 14px;">
    Browse bookings by travel date range, or look up a specific booking by passenger name, phone number, receipt number, or PNR.
  </p>
  <form method="get" action="/admin/travel-list" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end; margin-bottom:12px;">
    <div class="field" style="margin:0;">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>">
    </div>
    <div class="field" style="margin:0;">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>">
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
    <?php if ($from !== date('Y-m-d') || $to !== date('Y-m-d')): ?>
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
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings from <?= e(date('d M Y', strtotime($from))) ?> to <?= e(date('d M Y', strtotime($to))) ?>.</p>
  <?php else: ?>
    <p style="color:var(--admin-text-soft); font-size:0.82rem; margin:0 0 12px;">
      <?php if ($mode === 'trip'): ?>
        <?= count($rows) ?> booked customer(s).
      <?php elseif ($mode === 'search'): ?>
        <?= count($rows) ?> result(s) for "<?= e($q) ?>".
      <?php else: ?>
        <?= count($rows) ?> booking(s) from <?= e(date('d M Y', strtotime($from))) ?> to <?= e(date('d M Y', strtotime($to))) ?>.
      <?php endif; ?>
    </p>
    <?php if ($mode === 'trip'): ?>
    <div style="overflow-x:auto;">
      <table class="admin-excel-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Booking Date</th>
            <th>Booking ID</th>
            <th>Pickup</th>
            <th>Dropoff</th>
            <th>Seat</th>
            <th>Name</th>
            <th>Phone</th>
            <th>National ID</th>
            <th>Parcel PNR</th>
            <th>Parcel Price</th>
            <th>Check In Status</th>
            <th>Onboarded</th>
            <th>Action</th>
            <th>Original Amount</th>
            <th>Top-up</th>
            <th>Final Amount</th>
            <th>Pay</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $i => $r): ?>
            <?php
              $original = (float) ($r['amount'] ?? 0);
              $final = (float) ($r['amount_paid'] ?? 0);
              $topUp = $final - $original > 0 ? $final - $original : 0;
            ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
              <td><?= e($r['receipt_number'] ?: '—') ?></td>
              <td><?= e($r['pickup_point'] ?: $r['origin']) ?></td>
              <td><?= e($r['dropoff_point'] ?: $r['destination']) ?></td>
              <td><?= e($r['seat_label'] ?: $r['seat_number']) ?></td>
              <td><?= e($r['passenger_name']) ?></td>
              <td><?= e($r['phone'] ?: '—') ?></td>
              <td><?= e($r['id_number'] ?: '—') ?></td>
              <td><?= e($r['pnr'] ?: '—') ?></td>
              <td><?= !empty($r['has_parcel']) && $r['parcel_price'] !== null ? 'KES '.money($r['parcel_price']) : '—' ?></td>
              <td>
                <?php if ($r['payment_status'] === 'failed'): ?>
                  <span style="background:var(--admin-pink); color:white; padding:2px 10px; border-radius:4px; font-size:0.74rem; font-weight:700; white-space:nowrap;">Reset</span>
                <?php else: ?>
                  <span style="background:<?= $r['boarded'] ? '#52c41a' : '#d33' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.74rem; font-weight:700; white-space:nowrap;"><?= $r['boarded'] ? 'Checked In' : 'Yet To Check In' ?></span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($r['payment_status'] !== 'failed'): ?>
                  <span style="background:<?= $r['boarded'] ? '#52c41a' : '#d33' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.74rem; font-weight:700; white-space:nowrap;"><?= $r['boarded'] ? 'Onboarded' : 'Yet to onboard' ?></span>
                <?php endif; ?>
              </td>
              <td style="white-space:nowrap; position:relative;">
                <div class="tl-action">
                  <button type="button" class="admin-btn tl-action-toggle" style="padding:4px 10px; font-size:0.78rem; background:#7cb305; border-radius:4px;">Action &#9662;</button>
                  <div class="tl-action-menu" style="display:none;">
                    <a href="/admin/bookings/ticket/<?= (int) $r['id'] ?>">View Booking</a>
                    <?php if ($r['payment_status'] === 'failed' && !$readOnlyActions): ?>
                      <form method="post" action="/admin/bookings/passenger/<?= (int) $r['id'] ?>/undo-reset" onsubmit="return confirm('Undo this reset and restore the booking?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/travel-list') ?>">
                        <button type="submit">Undo Reset</button>
                      </form>
                    <?php elseif ($r['payment_status'] !== 'failed'): ?>
                      <a href="/admin/receipt/ticket/<?= (int) $r['id'] ?>?reprint=1" target="_blank">Print</a>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td><?= number_format($original, 2) ?></td>
              <td><?= number_format($topUp, 2) ?></td>
              <td><?= number_format($final, 2) ?></td>
              <td><?= e($r['payment_status'] === 'failed' ? '—' : ucfirst($r['payment_method'] ?: 'pending')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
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
            <th>Parcel PNR</th>
            <th>Parcel Price</th>
            <th>Receipt No.</th>
            <th>Pickup</th>
            <th>Amount Paid</th>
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
              <td><?= !empty($r['has_parcel']) && $r['parcel_price'] !== null ? 'KES '.money($r['parcel_price']) : '—' ?></td>
              <td><?= e($r['receipt_number'] ?: '—') ?></td>
              <td><?= e($r['pickup_point'] ?: '—') ?></td>
              <td>KES <?= money($r['amount_paid']) ?></td>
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
                  <?php if (($_SESSION['admin_account_type'] ?? '') === 'frontdesk'): ?>
                    <form method="post" action="/admin/bookings/passenger/<?= (int) $r['id'] ?>/cancel-request" class="js-cancel-request-form" data-passenger="<?= e($r['passenger_name']) ?>" data-seat="<?= e($r['seat_label'] ?: $r['seat_number']) ?>" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/travel-list') ?>">
                      <input type="hidden" name="reason" class="js-cancel-reason-input">
                      <button type="submit" class="admin-logout js-cancel-request-btn" style="padding:4px 10px; font-size:0.78rem; color:var(--admin-orange); border-color:var(--admin-orange);">Request Cancel</button>
                    </form>
                  <?php else: ?>
                    <form method="post" action="/admin/bookings/passenger/<?= (int) $r['id'] ?>/reset" class="js-reset-form" data-passenger="<?= e($r['passenger_name']) ?>" data-seat="<?= e($r['seat_label'] ?: $r['seat_number']) ?>" style="display:inline;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '/admin/travel-list') ?>">
                      <button type="submit" class="admin-logout" style="padding:4px 10px; font-size:0.78rem; color:var(--admin-orange); border-color:var(--admin-orange);">Reset Booking</button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <th colspan="12" style="text-align:right;">Total (<?= count($rows) ?>)</th>
            <th>KES <?= number_format(array_sum(array_column($rows,'amount_paid')),2) ?></th>
            <th colspan="2"></th>
          </tr>
        </tfoot>
      </table>
    </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($tripSummary): ?>
  <?= component('shared/trip-summary', ['summary' => $tripSummary]) ?>
<?php elseif (!empty($rows)): ?>
  <?= component('shared/destination-breakdown', ['breakdown' => $destinationBreakdown]) ?>
<?php endif; ?>

<?php if ($mode === 'trip'): ?>
<style>
.tl-action { position: relative; display: inline-block; }
.tl-action-menu {
  position: absolute; right: 0; top: 100%; z-index: 20; min-width: 140px;
  background: #fff; border: 1px solid var(--admin-border, #2a2d3d); border-radius: 4px;
  box-shadow: 0 4px 12px rgba(0,0,0,0.15); overflow: hidden;
}
.tl-action-menu a, .tl-action-menu button {
  display: block; width: 100%; text-align: left; padding: 8px 12px; font-size: 0.82rem;
  background: none; border: none; color: #d33; text-decoration: none; cursor: pointer;
}
.tl-action-menu a:hover, .tl-action-menu button:hover { background: #f5f5f5; }
</style>
<script>
document.addEventListener('click', function (event) {
  var openMenu = document.querySelector('.tl-action-menu[style*="display: block"]');
  var toggle = event.target.closest('.tl-action-toggle');
  document.querySelectorAll('.tl-action-menu').forEach(function (menu) {
    if (!toggle || menu !== toggle.nextElementSibling) menu.style.display = 'none';
  });
  if (toggle) {
    var menu = toggle.nextElementSibling;
    menu.style.display = menu.style.display === 'block' ? 'none' : 'block';
  }
});
</script>
<?php endif; ?>
<?= component('booking/reset-confirm') ?>
<?= component('booking/cancel-request-confirm') ?>
