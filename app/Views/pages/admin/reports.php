<?php
/**
 * @var string $tab, array $passengers, float $collected, float $collectedOnline, float $collectedOffice,
 * @var bool $canSeeRevenue, bool $canViewOfficeReports, array|null $revenue, array $customers, array $expenses, float $totalExpenses,
 * @var array $offices, array $officeList, array $staffReport, array $busReport, array $routeReport, array|null $selectedStaff, array $staffSales,
 * @var array $dailyStaffSales, array $parcelManifest, array $salesConfirmations, array $officeCategoryTotals, string $fromDate, string $toDate
 */
$tabs = [
    'bookings' => 'Bookings',
    'finance' => 'Finance',
    'customers' => 'Customers',
    'expenses' => 'Expenses',
    'offices' => 'Offices',
    'staff' => 'Frontdesk / Staff',
    'buses' => 'Buses',
    'routes' => 'Routes',
    'daily' => 'Daily User Sales',
    'parcels_manifest' => 'Parcel Manifest',
    'sales_collection' => 'Sales Collection',
];
?>
<div style="display:flex; gap:6px; margin-bottom:16px; flex-wrap:wrap;">
  <?php foreach ($tabs as $key => $label): ?>
    <?php
      $officeTabs = ['offices','staff','buses','routes','daily','parcels_manifest'];
      if ($key === 'sales_collection') {
        if (!in_array($_SESSION['admin_account_type'] ?? '', ['manager','admin','superadmin'], true)) continue;
      } elseif ($key !== 'bookings' && !$canSeeRevenue && !($canViewOfficeReports && in_array($key, $officeTabs, true))) continue;
    ?>
    <a href="/admin/reports?tab=<?= $key ?>" class="<?= $tab === $key ? 'admin-btn' : 'admin-logout' ?>" style="text-decoration:none; width:auto; display:inline-block; padding:8px 16px;"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($tab === 'bookings'): ?>

  <div class="admin-row admin-row-3" style="margin-bottom:20px;">
    <div class="admin-card admin-stat-hero">
      <div class="admin-card-title">Cash &amp; M-Pesa Collected</div>
      <div class="value">KES <?= money($collected) ?></div>
      <p>Confirmed payments only.</p>
    </div>
    <div class="admin-card admin-stat-hero">
      <div class="admin-card-title">Collected Online</div>
      <div class="value">KES <?= money($collectedOnline) ?></div>
      <p>Paid through the website.</p>
    </div>
    <div class="admin-card admin-stat-hero">
      <div class="admin-card-title">Collected at Office</div>
      <div class="value">KES <?= money($collectedOffice) ?></div>
      <p>Paid at the booking counter.</p>
    </div>
  </div>

  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Passenger</th><th>Route</th><th>Bus</th><th>Travel Date</th><th>Seat</th><th>Channel</th><th>Amount</th><th>Payment</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($passengers as $p): ?>
          <tr>
            <td><a href="/admin/bookings/trip/<?= (int) $p['trip_id'] ?>"><?= e($p['passenger_name']) ?></a></td>
            <td><?= e($p['origin']) ?> &rsaquo; <?= e($p['destination']) ?></td>
            <td><?= e($p['bus_name']) ?></td>
            <td><?= e(date('d M Y', strtotime($p['travel_date']))) ?></td>
            <td><?= e($p['seat_label'] ?? $p['seat_number']) ?></td>
            <td style="text-transform:capitalize;"><?= e($p['channel']) ?></td>
            <td>KES <?= money($p['amount_paid']) ?></td>
            <td><?= $p['payment_status'] === 'paid' ? '<span style="color:var(--admin-green); font-weight:700;">Paid</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Pending</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>

