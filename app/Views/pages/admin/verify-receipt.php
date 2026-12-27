<?php
/** @var string $code, bool $valid, string|null $kind, array|null $record */
?>
<div class="admin-card" style="max-width:560px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Receipt Verification</div>

  <?php if (!$valid): ?>
    <p style="color:#b42318; font-weight:bold;">⚠ This receipt code does not match — it may be forged or altered.</p>
  <?php elseif (!$record): ?>
    <p style="color:#b42318; font-weight:bold;">⚠ Signature checks out, but no matching <?= e($kind ?? 'record') ?> was found in the system.</p>
  <?php else: ?>
    <p style="color:#067647; font-weight:bold;">✓ Genuine — this receipt was issued by Ambasa Liner.</p>
    <table style="width:100%; font-size:0.86rem; margin-top:10px;">
      <?php if ($kind === 'Ticket'): ?>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Passenger</td><td><?= e($record['passenger_name']) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Route</td><td><?= e($record['origin']) ?> &rsaquo; <?= e($record['destination']) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Travel date</td><td><?= e(date('d M Y', strtotime($record['travel_date']))) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Seat</td><td><?= e($record['seat_label'] ?: $record['seat_number']) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Parcel PNR</td><td><?= e($record['pnr'] ?: '—') ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Amount</td><td>KES <?= money($record['amount']) ?></td></tr>
      <?php else: ?>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Sender</td><td><?= e($record['sender_name']) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Recipient</td><td><?= e($record['recipient_name']) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Route</td><td><?= e($record['origin']) ?> &rsaquo; <?= e($record['destination']) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Status</td><td><?= e(ucfirst(str_replace('_', ' ', $record['status']))) ?></td></tr>
        <tr><td style="padding:4px 0; color:var(--admin-text-soft);">Amount</td><td>KES <?= money($record['cost']) ?></td></tr>
      <?php endif; ?>
    </table>
  <?php endif; ?>
</div>
