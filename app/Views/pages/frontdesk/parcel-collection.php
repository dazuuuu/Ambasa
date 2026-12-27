<?php /** @var array $rows, string $from, string $to, array $offices */ ?>
<div class="admin-card">
  <div class="admin-card-title">Parcel Collection Report</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">Filter report for parcels collected at counter.</p>
  <form method="get" action="/admin/reports/parcel-collection" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>">
    </div>
    <div class="field">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>">
    </div>
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
  </form>

  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead><tr><th>#</th><th>Parcel Code</th><th>CNo.</th><th>Waybill</th><th>Sender Name</th><th>Receiver Name</th>
      <th>Destination</th><th>Agent</th><th>Col Date</th><th>ID Number</th><th>Content</th><th>Total Amount</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="11">No data at the moment.</td></tr><?php endif; ?>
      <?php foreach ($rows as $i => $p): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><a href="/admin/parcels/<?= (int) $p['id'] ?>"><?= e($p['parcel_code']) ?></a></td>
          <td><?= e($p['parcel_code']) ?></td>
          <td><?= e($p['waybill_number'] ?: '—') ?></td>
          <td><?= e($p['sender_name']) ?></td>
          <td><?= e($p['recipient_name']) ?></td>
          <td><?= e($p['destination']) ?></td>
          <td><?= e($p['agent_name'] ?? '—') ?></td>
          <td><?= e(date('M j, Y g:i a', strtotime($p['picked_up_at']))) ?></td>
          <td><?= e($p['recipient_id_number'] ?? '—') ?></td>
          <td><?= e($p['item_name']) ?></td>
          <td><?= number_format((float) $p['amount_paid'], 2) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