<?php elseif ($tab === 'finance' && $canSeeRevenue): ?>

  <div class="admin-card" style="margin-bottom:16px; display:flex; align-items:end; gap:10px; flex-wrap:wrap;">
    <form method="get" action="/admin/reports/finance.xlsx" style="display:flex; gap:10px; align-items:end;">
      <div class="field" style="margin:0;">
        <label>Daily Finance Report (Excel)</label>
        <input type="date" name="date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
      </div>
      <button type="submit" class="admin-btn">Download</button>
    </form>
  </div>

  <div class="admin-row admin-row-2" style="margin-bottom:20px;">
    <div class="admin-card">
      <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:4px;">Total Booked (paid + pending)</div>
      <div style="font-size:1.6rem; font-weight:800;">KES <?= money($revenue['total_booked']) ?></div>
    </div>
    <div class="admin-card">
      <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:4px;">Outstanding Balance</div>
      <div style="font-size:1.6rem; font-weight:800; color:var(--admin-orange);">KES <?= money($revenue['outstanding']) ?></div>
    </div>
  </div>

  <div class="admin-card-title" style="margin-bottom:8px;">By Route</div>
  <table class="admin-table" style="margin-bottom:22px;">
    <thead><tr><th>Route</th><th>Passengers</th><th>Collected</th></tr></thead>
    <tbody>
      <?php foreach ($revenue['by_route'] as $r): ?>
        <tr><td><?= e($r['origin']) ?> &rsaquo; <?= e($r['destination']) ?></td><td><?= (int) $r['passengers'] ?></td><td>KES <?= money($r['collected']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <div class="admin-card-title" style="margin-bottom:8px;">By Payment Method</div>
  <table class="admin-table">
    <thead><tr><th>Method</th><th>Count</th><th>Collected</th></tr></thead>
    <tbody>
      <?php foreach ($revenue['by_method'] as $m): ?>
        <tr><td style="text-transform:capitalize;"><?= e($m['payment_method']) ?></td><td><?= (int) $m['count'] ?></td><td>KES <?= money($m['collected']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'customers' && $canSeeRevenue): ?>

  <table class="admin-table">
    <thead><tr><th>Name</th><th>Phone</th><th>Trips</th><th>Total Spent</th><th>Last Trip</th></tr></thead>
    <tbody>
      <?php foreach ($customers as $c): ?>
        <tr>
          <td><?= e($c['passenger_name']) ?></td>
          <td><?= e($c['phone'] ?: '—') ?></td>
          <td><?= (int) $c['trips'] ?></td>
          <td>KES <?= money($c['total_spent']) ?></td>
          <td><?= e(date('d M Y', strtotime($c['last_trip']))) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($customers)): ?>
        <tr><td colspan="5" style="color:var(--admin-text-soft);">No customers yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'expenses' && $canSeeRevenue): ?>

  <div class="admin-card" style="margin-bottom:20px;">
    <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:4px;">Total Expenses Logged</div>
    <div style="font-size:1.6rem; font-weight:800; color:var(--admin-red, #d33);">KES <?= money($totalExpenses) ?></div>
  </div>

  <table class="admin-table" style="margin-bottom:20px;">
    <thead><tr><th>Date</th><th>Office</th><th>Category</th><th>Description</th><th>Amount</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($expenses as $x): ?>
        <tr>
          <td><?= e(date('d M Y', strtotime($x['expense_date']))) ?></td>
          <td><?= e($x['office_name'] ?? '—') ?></td>
          <td><?= e($x['category']) ?></td>
          <td><?= e($x['description'] ?: '—') ?></td>
          <td>KES <?= money($x['amount']) ?></td>
          <td>
            <form method="post" action="/admin/expenses/<?= (int) $x['id'] ?>/delete" onsubmit="return confirm('Delete this expense?');">
              <?= csrf_field() ?>
              <button type="submit" style="background:none; border:none; padding:0; color:var(--admin-red, #d33); text-decoration:underline; cursor:pointer; font-size:inherit;">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($expenses)): ?>
        <tr><td colspan="6" style="color:var(--admin-text-soft);">No expenses logged yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="admin-card" style="max-width:560px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Log an Expense</div>
    <form method="post" action="/admin/expenses">
      <?= csrf_field() ?>
      <div class="admin-row admin-row-2b">
        <div class="field">
          <label>Office</label>
          <select name="office_id">
            <option value="">— General —</option>
            <?php foreach ($officeList as $office): ?>
              <option value="<?= (int) $office['id'] ?>"><?= e($office['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Category</label>
          <input type="text" name="category" placeholder="e.g. Fuel" required>
        </div>
      </div>
      <div class="field" style="margin-bottom:16px;">
        <label>Description (optional)</label>
        <input type="text" name="description">
      </div>
      <div class="admin-row admin-row-2b">
        <div class="field">
          <label>Amount (KES)</label>
          <input type="number" step="1" min="0" name="amount" required>
        </div>
        <div class="field">
          <label>Date</label>
          <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
        </div>
      </div>
      <button type="submit" class="admin-btn">Log Expense</button>
    </form>
  </div>

<?php elseif ($tab === 'offices' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <table class="admin-table">
    <thead><tr><th>Office</th><th>Passengers</th><th>Collected</th><th>Expenses</th><th>Net</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($offices as $o): ?>
        <tr>
          <td><?= e($o['office_name']) ?></td>
          <td><?= (int) $o['passengers'] ?></td>
          <td>KES <?= money($o['collected']) ?></td>
          <td>KES <?= money($o['expenses']) ?></td>
          <td>KES <?= money($o['collected'] - $o['expenses']) ?></td>
          <td><a href="/admin/offices/<?= (int) $o['id'] ?>">Open dashboard</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($offices)): ?>
        <tr><td colspan="6" style="color:var(--admin-text-soft);">No offices yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'staff' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <table class="admin-table">
    <thead><tr><th>Staff / Frontdesk</th><th>Office</th><th>Office Bookings</th><th>Collected</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($staffReport as $staff): ?>
        <tr>
          <td><?= e($staff['name']) ?></td>
          <td><?= e($staff['office_name'] ?: 'Not assigned') ?></td>
          <td><?= (int) $staff['bookings'] ?></td>
          <td>KES <?= money($staff['collected']) ?></td>
          <td><a class="admin-btn" style="padding:5px 10px; font-size:0.78rem;" href="/admin/reports?tab=staff&amp;staff_id=<?= (int) $staff['id'] ?>">View sales</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($staffReport)): ?>
        <tr><td colspan="5" style="color:var(--admin-text-soft);">No staff report data yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

  <?php if (!empty($selectedStaff)): ?>
    <div class="admin-card" style="margin-top:16px;">
      <div class="admin-card-title" style="margin-bottom:12px;">
        <?= e($selectedStaff['name']) ?> — Individual Sales
        <span style="font-weight:400; color:var(--admin-text-soft);">(<?= e($selectedStaff['office_name'] ?: 'No office') ?>)</span>
      </div>
      <table class="admin-table">
        <thead><tr><th>Passenger</th><th>Route</th><th>Travel Date</th><th>Seat</th><th>Amount</th><th>Paid</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($staffSales as $sale): ?>
            <tr>
              <td><?= e($sale['passenger_name']) ?></td>
              <td><?= e($sale['origin']) ?> &rsaquo; <?= e($sale['destination']) ?></td>
              <td><?= e(date('d M Y', strtotime($sale['travel_date']))) ?></td>
              <td><?= e($sale['seat_label'] ?: '—') ?></td>
              <td>KES <?= money($sale['amount']) ?></td>
              <td>KES <?= money($sale['amount_paid']) ?></td>
              <td><?= e(ucwords($sale['payment_status'])) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($staffSales)): ?>
            <tr><td colspan="7" style="color:var(--admin-text-soft);">No office bookings recorded for this frontdesk account.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

