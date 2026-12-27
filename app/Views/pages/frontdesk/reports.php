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
    <?php if (!empty($myBookings)): ?>
      <div class="admin-card-title" style="margin:16px 0 8px;">Per-booking breakdown (<?= count($myBookings) ?>)</div>
      <div style="overflow-x:auto;">
      <table class="admin-table">
        <thead><tr><th>Passenger</th><th>Route</th><th>Pickup</th><th>Dropoff</th><th>Bus</th><th>Travel Date</th><th>Seat</th><th>Amount</th><th>Payment</th><th></th></tr></thead>
        <tbody>
          <?php foreach ($myBookings as $b): ?>
            <tr>
              <td><?= e($b['passenger_name']) ?></td>
              <td><?= e($b['origin']) ?> &rsaquo; <?= e($b['destination']) ?></td>
              <td><?= e($b['pickup_point']) ?></td>
              <td><?= e($b['dropoff_point']) ?></td>
              <td><?= e($b['bus_name']) ?></td>
              <td><?= e(date('d M Y', strtotime($b['travel_date']))) ?></td>
              <td><?= e($b['seat_label'] ?: $b['seat_number']) ?></td>
              <td>KES <?= number_format($b['amount_paid'], 2) ?></td>
              <td><?= $b['payment_status'] === 'paid' ? '<span style="color:var(--admin-green); font-weight:700;">Paid</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Pending</span>' ?></td>
              <td><a href="/admin/receipt/ticket/<?= (int) $b['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <th colspan="7" style="text-align:right;">Total (<?= count($myBookings) ?>)</th>
            <th>KES <?= number_format(array_sum(array_column($myBookings,'amount_paid')), 2) ?></th>
            <th colspan="2"></th>
          </tr>
        </tfoot>
      </table>
      </div>
    <?php elseif (isset($myBookings)): ?>
      <p style="color:var(--admin-text-soft); font-size:0.85rem;">No bookings in this date range.</p>
    <?php endif; ?>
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
