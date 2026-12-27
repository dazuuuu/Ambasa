<?php /** @var array $trips, bool $linked, string $from, string $to */

$renderGroupTable = function (array $trip, array $rows, string $title) use ($from, $to): string {
    if (empty($rows)) return '';
    ob_start();
    ?>
    <div style="font-size:.82rem;font-weight:700;color:var(--admin-text-soft);text-transform:uppercase;letter-spacing:.04em;margin:14px 0 6px;"><?= e($title) ?> (<?= count($rows) ?>)</div>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr>
        <th>Seat</th><th>Passenger</th><th>ID No.</th><th>Channel</th><th>Phone</th><th>Pickup</th><th>Drop-off</th><th>Parcel</th><th>Ticket</th><th>Status</th><th>Got off</th>
      </tr></thead>
      <tbody>
        <?php foreach ($rows as $p): ?>
          <?php
            $name = addslashes($p['passenger_name']);
            $seat = addslashes($p['seat_label'] ?: $p['seat_number']);
            $returnUrl = '/admin/conductor/passengers?from=' . urlencode($from) . '&to=' . urlencode($to);
          ?>
          <tr>
            <td><?= e($p['seat_label'] ?: $p['seat_number']) ?></td>
            <td><?= e($p['passenger_name']) ?></td>
            <td><?= e($p['id_number'] ?: '—') ?></td>
            <td><span style="background:<?= $p['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:1px 8px; border-radius:4px; font-size:.72rem; font-weight:700; white-space:nowrap;"><?= $p['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span></td>
            <td><?= phone_cc($p['phone']) ?></td>
            <td><?= e($p['pickup_point'] ?: $trip['origin']) ?></td>
            <td><?= e($p['dropoff_point'] ?: ($p['drop_off_office_name'] ?: $trip['destination'])) ?></td>
            <td><?= !empty($p['has_parcel']) ? e($p['pnr'] ?: '—') : '—' ?></td>
            <td><a href="/admin/receipt/ticket/<?= (int) $p['id'] ?>?preview=1" target="_blank">View</a></td>
            <td style="min-width:150px;">
              <?php if (!empty($p['absent_reason'])): ?>
                <div style="margin-bottom:4px;"><span style="color:#c0392b;font-weight:700;">Absent</span>
                <div style="font-size:.72rem;color:var(--admin-text-soft);"><?= e($p['absent_reason']) ?></div></div>
              <?php elseif ($p['boarded']): ?>
                <div style="margin-bottom:4px;"><span style="color:#1a8a3f;font-weight:700;">Present</span></div>
              <?php else: ?>
                <div style="margin-bottom:4px;"><span style="color:var(--admin-text-soft);">Not marked</span></div>
              <?php endif; ?>
              <div style="display:flex;gap:4px;flex-wrap:wrap;">
                <form method="post" action="/admin/conductor/passengers/bulk" style="display:inline;" onsubmit="return confirm('Mark <?= e($name) ?> (Seat <?= e($seat) ?>) as PRESENT?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="return" value="<?= e($returnUrl) ?>">
                  <input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                  <button type="submit" name="bulk_action" value="present" class="admin-btn" style="width:auto;padding:3px 8px;font-size:.68rem;background:#1a8a3f;">Present</button>
                </form>
                <form method="post" action="/admin/conductor/passengers/bulk" style="display:inline;" onsubmit="
                  var reason = prompt('Why is <?= e($name) ?> not on the bus?', <?= e(json_encode($p['absent_reason'] ?? '')) ?>);
                  if (reason === null || reason.trim() === '' || reason.trim().length > 255) { alert('Enter a reason, up to 255 characters.'); return false; }
                  this.querySelector('[name=reason]').value = reason.trim();
                  return confirm('Mark <?= e($name) ?> (Seat <?= e($seat) ?>) ABSENT\n\nReason: ' + reason.trim() + '?');
                ">
                  <?= csrf_field() ?>
                  <input type="hidden" name="return" value="<?= e($returnUrl) ?>">
                  <input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="reason">
                  <button type="submit" name="bulk_action" value="absent" class="admin-btn" style="width:auto;padding:3px 8px;font-size:.68rem;background:#c0392b;">Absent</button>
                </form>
                <?php if (!empty($p['absent_reason']) || $p['boarded']): ?>
                <form method="post" action="/admin/conductor/passengers/bulk" style="display:inline;" onsubmit="return confirm('Clear status for <?= e($name) ?> (Seat <?= e($seat) ?>)?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="return" value="<?= e($returnUrl) ?>">
                  <input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                  <button type="submit" name="bulk_action" value="not_present" class="admin-logout" style="width:auto;padding:3px 8px;font-size:.68rem;">Clear</button>
                </form>
                <?php endif; ?>
              </div>
            </td>
            <td>
              <?php if ($p['alighted_at']): ?>
                <span style="color:#1a8a3f;font-weight:700;">Yes</span>
              <?php else: ?>
                <form method="post" action="/admin/conductor/passengers/bulk" style="display:inline;" onsubmit="return confirm('Mark <?= e($name) ?> (Seat <?= e($seat) ?>) as GOT OFF?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="return" value="<?= e($returnUrl) ?>">
                  <input type="hidden" name="ids[]" value="<?= (int) $p['id'] ?>">
                  <button type="submit" name="bulk_action" value="got_off" class="admin-btn" style="width:auto;padding:3px 8px;font-size:.68rem;">Got off</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php
    return ob_get_clean();
};
?>
<div class="admin-card">
  <div class="admin-card-title">Passengers</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">Every passenger on your assigned bus's trip(s) in the date range below — your route only.</p>
  <form method="get" action="/admin/conductor/passengers" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>

  <?php if (!$linked): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">This account isn't linked to a staff record yet, so no bus assignment could be found. Ask a superadmin to check it.</p>
  <?php elseif (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No trips assigned to you in this date range.</p>
  <?php else: ?>
    <?php foreach ($trips as $trip): ?>
      <div class="admin-card-title" style="font-size:.95rem;margin:18px 0 10px;">
        <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?>
        <span style="font-weight:400;color:var(--admin-text-soft);font-size:.8rem;">
          &middot; <?= e(date('d M Y', strtotime($trip['travel_date']))) ?>
          &middot; <?= e($trip['bus_name']) ?> (<?= e($trip['plate_number']) ?>) &middot; Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
        </span>
      </div>
      <?php if (empty($trip['passengers'])): ?>
        <p style="color:var(--admin-text-soft); font-size:0.85rem;">No passengers booked on this trip.</p>
      <?php else: ?>
        <?php
          $notMarked = array_filter($trip['passengers'], fn($p) => empty($p['absent_reason']) && !$p['boarded']);
          $present = array_filter($trip['passengers'], fn($p) => empty($p['absent_reason']) && $p['boarded']);
          $absent = array_filter($trip['passengers'], fn($p) => !empty($p['absent_reason']));
          echo $renderGroupTable($trip, $notMarked, 'Not marked');
          echo $renderGroupTable($trip, $present, 'Present');
          echo $renderGroupTable($trip, $absent, 'Absent');
        ?>
        <div style="display:flex;gap:18px;font-size:.85rem;margin-top:10px;font-weight:600;">
          <div>Total: <?= count($trip['passengers']) ?></div>
          <div>Present: <?= count($present) ?></div>
          <div>Absent: <?= count($absent) ?></div>
          <div>Not marked: <?= count($notMarked) ?></div>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
