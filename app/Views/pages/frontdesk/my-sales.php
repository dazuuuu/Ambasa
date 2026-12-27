<?php /** @var array $summary, array $recipients, string $day, array $myDayBookings, string $from, string $to */ ?>
<div class="admin-card">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title">Sales Summary</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem;">Check a summary of your sales for the chosen date range.</p>
    </div>
    <button type="button" class="admin-btn" style="width:auto; padding:8px 18px; background:#c0392b;" onclick="window.print()">Print</button>
  </div>

  <form method="get" action="/admin/reports/my-sales" class="admin-row no-print" style="grid-template-columns:repeat(3,1fr); align-items:end; max-width:520px; margin-top:14px;">
    <div class="field">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">View</button>
  </form>

  <h3 style="margin:20px 0 8px; font-size:1rem;">Detailed summary report</h3>
  <table class="admin-table" style="max-width:480px;">
    <tbody>
      <tr><td>Parcel sales</td><td><?= number_format($summary['parcel_sales'], 0) ?></td></tr>
      <tr><td>Ticket sales</td><td><?= number_format($summary['ticket_sales'], 0) ?></td></tr>
      <tr><td>Ticket swap sales</td><td><?= number_format($summary['ticket_swap_sales'], 0) ?></td></tr>
      <tr style="font-weight:600;"><td>Total Net</td><td><?= number_format($summary['total_net'], 0) ?></td></tr>
      <tr><td>Total Expenses</td><td><?= number_format($summary['total_expenses'], 0) ?></td></tr>
      <tr style="font-weight:600;"><td>Cash in Hand</td><td><?= number_format($summary['cash_in_hand'], 0) ?></td></tr>
    </tbody>
  </table>

  <h3 style="margin:28px 0 8px; font-size:1rem;">Per-booking breakdown (<?= count($myDayBookings) ?>)</h3>
  <?php if ($myDayBookings): ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Passenger</th><th>Route</th><th>Pickup</th><th>Dropoff</th><th>Bus</th><th>Travel Date</th><th>Seat</th><th>Amount</th><th>Payment</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($myDayBookings as $b): ?>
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
          <th colspan="7" style="text-align:right;">Total (<?= count($myDayBookings) ?>)</th>
          <th>KES <?= number_format(array_sum(array_column($myDayBookings,'amount_paid')), 2) ?></th>
          <th colspan="2"></th>
        </tr>
      </tfoot>
    </table>
    </div>
  <?php else: ?>
    <p style="color:var(--admin-text-soft); font-size:0.85rem; margin-bottom:16px;">No ticket bookings for this date.</p>
  <?php endif; ?>

  <h3 style="margin:28px 0 4px; font-size:1rem;">Cash Forward</h3>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin-bottom:16px;">
    Upto <?= number_format($summary['cash_in_hand'], 0) ?> can be forwarded.
  </p>

  <?php if ($summary['cash_in_hand'] <= 0): ?>
    <p>No cash available to forward.</p>
  <?php elseif (!$recipients): ?>
    <p>No manager, admin or superadmin account is available to receive this forward.</p>
  <?php else: ?>
    <form method="post" action="/admin/reports/my-sales" style="max-width:360px;">
      <?= csrf_field() ?>
      <input type="hidden" name="date" value="<?= e($day) ?>">
      <div class="field" style="margin-bottom:14px;">
        <label>Forwarded to</label>
        <select name="to_user" required>
          <?php foreach ($recipients as $r): ?>
            <option value="<?= (int) $r['id'] ?>"><?= e($r['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="field" style="margin-bottom:14px;">
        <label>Amount</label>
        <input type="text" name="amount" inputmode="decimal" required max="<?= number_format($summary['cash_in_hand'], 2, '.', '') ?>">
      </div>
      <div class="field" style="margin-bottom:14px;">
        <label>Comment</label>
        <input type="text" name="comment" maxlength="255">
      </div>
      <button type="submit" class="admin-btn" style="width:auto; padding:10px 22px; background:#5cb85c;">Forward</button>
    </form>
  <?php endif; ?>
</div>
