<?php
/** @var array $breakdown ['groups'=>array, 'byMethod'=>array, 'totalCollected'=>float] */
$money = fn($n) => number_format((float) $n, 2);
$groups = $breakdown['groups'] ?? [];
$byMethod = $breakdown['byMethod'] ?? [];
$totalCollected = $breakdown['totalCollected'] ?? 0;
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Payments</div>
  <div style="display:flex; flex-wrap:wrap; gap:24px; align-items:center; font-size:0.86rem; padding-bottom:14px; border-bottom:1px solid var(--admin-border); margin-bottom:16px;">
    <?php foreach ($byMethod as $label => $m): ?>
      <span><?= e($label) ?>: KES <?= $money($m['amount']) ?> (<?= (int) $m['count'] ?>)</span>
    <?php endforeach; ?>
    <?php if (empty($byMethod)): ?><span style="color:var(--admin-text-soft);">No payments in this range.</span><?php endif; ?>
  </div>

  <div class="admin-card-title" style="margin-bottom:10px;">By destination</div>
  <?php if (empty($groups)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.86rem;">No bookings in this range.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr><th>Pickup</th><th>Dropoff</th><th>No. of Passengers</th><th>Collected</th><th>Percentage</th></tr>
      </thead>
      <tbody>
        <?php foreach ($groups as $g): ?>
          <tr>
            <td><?= e($g['pickup']) ?></td>
            <td><?= e($g['dropoff']) ?></td>
            <td><?= (int) $g['count'] ?></td>
            <td>KES <?= $money($g['collected']) ?></td>
            <td><?= $g['percentage'] ?>%</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>

  <div style="text-align:center; font-size:1.2rem; font-weight:800; margin-top:16px; padding-top:14px; border-top:1px solid var(--admin-border);">
    Total Collected: KES <?= $money($totalCollected) ?>
  </div>
</div>
