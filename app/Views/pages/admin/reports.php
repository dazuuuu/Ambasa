<?php
/**
 * @var string $tab, array $passengers, float $collected, float $collectedOnline, float $collectedOffice,
 * @var bool $canSeeRevenue, bool $canViewOfficeReports, array|null $revenue, array $customers, array $customerBookings, array $expenses, float $totalExpenses,
 * @var array $offices, array $officeList, array $staffReport, array $busReport, array $routeReport, array|null $selectedStaff, int $staffIdRequested, array $staffSales,
 * @var array $dailyStaffSales, array $parcelManifest, array $salesConfirmations, array $userSales, string $fromDate, string $toDate
 */
$tabs = [
    'bookings' => 'Bookings',
    'finance' => 'Finance',
    'customers' => 'Customers',
    'expenses' => 'Expense history',
    'offices' => 'Offices',
    'staff' => 'Frontdesk / Staff',
    'buses' => 'Buses',
    'routes' => 'Routes',
    'daily' => 'Daily User Sales',
    'parcels_manifest' => 'Parcel Manifest',
    'sales_collection' => 'Sales Collection',
];
?>
<style>
.reports-page{background:#fff;color:#111;border-radius:10px;padding:28px 30px;border:1px solid var(--admin-border);font-variant-numeric:tabular-nums}
.reports-page .rp-head{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;margin-bottom:6px}
.reports-page .rp-head h1{margin:0;font-size:1.5rem;letter-spacing:.02em;font-weight:800}
.reports-page .rp-head .currency{font-size:.84rem;color:#444}
.reports-page .rp-export{display:flex;gap:8px;margin:10px 0 18px;flex-wrap:wrap}
.reports-page .rp-export button,.reports-page .rp-export a{border:1px solid #111;background:#111;color:#fff;border-radius:6px;padding:8px 16px;font:inherit;font-size:.82rem;font-weight:600;cursor:pointer;text-decoration:none}
.reports-page .rp-export button.secondary,.reports-page .rp-export a.secondary{background:#fff;color:#111}
.report-filter-card{display:flex;gap:6px;margin-bottom:16px;flex-wrap:wrap}
.reports-page .report-filter-card a.admin-btn,.reports-page .report-filter-card a.admin-logout{border-radius:6px;font-weight:600;font-size:.84rem}
.reports-page .report-filter-card a.admin-btn{background:#111;border-color:#111}
.reports-page .report-filter-card a.admin-logout{background:#fff;border:1px solid #ccc;color:#111}
.reports-page table.admin-table,.reports-page table{border-collapse:collapse;width:100%;font-size:.8rem}
.reports-page table.admin-table th,.reports-page table th{background:#eaeaea;color:#111;font-weight:700;text-align:left;padding:9px 10px;border:1px solid #ccc}
.reports-page table.admin-table td,.reports-page table td{padding:8px 10px;border:1px solid #ddd}
.reports-page table.admin-table tbody tr:nth-child(even),.reports-page table tbody tr:nth-child(even){background:#fafafa}
.reports-page table tfoot th,.reports-page tr.rp-total td,.reports-page tr.rp-total th{background:#eee;font-weight:700}
.reports-page .admin-card{background:#fff;border:1px solid #ccc;border-radius:8px}
@media print{.reports-page .rp-export,.reports-page .report-filter-card,.reports-page form{display:none}}
</style>
<div class="reports-page">
<div class="rp-head">
  <div><h1>REPORTS</h1><p class="sub" style="margin:4px 0 0;font-size:.84rem;color:#666;"><?= e($tabs[$tab] ?? 'Reports') ?></p></div>
  <div class="currency">Currency: KES</div>
</div>
<div class="rp-export">
  <button type="button" class="secondary" onclick="window.print()">Print / Save as PDF</button>
  <button type="button" onclick="rpExportExcel()">Download Excel</button>
</div>
<div class="report-filter-card">
  <?php foreach ($tabs as $key => $label): ?>
    <?php
      $officeTabs = ['expenses','offices','staff','buses','routes','daily','parcels_manifest'];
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

  <?= component('shared/destination-breakdown', ['breakdown' => $destinationBreakdown]) ?>

  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No bookings yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Passenger</th><th>Route</th><th>Bus</th><th>Travel Date</th><th>Seat</th><th>Channel</th><th>Amount</th><th>Payment</th><th></th>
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
            <td><a href="/admin/receipt/ticket/<?= (int) $p['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
          </tr>
        <?php endforeach; ?>
        <tr class="rp-total"><td colspan="6">Total</td><td>KES <?= money(array_sum(array_column($passengers, 'amount_paid'))) ?></td><td colspan="2"></td></tr>
      </tbody>
    </table>
    </div>
  <?php endif; ?>

<?php elseif ($tab === 'finance' && $canSeeRevenue): ?>

  <div class="admin-card report-filter-card" style="margin-bottom:16px; display:flex; align-items:end; gap:10px; flex-wrap:wrap;">
    <form method="get" action="/admin/reports/finance.xlsx" style="display:flex; flex-wrap:wrap; gap:10px; align-items:end;">
      <div class="field" style="margin:0;">
        <label>Daily Finance Report (Excel)</label>
        <input type="date" name="date" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>">
      </div>
      <button type="submit" class="admin-btn">Download</button>
    </form>
  </div>

  <?php if (!$canViewOfficeReports): ?>
  <div class="admin-row admin-row-2 report-filter-card" style="margin-bottom:20px;">
    <div class="admin-card">
      <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:4px;">Total Booked (all dates, paid + pending)</div>
      <div style="font-size:1.6rem; font-weight:800;">KES <?= money($revenue['total_booked']) ?></div>
    </div>
    <div class="admin-card">
      <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:4px;">Outstanding Balance (all dates)</div>
      <div style="font-size:1.6rem; font-weight:800; color:var(--admin-orange);">KES <?= money($revenue['outstanding']) ?></div>
    </div>
  </div>

  <?php endif; ?>
  <div class="daily-report">
    <?php (static function (array $data) {
        extract($data, EXTR_SKIP);
        require __DIR__.'/daily-sales.php';
    })($financeDaily); ?>
    <?php if ($ledger) require __DIR__."/expense-ledger.php"; ?>
  </div>

  <div class="admin-card-title report-filter-card" style="margin-bottom:8px;">By Payment Method (all dates)</div>
  <table class="admin-table report-filter-card">
    <thead><tr><th>Method</th><th>Count</th><th>Collected</th></tr></thead>
    <tbody>
      <?php foreach ($revenue['by_method'] as $m): ?>
        <tr><td style="text-transform:capitalize;"><?= e($m['payment_method']) ?></td><td><?= (int) $m['count'] ?></td><td>KES <?= money($m['collected']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'customers' && $canSeeRevenue): ?>

  <?php if (empty($customers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No customers yet.</p>
  <?php else: ?>
    <table class="admin-table" style="margin-bottom:18px;">
      <thead><tr><th>Customers</th><th>Total trips</th><th>Total spent</th></tr></thead>
      <tbody>
        <tr class="rp-total">
          <td><?= count($customers) ?></td>
          <td><?= (int) array_sum(array_column($customers, 'trips')) ?></td>
          <td>KES <?= money(array_sum(array_column($customers, 'total_spent'))) ?></td>
        </tr>
      </tbody>
    </table>
  <?php endif; ?>
  <?php foreach ($customers as $c): $bookings = $customerBookings[$c['passenger_name'].'|'.$c['phone']] ?? []; ?>
    <div class="admin-card" style="margin-bottom:16px;">
      <div class="admin-card-title" style="margin-bottom:2px;"><?= e($c['passenger_name']) ?></div>
      <p style="color:var(--admin-text-soft); font-size:0.82rem; margin:0 0 10px;">
        <?= e($c['phone'] ?: '—') ?> &middot; <?= (int) $c['trips'] ?> trip(s) &middot; Total KES <?= money($c['total_spent']) ?> &middot; Last trip <?= e(date('d M Y', strtotime($c['last_trip']))) ?>
      </p>
      <?php if (count($bookings) > 1): ?>
        <div style="font-size:.78rem;font-weight:700;color:var(--admin-text-soft);text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">Per-booking breakdown (<?= count($bookings) ?>)</div>
        <div style="overflow-x:auto;">
        <table class="admin-table" style="margin:0;">
          <thead><tr><th>Travel Date</th><th>Route</th><th>Seat</th><th>Receipt</th><th>Amount Paid</th><th></th></tr></thead>
          <tbody>
            <?php foreach ($bookings as $b): ?>
              <tr>
                <td><?= e(date('d M Y', strtotime($b['travel_date']))) ?></td>
                <td><?= e($b['origin']) ?> &rsaquo; <?= e($b['destination']) ?></td>
                <td><?= e($b['seat_label'] ?: $b['seat_number']) ?></td>
                <td><?= e($b['receipt_number'] ?: '—') ?></td>
                <td>KES <?= money($b['amount_paid']) ?></td>
                <td><a href="/admin/receipt/ticket/<?= (int) $b['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php elseif (count($bookings) === 1): $b = $bookings[0]; ?>
        <div style="overflow-x:auto;">
        <table class="admin-table" style="margin:0;">
          <thead><tr><th>Travel Date</th><th>Route</th><th>Seat</th><th>Receipt</th><th>Amount Paid</th><th></th></tr></thead>
          <tbody>
            <tr>
              <td><?= e(date('d M Y', strtotime($b['travel_date']))) ?></td>
              <td><?= e($b['origin']) ?> &rsaquo; <?= e($b['destination']) ?></td>
              <td><?= e($b['seat_label'] ?: $b['seat_number']) ?></td>
              <td><?= e($b['receipt_number'] ?: '—') ?></td>
              <td>KES <?= money($b['amount_paid']) ?></td>
              <td><a href="/admin/receipt/ticket/<?= (int) $b['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
            </tr>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

<?php elseif ($tab === 'expenses'): ?>
  <form class="admin-card report-filter-card" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end;flex:none" method="get" action="/admin/reports">
    <input type="hidden" name="tab" value="expenses">
    <label>From<input type="date" name="from" value="<?= e($fromDate) ?>" required></label>
    <label>To<input type="date" name="to" value="<?= e($toDate) ?>" required></label>
    <?php if ($super): ?>
      <label>Office<select name="office_id">
        <option value="0">All offices</option>
        <?= office_options($officeList, (int)$branch) ?>
      </select></label>
    <?php endif; ?>
    <button class="admin-btn">View expenses</button>
    <a href="/admin/reports?tab=expenses&amp;from=<?= date('Y-m-d') ?>">Today</a>
  </form>
  <?php require __DIR__.'/expense-ledger.php'; ?>
  <?php if ($super): ?>
  <div class="admin-card" style="max-width:560px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Log an Expense</div>
    <form method="post" action="/admin/expenses">
      <?= csrf_field() ?>
      <div class="admin-row admin-row-2b">
        <div class="field">
          <label>Office</label>
          <select name="office_id">
            <option value="">— General —</option>
            <?= office_options($officeList, null) ?>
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
          <input type="number" step="0.01" min="0.01" name="amount" required>
        </div>
        <div class="field">
          <label>Date</label>
          <input type="date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
        </div>
      </div>
      <button type="submit" class="admin-btn">Log Expense</button>
    </form>
  </div>

  <?php endif; ?>
<?php elseif ($tab === 'offices' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <table class="admin-table">
    <thead><tr><th>Office</th><th>Passengers</th><th>Collected</th><th>Expenses</th><th>Net</th><th></th></tr></thead>
    <tbody>
      <?php $previousTown=null; foreach ($offices as $o):
          $town=$o['main_location'] ?: 'Location not set';
          if ($previousTown !== $town): ?>
        <tr><th colspan="6" style="text-align:left;background:var(--admin-panel-alt)"><?= e($town) ?></th></tr>
        <?php endif; $previousTown=$town; ?>
        <tr>
          <td><?= e($o['office_name']) ?></td>
          <td><?= (int) $o['passengers'] ?></td>
          <td>KES <?= money($o['collected']) ?></td>
          <td>KES <?= money($o['expenses']) ?></td>
          <td>KES <?= money($o['collected'] - $o['expenses']) ?></td>
          <td><?php if ($o['id']): ?><a href="/admin/offices/<?= (int) $o['id'] ?>">Open dashboard</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($offices)): ?>
        <tr><td colspan="6" style="color:var(--admin-text-soft);">No offices yet.</td></tr>
      <?php else: ?>
        <tr class="rp-total">
          <td>Total</td>
          <td><?= (int) array_sum(array_column($offices, 'passengers')) ?></td>
          <td>KES <?= money(array_sum(array_column($offices, 'collected'))) ?></td>
          <td>KES <?= money(array_sum(array_column($offices, 'expenses'))) ?></td>
          <td>KES <?= money(array_sum(array_column($offices, 'collected')) - array_sum(array_column($offices, 'expenses'))) ?></td>
          <td></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'staff' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <?php
    $towns = [];
    foreach ($staffReport as $staff) {
        $town = $staff['main_location'] ?: 'Location not set';
        $key = mb_strtolower($town);
        $towns[$key]['title'] ??= $town;
        $towns[$key]['branches'][$staff['branch_id']][] = $staff;
    }
  ?>
  <div class="sales-sheet staff-sheet">
    <?php foreach ($towns as $town): ?>
      <section class="sales-location">
        <h3><?= e($town['title']) ?></h3>
        <?php foreach ($town['branches'] as $team): ?>
          <h4><?= e($team[0]['office_name']) ?></h4>
          <div class="sales-scroll" tabindex="0" role="region" aria-label="<?= e($team[0]['office_name']) ?>">
            <table>
              <thead><tr><th scope="col">Staff / Frontdesk</th><th scope="col">Office Bookings</th><th scope="col">Collected</th><th scope="col">Details</th></tr></thead>
              <tbody>
                <?php foreach ($team as $staff): ?>
                  <tr>
                    <th scope="row"><?= e($staff['name']) ?></th>
                    <td><?= (int)$staff['bookings'] ?></td>
                    <td>KES <?= money($staff['collected']) ?></td>
                    <td><a href="/admin/reports?tab=staff&amp;staff_id=<?= (int)$staff['id'] ?>" onclick="return loadStaffSales(<?= (int)$staff['id'] ?>, this.href)">View sales</a></td>
                  </tr>
                <?php endforeach; ?>
                <tr class="rp-total">
                  <th scope="row">Total</th>
                  <td><?= (int) array_sum(array_column($team, 'bookings')) ?></td>
                  <td>KES <?= money(array_sum(array_column($team, 'collected'))) ?></td>
                  <td></td>
                </tr>
              </tbody>
            </table>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
    <?php if (!$towns): ?><p class="sales-empty">No staff report data yet.</p><?php endif; ?>
  </div>

  <div id="staffSalesDetail">
  <?php if (!empty($selectedStaff)): ?>
    <div class="admin-card" style="margin-top:16px;">
      <div class="admin-card-title" style="margin-bottom:12px;">
        <?= e($selectedStaff['name']) ?> — Individual Sales
        <span style="font-weight:400; color:var(--admin-text-soft);">(<?= e(($selectedStaff['main_location'] ?: 'Location not set').' · '.($selectedStaff['office_name'] ?: 'No office')) ?>)</span>
      </div>
      <table class="admin-table">
        <thead><tr><th>Passenger</th><th>Route</th><th>Travel Date</th><th>Seat</th><th>Amount</th><th>Paid</th><th>Status</th><th></th></tr></thead>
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
              <td><a href="/admin/receipt/ticket/<?= (int) $sale['id'] ?>?preview=1" onclick="return openReceiptModal(this.href)" class="admin-btn" style="width:auto;padding:3px 10px;font-size:.72rem;text-decoration:none;">View receipt</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($staffSales)): ?>
            <tr><td colspan="8" style="color:var(--admin-text-soft);">No office bookings recorded for this frontdesk account.</td></tr>
          <?php else: ?>
            <tr class="rp-total">
              <td colspan="4">Total</td>
              <td>KES <?= money(array_sum(array_column($staffSales, 'amount'))) ?></td>
              <td>KES <?= money(array_sum(array_column($staffSales, 'amount_paid'))) ?></td>
              <td colspan="2"></td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php elseif (!empty($staffIdRequested)): ?>
    <div class="admin-card" style="margin-top:16px;">
      <p style="color:var(--admin-text-soft); font-size:0.88rem; margin:0;">That staff account wasn't found, or isn't a frontdesk account you have access to.</p>
    </div>
  <?php endif; ?>
  </div>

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
      <?php else: ?>
        <tr class="rp-total">
          <td colspan="2">Total</td>
          <td><?= (int) array_sum(array_column($busReport, 'trips')) ?></td>
          <td><?= (int) array_sum(array_column($busReport, 'passengers')) ?></td>
          <td>KES <?= money(array_sum(array_column($busReport, 'collected'))) ?></td>
        </tr>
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
      <?php else: ?>
        <tr class="rp-total">
          <td>Total</td>
          <td></td>
          <td><?= (int) array_sum(array_column($routeReport, 'passengers')) ?></td>
          <td>KES <?= money(array_sum(array_column($routeReport, 'collected'))) ?></td>
        </tr>
      <?php endif; ?>
    </tbody>
  </table>

<?php elseif ($tab === 'daily' && ($canSeeRevenue || $canViewOfficeReports)): ?>

  <div class="daily-report" style="flex:0 0 auto; min-width:0">
    <?php require __DIR__ . '/daily-sales.php'; ?>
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
            <?= office_options($officeList, (int)($reportOfficeId ?? 0)) ?>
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
            <td><?= e($parcel['origin'] ?: $parcel['origin_office_name']) ?></td>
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

<?php elseif ($tab === 'sales_collection'): ?>
  <form class="admin-card report-filter-card" method="get" action="/admin/reports" style="flex:none">
    <input type="hidden" name="tab" value="sales_collection">
    <label>Collection date <input required type="date" name="sale_date" value="<?= e($toDate) ?>" max="<?= date('Y-m-d') ?>"></label>
    <button class="admin-btn">View day</button>
  </form>
  <?php require __DIR__.'/expense-ledger.php'; ?>
  <div class="sales-sheet">
    <div style="padding:16px">
      <h2>Front desk collection · <?= e($toDate) ?></h2>
      <p>Review each seller’s expenses first. Only approved front desk expenses reduce the amount to collect.</p>
    </div>
    <div class="sales-scroll">
      <table style="table-layout:auto">
        <thead><tr><th>Front desk</th><th>Office</th><th>Tickets</th><th>Parcels</th><th>Extra sales</th><th>Gross</th><th>Expenses</th><th>Net (KES)</th><th>Collection</th></tr></thead>
        <tbody>
        <?php
          $confirmations = array_column($salesConfirmations,null,'staff_id');
          $shown = false;
          $previousTown = null;
          foreach ($dailyStaffSales as $sale):
            $id = (int)$sale['staff_id'];
            $confirmation = $confirmations[$id] ?? null;
            $closed = ($confirmation['status'] ?? '')==='collected';
            $costs = $ledger['desk'][$sale['office_id']][$id] ?? [];
            if (!$closed && !$sale['grand_total'] && !$costs) continue;
            $town = $sale['main_location'] ?: 'Location not set';
            if ($previousTown !== $town): ?>
              <tr><th colspan="9" style="text-align:left"><?= e($town) ?></th></tr>
            <?php endif;
            $previousTown = $town;
            $shown = true;
            $amounts = \App\Services\ExpenseLedger::collectionAmounts($sale,$confirmation,$costs);
            $gross=$amounts['gross'];
            $deduction=$amounts['deduction'];
            $net=$amounts['net'];
            $tickets=$amounts['tickets'];
            $parcels=$amounts['parcels'];
        ?>
          <tr>
            <th scope="row"><?= e($sale['name']) ?></th><td><?= e($sale['office_name']) ?></td>
            <td><?= number_format($tickets,2) ?></td><td><?= number_format($parcels,2) ?></td>
            <td><?= number_format($gross-$tickets-$parcels,2) ?></td><td><?= number_format($gross,2) ?></td>
            <td style="color:#b91c1c"><?= number_format($deduction,2) ?></td>
            <td><strong><?= number_format($net,2) ?></strong></td>
            <td>
              <?php if ($closed): ?>
                Collected by <?= e($confirmation['collected_by_name'] ?? 'Unknown') ?><br><?= e($confirmation['collected_at']) ?>
              <?php elseif (!empty($costs['pending'])): ?>Review expenses
              <?php elseif ($net<0): ?>Expenses exceed sales
              <?php elseif (!$gross): ?>No sales
              <?php else: ?>
                <?= $confirmation ? 'Confirmed' : 'Unconfirmed' ?>
                <form method="post" action="/admin/reports/sales/staff/<?= $id ?>/collect" onsubmit="return confirm('Collect KES <?= number_format($net,2) ?>?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="sale_date" value="<?= e($toDate) ?>">
                  <input type="hidden" name="net_cents" value="<?= (int)round($net*100) ?>">
                  <button class="admin-btn">Collect payment</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$shown): ?><tr><td colspan="9">No front desk sales for this day.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
</div>

<div id="receiptModalOverlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9999;" onclick="if(event.target===this)closeReceiptModal()">
  <div style="background:#fff;max-width:95vw;width:480px;max-height:92vh;margin:3vh auto;border-radius:8px;overflow:hidden;position:relative;">
    <button type="button" onclick="closeReceiptModal()" style="position:absolute;top:6px;right:8px;z-index:2;background:none;border:none;font-size:1.4rem;line-height:1;cursor:pointer;color:#333;">&times;</button>
    <iframe id="receiptModalFrame" src="about:blank" style="width:100%;height:92vh;border:0;"></iframe>
  </div>
</div>
<script>
function openReceiptModal(url) {
  document.getElementById('receiptModalFrame').src = url;
  document.getElementById('receiptModalOverlay').style.display = 'block';
  return false;
}
function closeReceiptModal() {
  document.getElementById('receiptModalOverlay').style.display = 'none';
  document.getElementById('receiptModalFrame').src = 'about:blank';
}
function loadStaffSales(staffId, url) {
  var target = document.getElementById('staffSalesDetail');
  if (!target) return true;
  target.innerHTML = '<p style="color:var(--admin-text-soft);font-size:.85rem;">Loading…</p>';
  fetch(url, { credentials: 'same-origin' })
    .then(function (r) { return r.text(); })
    .then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var fresh = doc.getElementById('staffSalesDetail');
      target.innerHTML = fresh ? fresh.innerHTML : '<p style="color:var(--admin-text-soft);font-size:.85rem;">Could not load sales for this account.</p>';
      if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', url);
      }
      target.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    })
    .catch(function () {
      target.innerHTML = '<p style="color:var(--admin-text-soft);font-size:.85rem;">Could not load sales for this account.</p>';
    });
  return false;
}
function rpExportExcel() {
  var container = document.querySelector('.reports-page');
  if (!container) return;
  var tables = container.querySelectorAll('table');
  if (!tables.length) { alert('Nothing to export on this tab.'); return; }
  var html = '<html><head><meta charset="UTF-8"></head><body>';
  tables.forEach(function (t) { html += t.outerHTML + '<br>'; });
  html += '</body></html>';
  var blob = new Blob([html], { type: 'application/vnd.ms-excel' });
  var url = URL.createObjectURL(blob);
  var a = document.createElement('a');
  var tab = new URLSearchParams(window.location.search).get('tab') || 'report';
  a.href = url;
  a.download = 'ambasa-' + tab + '-' + new Date().toISOString().slice(0, 10) + '.xls';
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}
</script>
