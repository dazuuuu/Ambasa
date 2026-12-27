<?php
/** @var array $summary */
$money = fn($n) => number_format((float) $n, 1);
$plainHead = 'font-weight:700; text-transform:uppercase; font-size:0.86rem; margin:16px 0 8px;';
$line = 'font-size:0.86rem; padding:2px 0;';
?>
<div style="margin-top:20px; font-family:inherit;">
  <div style="text-align:right; font-size:0.86rem;"><?= $money($summary['totalCollected'] ?? 0) ?></div>

  <div style="<?= $plainHead ?>">Seat Types Summary</div>
  <?php if (empty($summary['seatTypes'])): ?>
    <div style="<?= $line ?> color:#888;">No active bookings yet.</div>
  <?php else: ?>
    <?php foreach ($summary['seatTypes'] as $type => $s): ?>
      <div style="<?= $line ?>"><?= e($type) ?>: <?= $money($s['amount']) ?> (<?= (int) $s['count'] ?>)</div>
    <?php endforeach; ?>
  <?php endif; ?>

  <div style="<?= $plainHead ?>">Fare Summary</div>
  <div style="display:flex; flex-wrap:wrap; gap:24px;">
    <div style="flex:1; min-width:220px;">
      <?php foreach ($summary['fareByMethod'] as $label => $s): ?>
        <div style="<?= $line ?>"><?= e($label) ?>: <?= $money($s['amount']) ?> (<?= (int) $s['count'] ?>)</div>
      <?php endforeach; ?>
    </div>
    <div style="flex:1; min-width:220px;">
      <div style="<?= $line ?>">Advance Bookings: <?= $money($summary['advanceAmount'] ?? 0) ?> (<?= (int) $summary['advanceBookings'] ?>)</div>
      <ul style="margin:4px 0 0; padding-left:18px;">
        <?php foreach ($summary['advanceByMethod'] ?? [] as $label => $s): ?>
          <li style="<?= $line ?>"><?= e($label) ?>: <?= $money($s['amount']) ?><?= $s['count'] > 1 ? ' (' . (int) $s['count'] . ')' : '' ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <?php if (!empty($summary['fareByChannel'])): ?>
    <div style="margin-top:10px;">
      <?php foreach ($summary['fareByChannel'] as $label => $s): ?>
        <div style="<?= $line ?>"><?= e($label) ?>: <?= $money($s['amount']) ?>( <?= (int) $s['count'] ?>)</div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div style="display:flex; flex-wrap:wrap; gap:30px; margin-top:18px;">
    <div style="flex:1; min-width:240px;">
      <div style="<?= $plainHead ?>">Detailed summary report</div>
      <table style="width:100%; font-size:0.86rem; border-collapse:collapse;">
        <tr><td style="padding:6px 0; border-bottom:1px solid #e5e5e5;">Total Booked Passengers</td><td style="text-align:right; border-bottom:1px solid #e5e5e5;"><?= (int) $summary['totalBooked'] ?></td></tr>
        <tr><td style="padding:6px 0; border-bottom:1px solid #e5e5e5;">Total Passengers Checked In</td><td style="text-align:right; border-bottom:1px solid #e5e5e5;"><?= (int) $summary['checkedIn'] ?></td></tr>
        <tr><td style="padding:6px 0;">Total Passengers Not Checked In</td><td style="text-align:right;"><?= (int) $summary['notCheckedIn'] ?></td></tr>
      </table>
    </div>
    <div style="flex:2; min-width:300px;">
      <div style="<?= $plainHead ?>">Occupancy report</div>
      <table style="width:100%; border-collapse:collapse; font-size:0.86rem;">
        <thead>
          <tr style="text-align:left; font-size:0.78rem; font-weight:700; text-transform:uppercase;">
            <th style="padding:6px 8px 6px 0; border-bottom:1px solid #e5e5e5;">Pickup</th>
            <th style="padding:6px 8px; border-bottom:1px solid #e5e5e5;">Dropoff</th>
            <th style="padding:6px 8px; border-bottom:1px solid #e5e5e5;">No. of Passengers</th>
            <th style="padding:6px 0; border-bottom:1px solid #e5e5e5;">Percentage</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($summary['occupancy'] as $i => $o): ?>
            <tr style="<?= $i === 0 ? 'background:#f5f5f5;' : '' ?>">
              <td style="padding:6px 8px 6px 0; border-bottom:1px solid #e5e5e5;"><?= e($o['pickup']) ?></td>
              <td style="padding:6px 8px; border-bottom:1px solid #e5e5e5;"><?= e($o['dropoff']) ?></td>
              <td style="padding:6px 8px; border-bottom:1px solid #e5e5e5;"><?= (int) $o['count'] ?></td>
              <td style="padding:6px 0; border-bottom:1px solid #e5e5e5;"><?= $o['percentage'] ?>%</td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($summary['occupancy'])): ?>
            <tr><td colspan="4" style="padding:10px 0; color:#888;">No active bookings yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
