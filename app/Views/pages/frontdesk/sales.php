<?php
use App\Services\UserSales;
$query = e(http_build_query(compact('from','to')));
?>
<div class="admin-card no-print">
  <form class="desk-row" method="get" action="/admin/dashboard">
    <label>From<input type="date" required name="from" value="<?= e($from) ?>"></label>
    <label>To<input type="date" required name="to" value="<?= e($to) ?>"></label>
    <button class="admin-btn">Search</button>
    <a href="/admin/reports?from=<?= date('Y-m-01') ?>">This month</a>
    <a href="/admin/reports?from=<?= date('Y-m-d',strtotime('yesterday')) ?>&amp;to=<?= date('Y-m-d',strtotime('yesterday')) ?>">Yesterday</a>
    <button type="button" class="admin-logout" onclick="window.print()">Print</button>
    <a class="admin-logout" href="/admin/reports/daily.csv?<?= $query ?>">Export sales</a>
    <a class="admin-logout" href="/admin/reports/daily.csv?<?= $query ?>&amp;view=payments">Export payments</a>
  </form>
</div>
<?php foreach ($userSales['locations'] as $location): ?>
  <h2><?= e($location['title']) ?></h2>
  <strong><?= e(reset($location['offices'])) ?></strong>
<?php endforeach; ?>
<p><?= e($adminName ?? $_SESSION['admin_name']) ?> · <?= e($from) ?> – <?= e($to) ?></p>
<section class="admin-card">
  <h2>My parcels</h2>
  <div class="desk-values">
    <a href="/admin/parcels?mode=sent">Sent <strong><?= (int)$counts['sent'] ?></strong></a>
    <a href="/admin/parcels?mode=received">Received <strong><?= (int)$counts['received'] ?></strong></a>
  </div>
</section>
<?php foreach (['Sales'=>UserSales::SALES,'Payments'=>UserSales::DAILY] as $title=>$columns): ?>
<section class="admin-card">
  <h2><?= $title ?></h2>
  <div class="desk-values">
    <?php foreach ($columns as $key=>$label): ?>
      <div><small><?= $label ?></small><strong><?= $key==='transfers' ? (int)$totals[$key] : 'KES '.number_format($totals[$key],2) ?></strong></div>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<?= component('shared/destination-breakdown', ['breakdown' => $destinationBreakdown]) ?>
<?php require __DIR__.'/confirmation.php'; ?>
