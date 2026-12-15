<?php
/** @var array $revenueByDay, array $topRoutes, array $byMethod, array $byOffice, int $totalPassengers, float $totalRevenue, float $avgFare */
$maxRevenue = max([1, ...array_values($revenueByDay)]);
$maxRoute = max([1, ...array_column($topRoutes, 'count')]);
$totalMethod = array_sum(array_column($byMethod, 'c')) ?: 1;
$totalOffice = array_sum(array_column($byOffice, 'c')) ?: 1;
$methodColors = ['mpesa' => 'var(--admin-blue)', 'cash' => 'var(--admin-orange)', 'pending' => 'var(--admin-text-soft)'];
?>
<div class="admin-row admin-row-3" style="margin-bottom:20px;">
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Total Passengers</div>
    <div class="value"><?= (int) $totalPassengers ?></div>
    <p>Confirmed bookings across every trip.</p>
  </div>
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Total Revenue</div>
    <div class="value">KES <?= money($totalRevenue) ?></div>
    <p>Actually paid, cash + M-Pesa.</p>
  </div>
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Average Fare</div>
    <div class="value">KES <?= money($avgFare) ?></div>
    <p>Revenue divided by passengers.</p>
  </div>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:14px;">Revenue — Last 14 Days</div>
  <div style="display:flex; align-items:flex-end; gap:6px; height:140px;">
    <?php foreach ($revenueByDay as $date => $rev): ?>
      <div style="flex:1; display:flex; flex-direction:column; align-items:center; gap:6px;">
        <div title="KES <?= number_format($rev, 0) ?>" style="width:100%; max-width:26px; background:linear-gradient(180deg,var(--admin-purple),var(--admin-pink)); border-radius:4px 4px 0 0; height:<?= max(3, round($rev / $maxRevenue * 110)) ?>px;"></div>
        <span style="font-size:0.62rem; color:var(--admin-text-soft);"><?= date('d/m', strtotime($date)) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="admin-row admin-row-2">
  <div class="admin-card">
    <div class="admin-card-title" style="margin-bottom:14px;">Top Routes</div>
    <?php foreach ($topRoutes as $route): $pct = (int) round($route['count'] / $maxRoute * 100); ?>
      <div style="margin-bottom:12px;">
        <div style="display:flex; justify-content:space-between; font-size:0.84rem; margin-bottom:4px;">
          <span><?= e($route['label']) ?></span><span><?= $route['count'] ?></span>
        </div>
        <div class="admin-progress-track"><div class="admin-progress-fill" style="width:<?= $pct ?>%; background:linear-gradient(90deg,var(--admin-purple),var(--admin-pink));"></div></div>
      </div>
    <?php endforeach; ?>
    <?php if (empty($topRoutes)): ?><p style="color:var(--admin-text-soft); font-size:0.85rem;">No bookings yet.</p><?php endif; ?>
  </div>

  <div class="admin-card">
    <div class="admin-card-title" style="margin-bottom:14px;">By Payment Method</div>
    <?php foreach ($byMethod as $m): $pct = (int) round($m['c'] / $totalMethod * 100); ?>
      <div style="margin-bottom:12px;">
        <div style="display:flex; justify-content:space-between; font-size:0.84rem; margin-bottom:4px; text-transform:capitalize;">
          <span><?= e($m['payment_method']) ?></span><span><?= $pct ?>%</span>
        </div>
        <div class="admin-progress-track"><div class="admin-progress-fill" style="width:<?= $pct ?>%; background:<?= $methodColors[$m['payment_method']] ?? 'var(--admin-blue)' ?>;"></div></div>
      </div>
    <?php endforeach; ?>
    <?php if (empty($byMethod)): ?><p style="color:var(--admin-text-soft); font-size:0.85rem;">No payments yet.</p><?php endif; ?>
  </div>
</div>

<div class="admin-card" style="margin-top:20px;">
  <div class="admin-card-title" style="margin-bottom:14px;">By Office</div>
  <?php foreach ($byOffice as $o): $pct = (int) round($o['c'] / $totalOffice * 100); ?>
    <div style="margin-bottom:12px;">
      <div style="display:flex; justify-content:space-between; font-size:0.84rem; margin-bottom:4px;">
        <span><?= e($o['office_name']) ?></span><span><?= $o['c'] ?> (<?= $pct ?>%)</span>
      </div>
      <div class="admin-progress-track"><div class="admin-progress-fill" style="width:<?= $pct ?>%; background:linear-gradient(90deg,var(--admin-blue),var(--admin-purple));"></div></div>
    </div>
  <?php endforeach; ?>
  <?php if (empty($byOffice)): ?><p style="color:var(--admin-text-soft); font-size:0.85rem;">No bookings yet.</p><?php endif; ?>
</div>