<?php elseif ($tab === 'buses' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <table class="admin-table">
    <thead><tr><th>Bus</th><th>Plate Number</th><th>Trips</th><th>Passengers</th><th>Collected</th></tr></thead>
    <tbody>
      <?php foreach ($busReport as $bus): ?>
        <tr>
          <td><?= e($bus['name']) ?></td>
          <td><?= e($bus['plate_number']) ?></td>
          <td><?= (int) $bus['trips'] ?></td>
          <td><?= (int) $bus['passengers'] ?></td>
          <td>KES <?= money($bus['collected']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($busReport)): ?>
        <tr><td colspan="5" style="color:var(--admin-text-soft);">No bus report data yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'routes' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <table class="admin-table">
    <thead><tr><th>Route</th><th>Full Fare</th><th>Passengers</th><th>Collected</th></tr></thead>
    <tbody>
      <?php foreach ($routeReport as $route): ?>
        <tr>
          <td><?= e($route['origin']) ?> &rsaquo; <?= e($route['destination']) ?></td>
          <td>KES <?= money($route['price']) ?></td>
          <td><?= (int) $route['passengers'] ?></td>
          <td>KES <?= money($route['collected']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($routeReport)): ?>
        <tr><td colspan="4" style="color:var(--admin-text-soft);">No route report data yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'daily' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <div class="admin-card report-filter-card" style="margin-bottom:16px;">
    <form method="get" action="/admin/reports" class="report-filter-form">
      <input type="hidden" name="tab" value="daily">
      <div class="field"><label>From Date</label><input type="date" name="from" value="<?= e($fromDate) ?>"></div>
      <div class="field"><label>To Date</label><input type="date" name="to" value="<?= e($toDate) ?>"></div>
      <?php if ($canSeeRevenue): ?>
        <div class="field"><label>Select staff</label>
          <select name="staff_id_report">
            <option value="0">All frontdesk users</option>
            <?php foreach ($staffReport as $staff): ?>
              <option value="<?= (int) $staff['id'] ?>" <?= (int) ($reportStaffId ?? 0) === (int) $staff['id'] ? 'selected' : '' ?>><?= e($staff['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <button type="submit" class="admin-btn">Search</button>
      <a class="admin-logout" style="width:auto;" href="/admin/reports/daily.csv?from=<?= e($fromDate) ?>&amp;to=<?= e($toDate) ?>&amp;staff_id=<?= (int) ($reportStaffId ?? 0) ?>&amp;office_id=<?= (int) ($reportOfficeId ?? 0) ?>">Export CSV</a>
      <button type="button" class="admin-logout" style="width:auto;" onclick="window.print()">Print</button>
    </form>
  </div>

  <div class="report-print-heading">
    <strong>Daily User Sales Report</strong>
    <span>Printed by: <?= e($_SESSION['admin_name'] ?? 'Admin') ?> &middot; <?= e(date('d M Y', strtotime($fromDate))) ?> to <?= e(date('d M Y', strtotime($toDate))) ?></span>
  </div>
  <div class="daily-sales-grid" style="margin-bottom:14px;">
    <table class="admin-table report-matrix">
      <thead><tr><th>Office</th><th>Nairobi</th><th>Marsabit</th><th>Biashara Street</th><th>Online</th><th>Total Sales</th></tr></thead>
      <tbody>
        <?php $officeGrand=0; foreach ($officeCategoryTotals as $officeTotal): ?>
          <?php
            $nairobi = $officeTotal['categories']['nairobi'];
            $marsabit = $officeTotal['categories']['marsabit'];
            $biashara = $officeTotal['categories']['biashara'];
            $online = $officeTotal['categories']['online'];
            $nairobiTotal = $nairobi['ticket_sales'] + $nairobi['parcel_sales'];
            $marsabitTotal = $marsabit['ticket_sales'] + $marsabit['parcel_sales'];
            $biasharaTotal = $biashara['ticket_sales'] + $biashara['parcel_sales'];
            $onlineTotal = $online['ticket_sales'] + $online['parcel_sales'];
            $officeTotalValue = $nairobiTotal + $marsabitTotal + $biasharaTotal + $onlineTotal;
            $officeGrand += $officeTotalValue;
          ?>
          <tr>
            <td><strong><?= e($officeTotal['name']) ?></strong></td>
            <td>KES <?= money($nairobiTotal) ?></td>
            <td>KES <?= money($marsabitTotal) ?></td>
            <td>KES <?= money($biasharaTotal) ?></td>
            <td>KES <?= money($onlineTotal) ?></td>
            <td><strong>KES <?= money($officeTotalValue) ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($officeCategoryTotals)): ?>
          <tr><td colspan="6" style="color:var(--admin-text-soft);">No office sales found.</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot><tr><th colspan="5">Grand Total</th><th>KES <?= money($officeGrand) ?></th></tr></tfoot>
    </table>
  </div>
  <div class="daily-sales-grid">
    <table class="admin-table report-matrix">
      <thead>
        <tr><th>User</th><th>Office</th><th>Ticket Sales</th><th>Ticket Count</th><th>Parcel Sales</th><th>Parcel Count</th><th>Grand Total</th></tr>
      </thead>
      <tbody>
        <?php $ticketGrand=0; $parcelGrand=0; $ticketCount=0; $parcelCount=0; foreach ($dailyStaffSales as $row): ?>
          <?php $ticketGrand += $row['ticket_sales']; $parcelGrand += $row['parcel_sales']; $ticketCount += $row['ticket_count']; $parcelCount += $row['parcel_count']; ?>
          <tr>
            <td><strong><?= e($row['name']) ?></strong></td>
            <td><?= e($row['office_name']) ?></td>
            <td>KES <?= money($row['ticket_sales']) ?></td>
            <td><?= (int) $row['ticket_count'] ?></td>
            <td>KES <?= money($row['parcel_sales']) ?></td>
            <td><?= (int) $row['parcel_count'] ?></td>
            <td><strong>KES <?= money($row['ticket_sales'] + $row['parcel_sales']) ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($dailyStaffSales)): ?>
          <tr><td colspan="7" style="color:var(--admin-text-soft);">No staff sales found for this date range.</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr><th colspan="2">Totals</th><th>KES <?= money($ticketGrand) ?></th><th><?= $ticketCount ?></th><th>KES <?= money($parcelGrand) ?></th><th><?= $parcelCount ?></th><th>KES <?= money($ticketGrand + $parcelGrand) ?></th></tr>
      </tfoot>
    </table>
  </div>

<?php elseif ($tab === 'parcels_manifest' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <div class="admin-card report-filter-card" style="margin-bottom:16px;">
    <form method="get" action="/admin/reports" class="report-filter-form">
      <input type="hidden" name="tab" value="parcels_manifest">
      <div class="field"><label>From Date</label><input type="date" name="from" value="<?= e($fromDate) ?>"></div>
      <div class="field"><label>To Date</label><input type="date" name="to" value="<?= e($toDate) ?>"></div>
      <?php if ($canSeeRevenue): ?>
        <div class="field"><label>Office</label>
          <select name="office_id_report">
            <option value="0">All offices</option>
            <?php foreach ($officeList as $office): ?>
              <option value="<?= (int) $office['id'] ?>" <?= (int) ($reportOfficeId ?? 0) === (int) $office['id'] ? 'selected' : '' ?>><?= e($office['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field"><label>Recorded by</label>
          <select name="staff_id_report">
            <option value="0">All staff</option>
            <?php foreach ($staffReport as $staff): ?>
              <option value="<?= (int) $staff['id'] ?>" <?= (int) ($reportStaffId ?? 0) === (int) $staff['id'] ? 'selected' : '' ?>><?= e($staff['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <button type="submit" class="admin-btn">Search</button>
      <button type="button" class="admin-logout" style="width:auto;" onclick="window.print()">Print Manifest</button>
    </form>
  </div>

  <div class="report-print-heading">
    <strong>Parcel Manifest Report</strong>
    <span><?= e(date('d M Y', strtotime($fromDate))) ?> to <?= e(date('d M Y', strtotime($toDate))) ?></span>
  </div>
  <div style="overflow-x:auto;">
    <table class="admin-table report-matrix">
      <thead><tr><th>Parcel Code</th><th>Date</th><th>Sender</th><th>Origin</th><th>Recipient</th><th>Destination</th><th>Item</th><th>Cost</th><th>Paid</th><th>Status</th><th>Recorded By</th></tr></thead>
      <tbody>
        <?php $manifestCost=0; $manifestPaid=0; foreach ($parcelManifest as $parcel): ?>
          <?php $manifestCost += (float) $parcel['cost']; $manifestPaid += (float) $parcel['amount_paid']; ?>
          <tr>
            <td><strong><?= e($parcel['parcel_code']) ?></strong></td>
            <td><?= e(date('d M Y', strtotime($parcel['created_at']))) ?></td>
            <td><?= e($parcel['sender_name']) ?><br><small><?= e($parcel['sender_phone']) ?></small></td>
            <td><?= e($parcel['origin_office_name'] ?: $parcel['origin']) ?></td>
            <td><?= e($parcel['recipient_name']) ?><br><small><?= e($parcel['recipient_phone']) ?></small></td>
            <td><?= e($parcel['destination']) ?></td>
            <td><?= e($parcel['item_name']) ?></td>
            <td>KES <?= money($parcel['cost']) ?></td>
            <td>KES <?= money($parcel['amount_paid']) ?></td>
            <td><?= e(ucwords(str_replace('_',' ', $parcel['status']))) ?></td>
            <td><?= e($parcel['recorded_by_name'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($parcelManifest)): ?>
          <tr><td colspan="11" style="color:var(--admin-text-soft);">No parcels found for this date range.</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot><tr><th colspan="7">Totals</th><th>KES <?= money($manifestCost) ?></th><th>KES <?= money($manifestPaid) ?></th><th colspan="2"></th></tr></tfoot>
    </table>
  </div>

<?php elseif ($tab === 'sales_collection' && in_array($_SESSION['admin_account_type'] ?? '', ['manager','admin','superadmin'], true)): ?>

  <div class="admin-card">
    <div class="admin-card-title" style="margin-bottom:12px;">Frontdesk Sales Collection</div>
    <?php
      $confirmationByStaffDate = [];
      foreach ($salesConfirmations as $confirmation) {
        $confirmationByStaffDate[(int) $confirmation['staff_id'] . ':' . $confirmation['sale_date']] = $confirmation;
      }
    ?>
    <?php if (empty($dailyStaffSales) && empty($salesConfirmations)): ?>
      <p style="color:var(--admin-text-soft);">No frontdesk sales to collect.</p>
    <?php else: ?>
      <div style="overflow-x:auto;">
        <table class="admin-table report-matrix">
          <thead><tr><th>Date</th><th>Frontdesk</th><th>Office</th><th>Ticket Sales</th><th>Parcel Sales</th><th>Total Sales</th><th>Confirmation</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($dailyStaffSales as $liveRow): ?>
              <?php
                $saleDate = $toDate;
                $key = (int) $liveRow['staff_id'] . ':' . $saleDate;
                $confirmation = $confirmationByStaffDate[$key] ?? null;
                $grand = $liveRow['ticket_sales'] + $liveRow['parcel_sales'];
              ?>
              <?php if ($grand <= 0) continue; ?>
              <tr>
                <td><?= e(date('d M Y', strtotime($saleDate))) ?></td>
                <td><strong><?= e($liveRow['name']) ?></strong></td>
                <td><?= e($liveRow['office_name']) ?></td>
                <td>KES <?= money($liveRow['ticket_sales']) ?></td>
                <td>KES <?= money($liveRow['parcel_sales']) ?></td>
                <td><strong>KES <?= money($grand) ?></strong></td>
                <td><?= $confirmation ? '<span style="color:var(--admin-green); font-weight:700;">Confirmed</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Not confirmed</span>' ?></td>
                <td><?= $confirmation && $confirmation['status'] === 'collected' ? '<span style="color:var(--admin-green); font-weight:700;">Collected</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Awaiting Collection</span>' ?></td>
                <td>
                  <?php if (!$confirmation || $confirmation['status'] !== 'collected'): ?>
                    <form method="post" action="/admin/reports/sales/staff/<?= (int) $liveRow['staff_id'] ?>/collect" onsubmit="return confirm('Collect KES <?= money($grand) ?> from <?= e($liveRow['name']) ?>?');">
                      <?= csrf_field() ?>
                      <input type="hidden" name="sale_date" value="<?= e($saleDate) ?>">
                      <button type="submit" class="admin-btn" style="padding:5px 10px;">Collect Payment</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php foreach ($salesConfirmations as $confirmation): ?>
              <?php
                $alreadyShown = false;
                foreach ($dailyStaffSales as $liveRow) {
                  if ((int) $liveRow['staff_id'] === (int) $confirmation['staff_id'] && $toDate === $confirmation['sale_date']) $alreadyShown = true;
                }
                if ($alreadyShown) continue;
              ?>
              <tr>
                <td><?= e(date('d M Y', strtotime($confirmation['sale_date']))) ?></td>
                <td><?= e($confirmation['staff_name']) ?></td>
                <td><?= e($confirmation['office_name'] ?: 'Not assigned') ?></td>
                <td>KES <?= money($confirmation['ticket_sales']) ?></td>
                <td>KES <?= money($confirmation['parcel_sales']) ?></td>
                <td><strong>KES <?= money($confirmation['grand_total']) ?></strong></td>
                <td><?= $confirmation['status'] === 'collected' ? '<span style="color:var(--admin-green); font-weight:700;">Collected</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Awaiting Collection</span>' ?></td>
                <td><?= e($confirmation['collected_by_name'] ?: '—') ?></td>
                <td>
                  <?php if ($confirmation['status'] === 'pending_collection'): ?>
                    <form method="post" action="/admin/reports/sales/<?= (int) $confirmation['id'] ?>/collect" onsubmit="return confirm('Confirm that KES <?= money($confirmation['grand_total']) ?> was collected?');">
                      <?= csrf_field() ?>
                      <button type="submit" class="admin-btn" style="padding:5px 10px;">Collect Payment</button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

<?php endif; ?>
