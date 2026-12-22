<?php
use App\Services\FrontdeskReport;
$dates = compact('from','to');
$export = '/admin/reports/daily.csv?'.http_build_query($dates + compact('tab'));
?>
<nav aria-label="My reports">
  <?php foreach (FrontdeskReport::TABS as $key=>$label): ?>
    <a class="<?= $key === $tab ? 'admin-btn' : 'admin-logout' ?>" <?= $key === $tab ? 'aria-current="page"' : '' ?>
       href="/admin/reports?<?= e(http_build_query($dates + ['tab'=>$key])) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?= component('frontdesk/report-filter', compact('tab','from','to')) ?>
<section class="admin-card">
  <header>
    <div>
      <h2><?= e(FrontdeskReport::TABS[$tab]) ?></h2>
      <p><?= e($_SESSION['admin_name']) ?> · <?= e($from) ?> – <?= e($to) ?></p>
    </div>
    <div class="desk-row no-print">
      <button type="button" class="admin-logout" onclick="window.print()">Print</button>
      <a class="admin-logout" href="<?= e($export) ?>">Export CSV</a>
      <?php if ($tab === 'sales'): ?><a class="admin-logout" href="<?= e($export) ?>&amp;view=payments">Export payments</a><?php endif; ?>
    </div>
  </header>
  <?php if ($tab === 'sales'): ?>
    <?php
    $amounts = ['Bookings'=>$totals['tickets'], 'Parcels'=>$totals['parcels'], 'Luggage'=>$totals['luggage']];
    $other = round($totals['sales'] - array_sum($amounts), 2);
    if ($other) $amounts['Other income'] = $other;
    $amounts['Total collected'] = $totals['sales'];
    $mpesa = $totals['ticket_mpesa'] + $totals['parcel_mpesa'] + $totals['extra_mpesa'];
    $manual = round($totals['sales'] - $totals['cash'] - $mpesa, 2);
    ?>
    <div class="desk-values">
      <?php foreach ($amounts as $label=>$value): ?>
        <div><small><?= e($label) ?></small><strong>KES <?= number_format($value,2) ?></strong></div>
      <?php endforeach; ?>
    </div>
    <p>Cash KES <?= number_format($totals['cash'],2) ?> · M-Pesa KES <?= number_format($mpesa,2) ?>
      <?php if ($manual): ?> · Other payments KES <?= number_format($manual,2) ?><?php endif; ?>
    </p>
    <?php require __DIR__.'/confirmation.php'; ?>
  <?php else: ?>
    <?php $columns = FrontdeskReport::COLUMNS[$tab]; ?>
    <table class="admin-table">
      <thead><tr><?php foreach ($columns as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr><?php foreach ($columns as $key=>$label): ?>
            <td><?= $key === 'day' ? e($row['day']) : number_format($row[$key], $key === 'collected' ? 2 : 0) ?></td>
          <?php endforeach; ?></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="<?= count($columns) ?>"><?= $tab === 'online' ? 'No online approved tickets available.' : 'No activity for these dates.' ?></td></tr><?php endif; ?>
      </tbody>
      <tfoot><tr><?php foreach ($columns as $key=>$label): ?>
        <th><?= $key === 'day' ? 'Total' : number_format(array_sum(array_column($rows,$key)), $key === 'collected' ? 2 : 0) ?></th>
      <?php endforeach; ?></tr></tfoot>
    </table>
    <?php if ($tab === 'bookings'): ?>
      <p class="no-print"><a href="/admin/tickets">View all my tickets →</a></p>
    <?php elseif ($tab === 'parcels'): ?>
      <p class="no-print"><a href="/admin/parcels">View all my parcels →</a></p>
    <?php endif; ?>
  <?php endif; ?>
</section>
