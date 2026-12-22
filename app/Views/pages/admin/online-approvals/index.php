<?php
/** @var array $groups */
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title">Online Approvals (<?= count($groups) ?>)</div>
  <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:4px 0 0;">
    Customers who booked online and paid manually via Paybill, waiting for someone to confirm the
    money landed. Approving sends the customer's ticket by SMS to the number they entered; rejecting
    frees their seat(s) back up.
  </p>
</div>

<?php if (!$groups): ?>
  <div class="admin-card"><p style="color:var(--admin-text-soft); font-size:0.9rem;">Nothing waiting right now.</p></div>
<?php else: ?>
  <?php foreach ($groups as $token => $group): $trip = $group['trip']; $passengers = $group['passengers']; ?>
    <div class="admin-card" style="margin-bottom:16px;">
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
        <div class="admin-card-title" style="margin:0;"><?= e($trip['trip_origin']) ?> &rarr; <?= e($trip['trip_destination']) ?></div>
        <span style="font-size:0.8rem; color:var(--admin-text-soft);">
          <?= e($trip['bus_name']) ?> · <?= e(date('d M Y', strtotime($trip['travel_date']))) ?> <?= e(substr($trip['departure_time'], 0, 5)) ?>
          <?php if (!empty($trip['office_name'])): ?> · <?= e($trip['office_name']) ?><?php endif; ?>
        </span>
      </div>

      <div style="overflow-x:auto; margin-top:10px;">
        <table style="width:100%; border-collapse:collapse; white-space:nowrap;">
          <thead>
            <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
              <th style="padding:8px;">Seat</th>
              <th style="padding:8px;">Passenger</th>
              <th style="padding:8px;">Phone</th>
              <th style="padding:8px;">Receipt</th>
              <th style="padding:8px;">Amount</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($passengers as $p): ?>
              <tr style="font-size:0.85rem;">
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border); font-weight:700;"><?= e($p['seat_label'] ?? $p['seat_number']) ?></td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border);"><?= e($p['passenger_name']) ?></td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border);"><?= e($p['phone']) ?></td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border);"><?= e($p['receipt_number']) ?></td>
                <td style="padding:10px 8px; border-top:1px solid var(--admin-border);">KES <?= money($p['amount']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div style="margin-top:14px; display:flex; gap:10px; flex-wrap:wrap;">
        <form method="post" action="/admin/online-approvals/<?= e($token) ?>/approve" onsubmit="return confirm('Confirm the Paybill payment has been received, then approve?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-btn">Approve &amp; send ticket</button>
        </form>
        <form method="post" action="/admin/online-approvals/<?= e($token) ?>/reject" onsubmit="return confirm('Reject this booking and free the seat(s)?');">
          <?= csrf_field() ?>
          <button type="submit" class="admin-logout" style="width:auto; color:var(--admin-red, #d33);">Reject</button>
        </form>
      </div>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
