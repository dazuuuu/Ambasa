<?php
/**
 * @var int $todayCount
 * @var float $todayRevenue
 * @var array $revenueByDay   date => revenue
 * @var array $topRoutes      [['label'=>..,'count'=>..], ...]
 * @var array $byMethod       [['payment_method'=>..,'c'=>..], ...]
 * @var array $byStatus       [['status'=>..,'c'=>..], ...]
 */
$maxRevenue = max([1, ...array_values($revenueByDay)]);

$methodDots = ['mobile_money' => 'var(--admin-blue)', 'card' => 'var(--admin-purple)', 'cash' => 'var(--admin-orange)'];
$statusDots = ['completed' => 'var(--admin-green)', 'confirmed' => 'var(--admin-blue)', 'cancelled' => 'var(--admin-pink)'];
$methodLabels = ['mobile_money' => 'Mobile Money', 'card' => 'Card', 'cash' => 'Cash'];
$statusLabels = ['completed' => 'Completed', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled'];
?>
<div class="admin-row admin-row-2">
  <div class="admin-card admin-stat-hero">
    <div class="admin-card-title">Today</div>
    <h2>Today's Bookings</h2>
    <div class="value"><?= $todayCount ?> <small>trips booked</small></div>
    <p>$<?= number_format($todayRevenue, 2) ?> in fares collected so far today, across every route.</p>
    <a href="/admin/dashboard" class="admin-btn">View more</a>
  </div>

  <div class="admin-card">
    <div class="admin-card-title">Last 7 Days</div>
    <h2 style="font-size:1.05rem; margin:4px 0 0; text-transform:none;">Revenue</h2>
    <div class="admin-bar-chart">
      <?php foreach ($revenueByDay as $date => $revenue): ?>
        <div class="bar-col">
          <div class="bar" style="height:<?= max(4, round($revenue / $maxRevenue * 100)) ?>%"></div>
          <span class="bar-label"><?= date('D', strtotime($date)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="admin-card">
  <div class="admin-stat-list">
    <div class="col">
      <div class="admin-card-title">Top Routes</div>
      <?php foreach (array_slice($topRoutes, 0, 5) as $route): ?>
        <div class="row">
          <span class="label"><span class="dot" style="background:var(--admin-purple)"></span><?= e($route['label']) ?></span>
          <span class="value"><?= $route['count'] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="col">
      <div class="admin-card-title">Payment Methods</div>
      <?php foreach ($byMethod as $row): ?>
        <div class="row">
          <span class="label"><span class="dot" style="background:<?= $methodDots[$row['payment_method']] ?? 'var(--admin-blue)' ?>"></span><?= e($methodLabels[$row['payment_method']] ?? $row['payment_method']) ?></span>
          <span class="value"><?= $row['c'] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="col">
      <div class="admin-card-title">Booking Status</div>
      <?php foreach ($byStatus as $row): ?>
        <div class="row">
          <span class="label"><span class="dot" style="background:<?= $statusDots[$row['status']] ?? 'var(--admin-pink)' ?>"></span><?= e($statusLabels[$row['status']] ?? $row['status']) ?></span>
          <span class="value"><?= $row['c'] ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
