<?php
/** @var int $todayCount, @var float $todayRevenue, @var array $revenueByDay, @var array $topRoutes, @var array $byMethod, @var array $byStatus, @var int $totalBookings, @var int $newPassengers, @var array $trend, @var array $byOffice, @var bool $scoped, @var float $monthRevenue, @var int $activeTrips, @var array $recentBookings, @var float $forecastRevenue */
$totalBookings = $totalBookings ?? 0;
$statusCounts = [];
foreach ($byStatus as $row) {
    $statusCounts[$row['status']] = (int) $row['c'];
}
$paidCount = array_sum($statusCounts);
$activeCount = $activeTrips ?? 0;
$routeCount = count($topRoutes);
$monthRevenue = $monthRevenue ?? 0;
$forecastRevenue = $forecastRevenue ?? 0;
$recentBookings = $recentBookings ?? [];
$revenueValues = array_values($revenueByDay);
$revenueMax = max([1, ...$revenueValues]);
$trendValues = array_values($trend);
$trendMax = max([1, ...$trendValues]);
$trendPoints = [];
$trendCount = count($trendValues);
foreach ($trendValues as $i => $value) {
    $x = $trendCount > 1 ? round($i / ($trendCount - 1) * 100, 2) : 0;
    $y = round(38 - ($value / $trendMax * 34), 2);
    $trendPoints[] = "{$x},{$y}";
}
$trendPolyline = implode(' ', $trendPoints);
$paidPercent = $totalBookings > 0 ? (int) round((($statusCounts['paid'] ?? 0) / $totalBookings) * 100) : 0;
$routePercent = min(100, $routeCount ? (int) round(($routeCount / max(1, $routeCount + 2)) * 100) : 0);
$methodTotal = array_sum(array_column($byMethod, 'c'));
$methodColors = ['cash' => '#16a7a7', 'mobile_money' => '#2f5bd7', 'card' => '#ef4b86', 'manual' => '#f59e42'];
?>

