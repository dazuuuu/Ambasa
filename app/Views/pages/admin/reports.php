<?php
/**
 * @var string $tab, array $passengers, float $collected, float $collectedOnline, float $collectedOffice,
 * @var bool $canSeeRevenue, array|null $revenue, array $customers, array $expenses, float $totalExpenses,
 * @var array $offices, array $officeList
 */
$tabs = [
    'bookings' => 'Bookings',
    'finance' => 'Finance',
    'customers' => 'Customers',
    'expenses' => 'Expenses',
    'offices' => 'Offices',
];
?>
<div style="display:flex; gap:6px; margin-bottom:16px; flex-wrap:wrap;">
  <?php foreach ($tabs as $key => $label): ?>
    <?php if ($key !== 'bookings' && !$canSeeRevenue) continue; ?>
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

<?php elseif ($tab === 'offices' && $canSeeRevenue): ?>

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

<?php endif; ?>
