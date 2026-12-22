<?php /** @var array $summary, array $recipients, string $day */ ?>
<div class="admin-card">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title">Sales Summary</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem;">Check a summary of your sales today.</p>
    </div>
    <button type="button" class="admin-btn" style="width:auto; padding:8px 18px; background:#c0392b;" onclick="window.print()">Print</button>
  </div>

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
