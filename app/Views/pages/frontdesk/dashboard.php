<?php
$range = http_build_query(compact('from','to'));
$report = static fn(string $tab) => '/admin/reports?tab='.$tab.'&'.$range;

$pendingApprovals = 0;
if (empty($previewRole)) {
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $approvalsSql = "SELECT COUNT(DISTINCT tp.group_token) FROM trip_passengers tp JOIN trips t ON t.id = tp.trip_id
        WHERE tp.channel = 'online' AND tp.payment_method = 'manual' AND tp.payment_status = 'pending'"
        . ($officeId ? ' AND t.office_id = :office' : '');
    $approvalsStmt = \App\Core\Database::connection()->prepare($approvalsSql);
    $approvalsStmt->execute($officeId ? ['office' => $officeId] : []);
    $pendingApprovals = (int) $approvalsStmt->fetchColumn();
}

$actions = [
    'Tickets'=>[
        ['Make a booking',$from > date('Y-m-d') ? '/admin/bookings?date='.$from : '/admin/bookings','plus'],
        ['Approve'.($pendingApprovals ? " ({$pendingApprovals})" : ''),'/admin/online-approvals','check'],
        ['Booking List','/admin/tickets','list'],
        ['Passenger Manifest','/admin/reports/manifest-trips','bus'],
        ['Travel List','/admin/travel-list?date='.$from,'sheet'],
    ],
    'Parcels'=>[
        ['Add Parcel','/admin/parcels/send','bag'],
        ['Parcel List','/admin/parcels','list'],
        ['Loading Sheet',$report('loading'),'sheet'],
    ],
];
$reports = [
    ['Parcel Teller Sales Report','parcels','chart'],
    ['Parcel C.note Control','notes','list'],
    ['Parcel Collection Report','collections','sheet'],
    ['Parcel Items Summary','items','list'],
    ['Parcel Manifest Report','manifest','list'],
];
?>
<div class="fd-panels">
  <section class="fd-panel">
    <?php foreach ($actions as $title=>$links): ?>
      <h2><?= $title ?></h2>
      <p>Book &amp; Manage <?= $title ?></p>
      <div class="fd-actions">
        <?php foreach ($links as $index=>[$label,$url,$icon]): ?>
          <a class="<?= $index === 0 ? 'fd-primary' : '' ?><?= $icon === 'check' && $pendingApprovals ? ' fd-alert' : '' ?>" href="<?= e($url) ?>">
            <?= component('frontdesk/icon',['name'=>$icon]) ?><?= e($label) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </section>
  <section class="fd-panel">
    <h2>View Reports</h2>
    <p>Track all your reports</p>
    <div class="fd-actions fd-reports">
      <?php foreach ($reports as [$label,$tab,$icon]): ?>
        <a href="<?= e($report($tab)) ?>"><?= component('frontdesk/icon',['name'=>$icon]) ?><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<?php if (isset($totals)): ?>
<section class="fd-panel fd-totals">
  <h2>Overall sales</h2>
  <p><?= e($from) ?> – <?= e($to) ?></p>
  <div class="desk-values">
    <?php foreach (['tickets'=>'Bookings','parcels'=>'Parcels','luggage'=>'Luggage','sales'=>'Total collected'] as $key=>$label): ?>
      <a href="<?= e($report($key === 'tickets' ? 'bookings' : ($key === 'parcels' ? 'parcels' : 'sales'))) ?>">
        <small><?= $label ?></small><strong>KES <?= number_format($totals[$key],2) ?></strong>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if (isset($totalBookings)):
  $dashboardIcons = [
      'printer' => 'M6 9V3h12v6 M6 18H4a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1h-2 M6 14h12v7H6z',
      'box' => 'M3 7l9-4 9 4-9 4-9-4z M3 7v10l9 4 9-4V7 M12 11v10',
      'ticket' => 'M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4z M10 7v10',
  ];
  $iconSvg = static fn (string $name) => '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#e3a73a" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="'.$dashboardIcons[$name].'"/></svg>';
?>
<section class="admin-card" style="margin-top:20px;">
  <div class="dashboard-icon-row">
    <div class="dashboard-icon-stat">
      <?= $iconSvg('printer') ?>
      <small>BMS Ticket Sales</small>
      <strong>KES <?= number_format($totals['tickets'],0) ?></strong>
    </div>
    <div class="dashboard-icon-stat">
      <?= $iconSvg('box') ?>
      <small>Parcel Sales</small>
      <strong>KES <?= number_format($totals['parcels'],0) ?></strong>
    </div>
    <div class="dashboard-icon-stat">
      <?= $iconSvg('ticket') ?>
      <small>Total Bookings</small>
      <strong><?= number_format($totalBookings) ?></strong>
    </div>
  </div>
