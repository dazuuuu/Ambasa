<?php
use App\Services\UserSales;

$columns = $payments ? UserSales::DAILY : UserSales::SALES;
$title = $payments ? 'Daily user payments' : 'Daily user sales';
$dates = date('M. j, Y', strtotime($fromDate));
if ($toDate !== $fromDate) $dates .= ' – ' . date('M. j, Y', strtotime($toDate));
$exportQuery = http_build_query([
    'tab' => $tab ?? 'daily',
    'from' => $fromDate, 'to' => $toDate, 'staff_id' => $reportStaffId, 'office_id' => $reportOfficeId,
    'channel' => $onlineOnly ? 'online' : 'office', 'view' => $payments ? 'payments' : 'sales',
]);
$switchQuery = http_build_query([
    'tab' => $tab, 'from' => $fromDate, 'to' => $toDate, 'staff_id_report' => $reportStaffId,
    'office_id_report' => $onlineOnly ? 'online' : $reportOfficeId, 'view' => $payments ? 'sales' : 'payments',
]);
$renderCells = static function (array $row) use ($columns): void {
    foreach ($columns as $key => $label) {
        $value = $row[$key];
        echo '<td>' . number_format($value, (float) $value == (int) $value ? 0 : 2) . '</td>';
    }
};
?>
<section class="sales-sheet">
  <div class="sales-tools report-filter-card">
    <div class="sales-heading">
      <div><h2><?= $title ?></h2><p><?= ($tab ?? 'daily') === 'daily' ? 'Includes personal totals retained after cleanup.' : 'Current financial records only.' ?></p></div>
      <div class="sales-actions">
        <button type="button" onclick="window.print()">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6z"/></svg>Print
        </button>
        <a href="/admin/reports/daily.csv?<?= e($exportQuery) ?>">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H5v18h14V8l-5-5v5h5M12 10v8m-3-3 3 3 3-3"/></svg>Export
        </a>
      </div>
    </div>
    <form method="get" action="/admin/reports">
      <input type="hidden" name="tab" value="<?= e($tab) ?>">
      <input type="hidden" name="view" value="<?= $payments ? 'payments' : 'sales' ?>">
      <div class="sales-fields">
        <label>From Date<input required type="date" name="from" value="<?= e($fromDate) ?>"></label>
        <label>To Date<input required type="date" name="to" value="<?= e($toDate) ?>"></label>
        <label>Currency<select name="currency"><option value="KES">Kenyan Shilling (KES)</option></select></label>
        <label>Select a user<select name="staff_id_report" onchange="if (this.value !== '0' && this.form.office_id_report.value === 'online') this.form.office_id_report.selectedIndex = 0">
          <option value="0">All</option>
          <?php foreach ($staffReport as $staff): ?>
            <option value="<?= (int) $staff['id'] ?>" <?= (int) $staff['id'] === $reportStaffId ? 'selected' : '' ?>><?= e($staff['name']) ?></option>
          <?php endforeach; ?>
        </select></label>
        <label>Branch<select name="office_id_report" onchange="if (this.value === 'online') this.form.staff_id_report.value = '0'">
          <?php if (!$canViewOfficeReports): ?><option value="0">All</option><?php endif; ?>
          <?= office_options($officeList, $onlineOnly ? null : $reportOfficeId) ?>
          <option value="online" <?= $onlineOnly ? 'selected' : '' ?>>Online</option>
        </select></label>
      </div>
      <button type="submit">Search</button>
      <a class="sales-month" href="/admin/reports?<?= e(http_build_query([
          'tab' => $tab, 'from' => date('Y-m-01'), 'to' => date('Y-m-d'),
          'view' => $payments ? 'payments' : 'sales', 'staff_id_report' => $reportStaffId,
          'office_id_report' => $onlineOnly ? 'online' : $reportOfficeId,
      ])) ?>">This month</a>
    </form>
  </div>
  <div class="sales-meta">
    <span>Printed By: <?= e($_SESSION['admin_name'] ?? 'Admin') ?></span>
    <span>Daily <?= $payments ? 'Payments' : 'Sales' ?>: <?= e($dates) ?></span>
  </div>
  <?php if (!$userSales['locations']): ?>
    <p class="sales-empty">No users match these filters.</p>
  <?php endif; ?>
  <?php foreach ($userSales['locations'] as $location): ?>
    <section class="sales-location">
      <h3><?= e($location['title']) ?></h3>
      <?php foreach ($location['offices'] as $id => $officeName): ?>
        <?php if ($officeName !== null): ?><h4><?= e($officeName) ?></h4><?php endif; ?>
        <div class="sales-scroll" tabindex="0" role="region" aria-label="<?= e($officeName ?? $location['title']) ?>">
          <table aria-label="<?= e($location['title'].' '.($officeName ?? '').' '.$title) ?> in KES">
            <thead><tr><th scope="col">User</th>
              <?php foreach ($columns as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
              <?php foreach ($userSales['groups'][$id] as $row): ?>
                <tr><th scope="row"><?= e($row['name']) ?></th><?php $renderCells($row); ?></tr>
              <?php endforeach; ?>
              <?php if (!$userSales['groups'][$id]): ?>
                <tr><td colspan="<?= count($columns)+1 ?>">No users assigned.</td></tr>
              <?php endif; ?>
              <tr class="sales-band"><th scope="row">Sub-Totals</th><?php $renderCells($userSales['subtotals'][$id]); ?></tr>
            </tbody>
            <?php if ($id === array_key_last($userSales['groups'])): ?>
              <tfoot id="daily-totals"><tr><th scope="row">Grand Total</th><?php $renderCells($userSales['totals']); ?></tr></tfoot>
            <?php endif; ?>
          </table>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</section>
<div class="sales-links report-filter-card">
  <?php if ($userSales['groups']): ?><label><input type="checkbox" checked onchange="document.getElementById('daily-totals').hidden = !this.checked"> Show totals</label><?php endif; ?>
  <a href="/admin/reports?<?= e($switchQuery) ?>"><?= $payments ? 'View daily user sales' : 'View M-Pesa and cash breakdown' ?></a>
</div>
<?php if (!$payments): ?>
  <p class="sales-info">Seat Transfer counts transfers without adding a fare.</p>
<?php endif; ?>
<?php if (isset($dailyBookings)): ?>
  <div class="admin-card" style="margin-top:16px;">
    <div class="admin-card-title" style="margin-bottom:10px;">Per-booking breakdown</div>
    <?php if (empty($dailyBookings['office']) && empty($dailyBookings['online'])): ?>
      <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings match these filters.</p>
    <?php endif; ?>
    <?php foreach ($dailyBookings['office'] as $officeName => $agents): ?>
      <div class="admin-card-title" style="font-size:.95rem;margin:16px 0 8px;"><?= e($officeName) ?></div>
      <?php foreach ($agents as $agentName => $rows): ?>
        <div style="font-size:.82rem;font-weight:700;color:var(--admin-text-soft);text-transform:uppercase;letter-spacing:.04em;margin:10px 0 6px;"><?= e($agentName) ?> (<?= count($rows) ?>)</div>
        <div style="overflow-x:auto;">
        <table class="admin-table" style="margin:0 0 10px;">
          <thead><tr><th>Passenger</th><th>Route</th><th>Pickup</th><th>Dropoff</th><th>Bus</th><th>Travel Date</th><th>Seat</th><th>Amount</th><th>Payment</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $b): ?>
              <tr>
                <td><?= e($b['passenger_name']) ?></td>
                <td><?= e($b['origin']) ?> &rsaquo; <?= e($b['destination']) ?></td>
                <td><?= e($b['pickup_point']) ?></td>
                <td><?= e($b['dropoff_point']) ?></td>
                <td><?= e($b['bus_name']) ?></td>
                <td><?= e(date('d M Y', strtotime($b['travel_date']))) ?></td>
                <td><?= e($b['seat_label'] ?: $b['seat_number']) ?></td>
                <td>KES <?= money($b['amount_paid']) ?></td>
                <td><?= $b['payment_status'] === 'paid' ? '<span style="color:var(--admin-green); font-weight:700;">Paid</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Pending</span>' ?></td>
                <td><a href="/admin/receipt/ticket/<?= (int) $b['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <th colspan="7" style="text-align:right;">Total (<?= count($rows) ?>)</th>
              <th>KES <?= money(array_sum(array_column($rows,'amount_paid'))) ?></th>
              <th colspan="2"></th>
            </tr>
          </tfoot>
        </table>
        </div>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <?php if (!empty($dailyBookings['online'])): ?>
      <div class="admin-card-title" style="font-size:.95rem;margin:16px 0 8px;">Online</div>
      <?php foreach ($dailyBookings['online'] as $route => $rows): ?>
        <div style="font-size:.82rem;font-weight:700;color:var(--admin-text-soft);text-transform:uppercase;letter-spacing:.04em;margin:10px 0 6px;"><?= e($route) ?> (<?= count($rows) ?>)</div>
        <div style="overflow-x:auto;">
        <table class="admin-table" style="margin:0 0 10px;">
          <thead><tr><th>Passenger</th><th>Pickup</th><th>Dropoff</th><th>Bus</th><th>Travel Date</th><th>Seat</th><th>Amount</th><th>Payment</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($rows as $b): ?>
              <tr>
                <td><?= e($b['passenger_name']) ?></td>
                <td><?= e($b['pickup_point']) ?></td>
                <td><?= e($b['dropoff_point']) ?></td>
                <td><?= e($b['bus_name']) ?></td>
                <td><?= e(date('d M Y', strtotime($b['travel_date']))) ?></td>
                <td><?= e($b['seat_label'] ?: $b['seat_number']) ?></td>
                <td>KES <?= money($b['amount_paid']) ?></td>
                <td><?= $b['payment_status'] === 'paid' ? '<span style="color:var(--admin-green); font-weight:700;">Paid</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Pending</span>' ?></td>
                <td><a href="/admin/receipt/ticket/<?= (int) $b['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <th colspan="6" style="text-align:right;">Total (<?= count($rows) ?>)</th>
              <th>KES <?= money(array_sum(array_column($rows,'amount_paid'))) ?></th>
              <th colspan="2"></th>
            </tr>
          </tfoot>
        </table>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