<div class="dashboard-modern">
  <div class="dashboard-heading">
    <div>
      <h1>Welcome back, <?= e($adminName ?? $_SESSION['admin_name'] ?? 'Admin') ?></h1>
      <p>Here is what is happening with your bookings today.</p>
    </div>
  </div>

  <?php if ($scoped): ?>
    <div class="dashboard-office-note">Showing activity for your office only.</div>
  <?php endif; ?>

  <div class="dashboard-main-grid" style="margin-bottom:24px;">
    <div class="dashboard-card">
      <div class="dashboard-card-header"><h2>Total sales</h2></div>
      <p style="margin:0 0 10px;">KSH <?= number_format($todayRevenue, 0) ?></p>
      <canvas id="adminSalesChart" height="160"></canvas>
    </div>
    <div class="dashboard-card">
      <div class="dashboard-card-header"><h2>Total expenses</h2></div>
      <p style="margin:0 0 10px;">KSH <?= number_format($todayExpenses, 0) ?></p>
      <canvas id="adminExpensesChart" height="160"></canvas>
    </div>
  </div>

  <div class="dashboard-stat-grid">
    <div class="dashboard-stat-card">
      <div class="dashboard-stat-icon teal">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><circle cx="18" cy="9" r="2.3"/><path d="M15.5 20c0-2.2 1.8-4 4.5-4"/></svg>
      </div>
      <div><span class="dashboard-stat-label">Today's Bookings</span><strong><?= number_format($todayCount) ?></strong></div>
      <div class="dashboard-stat-change positive">Live today</div>
    </div>
    <div class="dashboard-stat-card">
      <div class="dashboard-stat-icon blue">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="11" rx="2"/><path d="M3 11h18M7 17v2M17 17v2"/></svg>
      </div>
      <div><span class="dashboard-stat-label">Active Trips</span><strong><?= number_format($activeCount) ?></strong></div>
      <div class="dashboard-stat-change positive"><?= number_format($routeCount) ?> routes</div>
    </div>
    <div class="dashboard-stat-card">
      <div class="dashboard-stat-icon red">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 6.5c-1.1-1-2.7-1.5-4.7-1.5-2.8 0-4.8 1.3-4.8 3.4 0 5.2 9.5 2.4 9.5 7.6 0 2.1-2 3.5-5 3.5-2.2 0-4-.7-5.2-1.8"/></svg>
      </div>
      <div><span class="dashboard-stat-label">Revenue (Today)</span><strong>KES <?= number_format($todayRevenue) ?></strong></div>
      <div class="dashboard-stat-change positive">KES <?= number_format($monthRevenue) ?> this month</div>
    </div>
    <div class="dashboard-stat-card">
      <div class="dashboard-stat-icon cyan">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="3"/><path d="M17.5 6.5l2-2M19.5 4.5V8M19.5 4.5H16"/></svg>
      </div>
      <div><span class="dashboard-stat-label">Booking Target</span><strong><?= $paidPercent ?>%</strong></div>
      <div class="dashboard-ring" style="--ring-value:<?= $paidPercent ?>;"></div>
    </div>
  </div>

  <div class="dashboard-main-grid">
    <div class="dashboard-card dashboard-route-performance">
      <div class="dashboard-card-header"><h2>Route Performance</h2><a href="/admin/bookings">View All</a></div>
      <?php foreach (array_slice($topRoutes, 0, 5) as $i => $route): ?>
        <?php $pct = $topRoutes ? (int) round(($route['count'] / max(1, $topRoutes[0]['count'])) * 100) : 0; ?>
        <div class="dashboard-route-row">
          <span class="dashboard-route-number"><?= $i + 1 ?></span>
          <div class="dashboard-route-info">
            <strong><?= e($route['label']) ?></strong>
            <span><?= number_format($route['count']) ?> bookings</span>
          </div>
          <div class="dashboard-progress"><span style="width:<?= $pct ?>%;"></span></div>
          <b><?= $pct ?>%</b>
        </div>
      <?php endforeach; ?>
      <?php if (empty($topRoutes)): ?><p class="dashboard-empty">No route activity yet.</p><?php endif; ?>
    </div>

    <div class="dashboard-card dashboard-sales-progress">
      <div class="dashboard-card-header"><h2>Sales Progress</h2><a href="/admin/reports">View Report</a></div>
      <div class="dashboard-sales-content">
        <div class="dashboard-target-ring" style="--ring-value:<?= $paidPercent ?>;">
          <strong><?= $paidPercent ?>%</strong><span>of bookings paid</span>
        </div>
        <div class="dashboard-mini-bars">
          <?php $i = 0; foreach ($revenueByDay as $date => $revenue):
            $height = (int) round($revenue / $revenueMax * 100);
          ?>
            <div><span style="height:<?= max(5, $height) ?>%;"></span><small><?= date('D', strtotime($date)) ?></small></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="dashboard-bottom-grid">
    <div class="dashboard-card">
      <div class="dashboard-card-header"><h2>Booking Overview</h2></div>
      <div class="dashboard-overview">
        <div class="dashboard-donut" style="--ring-value:<?= $paidPercent ?>;">
          <strong><?= number_format($paidCount) ?></strong><span>Total seats</span>
        </div>
        <div class="dashboard-breakdown">
          <?php foreach ($statusCounts as $status => $count):
            $pct = $totalBookings > 0 ? (int) round($count / $totalBookings * 100) : 0;
          ?>
            <div><span class="dashboard-dot <?= e($status) ?>"></span><span><?= e(ucwords(str_replace('_', ' ', $status))) ?></span><strong><?= $count ?> (<?= $pct ?>%)</strong></div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <div class="dashboard-card">
      <div class="dashboard-card-header"><h2>Payment Methods</h2><a href="/admin/reports">View All</a></div>
      <div class="dashboard-team-list">
        <?php foreach ($byMethod as $method): ?>
          <?php $pct = $methodTotal > 0 ? (int) round($method['c'] / $methodTotal * 100) : 0; ?>
          <div class="dashboard-team-row">
            <span class="dashboard-person-dot" style="background:<?= $methodColors[$method['payment_method']] ?? '#16a7a7' ?>;"></span>
            <strong><?= e(ucwords(str_replace('_', ' ', $method['payment_method']))) ?></strong>
            <div class="dashboard-progress"><span style="width:<?= $pct ?>%;"></span></div>
            <b><?= $pct ?>%</b>
          </div>
        <?php endforeach; ?>
        <?php if (empty($byMethod)): ?><p class="dashboard-empty">No payments recorded yet.</p><?php endif; ?>
      </div>
    </div>

    <div class="dashboard-card">
      <div class="dashboard-card-header"><h2>Recent Bookings</h2><a href="/admin/bookings">View All</a></div>
      <div class="dashboard-reminders">
        <?php foreach (array_slice($recentBookings, 0, 5) as $booking): ?>
          <div class="dashboard-reminder">
            <span class="dashboard-reminder-icon">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/></svg>
            </span>
            <div><strong><?= e($booking['passenger_name']) ?></strong><span><?= e($booking['origin'] . ' to ' . $booking['destination']) ?></span></div>
            <span class="dashboard-booking-status <?= e($booking['payment_status']) ?>"><?= e(ucwords($booking['payment_status'])) ?></span>
          </div>
        <?php endforeach; ?>
        <?php if (empty($recentBookings)): ?><p class="dashboard-empty">No recent bookings.</p><?php endif; ?>
      </div>
    </div>
  </div>

  <div class="dashboard-card dashboard-timeline-card">
    <div class="dashboard-card-header"><h2>Booking Trend</h2><a href="/admin/reports">View Report</a></div>
    <div class="dashboard-chart">
      <div class="dashboard-chart-summary">
        <span>Forecast Revenue</span>
        <strong>KES <?= number_format($forecastRevenue) ?></strong>
        <small>Based on current month activity</small>
      </div>
      <svg viewBox="0 0 100 40" preserveAspectRatio="none" aria-label="14-day booking trend">
        <polyline points="<?= e($trendPolyline) ?>" fill="none" stroke="#16a7a7" stroke-width="2" vector-effect="non-scaling-stroke"/>
      </svg>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script>
(function () {
  const today = <?= json_encode(date('m-d')) ?>;
  new Chart(document.getElementById('adminSalesChart'), {
    type: 'bar',
    data: { labels: [today], datasets: [{ label: 'Sales', data: [<?= (float) $todayRevenue ?>], backgroundColor: '#5cb85c' }] },
    options: { plugins: { legend: { display: true } }, scales: { y: { beginAtZero: false } } },
  });
  new Chart(document.getElementById('adminExpensesChart'), {
    type: 'bar',
    data: { labels: [today], datasets: [{ label: 'Expenses', data: [<?= (float) $todayExpenses ?>], backgroundColor: '#e8a33d' }] },
    options: { plugins: { legend: { display: true } }, scales: { y: { beginAtZero: false } } },
  });
})();
</script>
