<?php
/** @var array $requests, array $seatMaps */
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Cancel Requests</div>
  <p style="color:var(--admin-text-soft); font-size:0.86rem; margin:4px 0 0;">
    Pending requests from frontdesk to cancel a paid or reserved booking. The seat stays occupied — and the booking
    stays on the Travel List and Passenger Manifest — until you approve or reject each one below.
  </p>
</div>

<?php if (!$requests): ?>
  <div class="admin-card"><p style="color:var(--admin-text-soft);">No pending cancel requests.</p></div>
<?php else: foreach ($requests as $r): $map = $seatMaps[(int) $r['trip_id']] ?? null; ?>
  <div class="admin-card" style="margin-bottom:20px;">
    <div style="display:flex; flex-wrap:wrap; gap:24px;">
      <div style="flex:1; min-width:260px;">
        <div class="admin-card-title">
          <?= e($r['passenger_name']) ?> &middot; Seat <?= e($r['seat_label']) ?>
        </div>
        <table style="width:100%; border-collapse:collapse; font-size:0.85rem; margin-top:10px;">
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Trip</td>
              <td><?= e($r['origin'] ?? '?') ?> → <?= e($r['destination'] ?? '?') ?>, <?= e($r['travel_date'] ?? '') ?> <?= e($r['departure_time'] ?? '') ?></td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Phone</td><td><?= e($r['phone'] ?: '—') ?></td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Receipt</td><td><?= e($r['receipt_number'] ?: '—') ?></td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Channel</td><td><?= e(ucfirst($r['channel'] ?? '')) ?></td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Payment</td>
              <td><?= $r['payment_status']==='paid' ? '<span style="color:var(--admin-green);font-weight:700;">Paid</span>' : e(ucfirst($r['payment_status'] ?? '')) ?>
                  <?= $r['amount_paid'] ? ' · KES '.number_format((float)$r['amount_paid'],2) : '' ?></td></tr>
        </table>

        <div class="admin-card-title" style="margin-top:18px;">Requested by</div>
        <table style="width:100%; border-collapse:collapse; font-size:0.85rem; margin-top:6px;">
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Staff</td>
              <td><?= e($r['requested_by_name'] ?? 'Unknown') ?> (<?= e(ucfirst($r['requested_by_type'] ?? '')) ?>)</td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Office</td><td><?= e($r['requested_by_office'] ?? '—') ?></td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Reason</td><td><?= e($r['reason'] ?: '—') ?></td></tr>
          <tr><td style="padding:4px 8px 4px 0; color:var(--admin-text-soft);">Sent</td><td><?= e($r['created_at']) ?></td></tr>
        </table>

        <div style="display:flex; gap:10px; margin-top:18px;">
          <form method="post" action="/admin/cancel-requests/<?= (int) $r['id'] ?>/approve" onsubmit="return confirm('Approve this cancel request? Seat <?= e($r['seat_label']) ?> will be freed permanently — this cannot be undone.');">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect" value="/admin/cancel-requests">
            <button type="submit" class="admin-btn" style="width:auto; padding:9px 18px; background:var(--admin-green); border-color:var(--admin-green);">Approve &amp; free seat</button>
          </form>
          <form method="post" action="/admin/cancel-requests/<?= (int) $r['id'] ?>/reject" onsubmit="return confirm('Reject this cancel request? The booking stays as-is.');">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect" value="/admin/cancel-requests">
            <button type="submit" class="admin-logout" style="width:auto; padding:9px 18px; color:var(--admin-pink); border-color:var(--admin-pink);">Reject</button>
          </form>
        </div>
      </div>

      <?php if ($map): ?>
        <div style="flex:0 0 auto; max-width:260px;">
          <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:6px;">Requested seat highlighted below:</div>
          <div style="overflow-x:auto;">
            <?= component('shared/seat-bus', [
                'layout' => $map['layout'],
                'booked' => $map['booked'],
                'reserved' => $map['reserved'],
                'locked' => [],
                'selected' => [(int) $r['seat_number']],
                'interactive' => false,
                'legend' => 'bottom',
            ]) ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endforeach; endif; ?>
