<?php
/** @var array $rows, string $from, string $to, int $staffId, array $methods, array $staffList */
$grouped = [];
foreach ($rows as $row) $grouped[$row['payment_method']][] = $row;
$methodLabels = ['cash' => 'CASH', 'mpesa' => 'M-PESA', 'manual' => 'MANUAL'];

$byMethod = []; $byRoute = [];
foreach ($rows as $row) {
    $byMethod[$row['payment_method']] = ($byMethod[$row['payment_method']] ?? 0) + (float) $row['final_amt'];
    $byRoute[$row['route']] = ($byRoute[$row['route']] ?? 0) + (float) $row['final_amt'];
}
$grandTotal = array_sum($byMethod);
// This report is this teller's own over-the-counter sales only — online
// bookings aren't made by a specific teller, so that total is always 0 here.
$onlineTotal = 0.0;
?>
<div class="admin-card">
  <div class="admin-card-title">My ticket sales report</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">You can filter your own sales by date.</p>
  <form method="get" action="/admin/reports/ticket-teller" class="admin-row" style="grid-template-columns:repeat(4,1fr); align-items:end; margin-bottom:16px;">
    <div class="field">
      <label>Start Date</label>
      <input type="date" name="from" value="<?= e($from) ?>">
    </div>
    <div class="field">
      <label>End Date</label>
      <input type="date" name="to" value="<?= e($to) ?>">
    </div>
    <div class="field">
      <label>Payment type</label>
      <div style="display:flex; gap:10px; flex-wrap:wrap; font-size:0.8rem;">
        <?php foreach (['cash' => 'Cash', 'mpesa' => 'M-Pesa', 'manual' => 'Manual'] as $value => $label): ?>
          <label style="display:flex; align-items:center; gap:4px; font-weight:400;">
            <input type="checkbox" name="method[]" value="<?= $value ?>" <?= in_array($value, $methods, true) ? 'checked' : '' ?>> <?= $label ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
  </form>

  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Teller Name</th><th>#</th><th>Date</th><th>B.Counter</th><th>Route</th><th>From - To</th>
        <th>Travel Date</th><th>Departure Time</th><th>Booking Time</th><th>Seat No</th><th>Passenger Name</th>
        <th>Seat Amt</th><th>Discount Amt</th><th>Final Amt</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="14">No sales in this range.</td></tr>
      <?php endif; ?>
      <?php foreach ($grouped as $method => $group): ?>
        <tr><td colspan="14" style="font-weight:700; background:var(--admin-bg);"><?= e($methodLabels[$method] ?? strtoupper($method)) ?></td></tr>
        <?php foreach ($group as $i => $row): ?>
          <tr>
            <td></td>
            <td><?= $i + 1 ?></td>
            <td><?= e(date('M j, Y g:i a', strtotime($row['booked_on']))) ?></td>
            <td><?= e($row['counter'] ?? '—') ?></td>
            <td><?= e($row['route']) ?></td>
            <td><?= e($row['pickup']) ?> - <?= e($row['dropoff']) ?></td>
            <td><?= e(date('M j, Y', strtotime($row['travel_date']))) ?></td>
            <td><?= e(date('g:i a', strtotime($row['departure_time']))) ?></td>
            <td><?= e(date('g:i a', strtotime($row['booking_time']))) ?></td>
            <td><?= e($row['seat_no']) ?></td>
            <td><?= e($row['passenger_name']) ?></td>
            <td><?= number_format($row['seat_amt'], 1) ?></td>
            <td><?= number_format($row['discount_amt'], 1) ?></td>
            <td><?= number_format($row['final_amt'], 1) ?></td>
          </tr>
        <?php endforeach; ?>
        <tr style="font-weight:600;">
          <td colspan="13" style="text-align:right;"><?= e($methodLabels[$method] ?? strtoupper($method)) ?> Total</td>
          <td><?= number_format($byMethod[$method], 1) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if ($rows): ?>
      <tr style="font-weight:700;">
        <td colspan="13" style="text-align:right;">Grand Total</td>
        <td><?= number_format($grandTotal, 1) ?></td>
      </tr>
      <?php endif; ?>
    </tbody>
  </table>
  </div>

  <?php if ($rows): ?>
  <div style="display:flex; gap:20px; flex-wrap:wrap; margin-top:16px;">
    <div style="flex:1 1 220px;">
      <div class="admin-card" style="background:rgba(255,255,255,0.03);">
        <div class="admin-card-title" style="margin-bottom:10px;">By payment method</div>
        <?php foreach ($byMethod as $method => $amt): ?>
          <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);">
            <span><?= e($methodLabels[$method] ?? strtoupper($method)) ?></span><strong><?= number_format($amt, 2) ?></strong>
          </div>
        <?php endforeach; ?>
        <div style="display:flex; justify-content:space-between; padding:6px 0;"><span>Online</span><strong><?= number_format($onlineTotal, 2) ?></strong></div>
      </div>
    </div>
    <div style="flex:1 1 220px;">
      <div class="admin-card" style="background:rgba(255,255,255,0.03);">
        <div class="admin-card-title" style="margin-bottom:10px;">By destination</div>
        <?php foreach ($byRoute as $route => $amt): ?>
          <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);">
            <span><?= e($route) ?></span><strong><?= number_format($amt, 2) ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div style="flex:1 1 220px;">
      <div class="admin-card" style="background:rgba(255,255,255,0.03);">
        <div class="admin-card-title" style="margin-bottom:10px;">Summary</div>
        <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);"><span>Office</span><strong><?= number_format($grandTotal, 2) ?></strong></div>
        <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);"><span>Online</span><strong><?= number_format($onlineTotal, 2) ?></strong></div>
        <div style="display:flex; justify-content:space-between; padding:6px 0;"><span>Total Sales</span><strong><?= number_format($grandTotal + $onlineTotal, 2) ?></strong></div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>