</section>

<div class="dashboard-donut-row" style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-top:20px;">
  <section class="admin-card">
    <h2 style="margin-top:0;">Total sales</h2>
    <p style="margin:0 0 10px;">KSH <?= number_format($totals['tickets'], 0) ?></p>
    <canvas id="fdSalesChart" height="160"></canvas>
  </section>
  <section class="admin-card">
    <h2 style="margin-top:0;">Total expenses</h2>
    <p style="margin:0 0 10px;">KSH <?= number_format($totalExpensesToday, 0) ?></p>
    <canvas id="fdExpensesChart" height="160"></canvas>
  </section>
</div>

<section class="admin-card" style="margin-top:20px;">
  <h2 style="margin-top:0;">Top Routes</h2>
  <div class="dashboard-donut-row">
    <div class="dashboard-chart-donut"><canvas id="fdRoutesChart" width="220" height="220"></canvas></div>
    <table class="dashboard-pill-table">
      <thead><tr><th>Route</th><th>No. Of Bookings</th><th>%</th></tr></thead>
      <tbody>
        <?php foreach ($topRoutes as $row): ?>
          <tr><td><?= e($row['route']) ?></td><td><span class="pill"><?= (int) $row['bookings'] ?></span></td><td><span class="pill"><?= $row['pct'] ?>%</span></td></tr>
        <?php endforeach; ?>
        <?php if (!$topRoutes): ?><tr><td colspan="3">No bookings yet for this period.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="admin-card" style="margin-top:20px;">
  <h2 style="margin-top:0;">Top Branches</h2>
  <div class="dashboard-donut-row">
    <table class="dashboard-pill-table">
      <thead><tr><th>Route</th><th>No. Of Bookings</th></tr></thead>
      <tbody>
        <tr><td><?= e($branchName) ?></td><td><span class="pill"><?= number_format($totalBookings) ?></span></td></tr>
      </tbody>
    </table>
    <div class="dashboard-chart-donut"><canvas id="fdBranchChart" width="220" height="220"></canvas></div>
  </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
<script>
(function () {
  const today = <?= json_encode(date('m-d')) ?>;
  new Chart(document.getElementById('fdSalesChart'), {
    type: 'bar',
    data: { labels: [today], datasets: [{ label: 'Sales', data: [<?= (float) $totals['tickets'] ?>], backgroundColor: '#5cb85c' }] },
    options: { plugins: { legend: { display: true } }, scales: { y: { beginAtZero: false } } },
  });
  new Chart(document.getElementById('fdExpensesChart'), {
    type: 'bar',
    data: { labels: [today], datasets: [{ label: 'Expenses', data: [<?= (float) $totalExpensesToday ?>], backgroundColor: '#e8a33d' }] },
    options: { plugins: { legend: { display: true } }, scales: { y: { beginAtZero: false } } },
  });
  const routePalette = ['#b5251f','#e07fd0','#3357d6','#2fa36b','#e8a33d'];
  const branchPalette = ['#2f5fdb','#e07fd0','#b9aaf0'];
  const routes = <?= json_encode(array_column($topRoutes, 'route')) ?>;
  const routeCounts = <?= json_encode(array_map('intval', array_column($topRoutes, 'bookings'))) ?>;
  if (routes.length) {
    new Chart(document.getElementById('fdRoutesChart'), {
      type: 'doughnut',
      data: { labels: routes, datasets: [{ data: routeCounts, backgroundColor: routePalette, borderWidth: 0 }] },
      options: { cutout: '60%', plugins: { legend: { position: 'right', labels: { usePointStyle: true, boxWidth: 10 } } } },
    });
  }
  new Chart(document.getElementById('fdBranchChart'), {
    type: 'doughnut',
    data: {
      labels: [<?= json_encode($branchName) ?>],
      datasets: [{ data: [<?= (int) $totalBookings ?: 1 ?>], backgroundColor: branchPalette, borderWidth: 0 }],
    },
    options: { cutout: '60%', plugins: { legend: { position: 'right', labels: { usePointStyle: true, boxWidth: 10 } } } },
  });
})();
</script>
<?php endif; ?>
