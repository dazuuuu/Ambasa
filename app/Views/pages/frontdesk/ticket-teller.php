<?php
/** @var array $rows, string $from, string $to, int $staffId, array $methods, array $staffList */
$grouped = [];
foreach ($rows as $row) $grouped[$row['payment_method']][] = $row;
$methodLabels = ['cash' => 'CASH', 'mpesa' => 'M-PESA', 'manual' => 'MANUAL'];
?>
<div class="admin-card">
  <div class="admin-card-title">Ticket agent sales report</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">You can filter report by agent and date.</p>
  <form method="get" action="/admin/reports/ticket-teller" class="admin-row" style="grid-template-columns:repeat(5,1fr); align-items:end; margin-bottom:16px;">
    <div class="field">
      <label>Select a user</label>
      <select name="staff_id">
        <option value="0">All tellers</option>
        <?php foreach ($staffList as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= $staffId === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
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
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
