<?php /** @var array $rows, string $from, string $to, int $officeId, string $status, array $offices */ ?>
<div class="admin-card">
  <div class="admin-card-title">Parcel items report</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">You can filter report by agent, status and date.</p>
  <form method="get" action="/admin/reports/parcel-items" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>Select status</label>
      <select name="status">
        <option value="">All</option>
        <?php foreach (['Waiting dispatch','Dispatched','Received','Picked Up','Lost','Refunded'] as $option): ?>
          <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e($option) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Receiving counter</label>
      <select name="office_id">
        <option value="0">All locations</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $officeId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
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
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
  </form>

  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead><tr><th>#</th><th>Parcel Code</th><th>Waybill</th><th>Content</th><th>From</th><th>To</th>
      <th>Sender Name</th><th>Receiver Name</th><th>Status</th><th>Amount</th><th>Payment Type</th><th>Created By</th><th>Created On</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="13">No parcels in this range.</td></tr><?php endif; ?>
      <?php foreach ($rows as $i => $p): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><a href="/admin/parcels/<?= (int) $p['id'] ?>"><?= e($p['parcel_code']) ?></a></td>
          <td><?= e($p['waybill_number'] ?: '—') ?></td>
          <td><?= e($p['item_name']) ?></td>
          <td><?= e($p['origin']) ?></td>
          <td><?= e($p['destination']) ?></td>
          <td><?= e($p['sender_name']) ?></td>
          <td><?= e($p['recipient_name']) ?></td>
          <td><?= e(\App\Services\FrontdeskReport::parcelDisplayStatus($p)) ?></td>
          <td><?= number_format($p['amount_paid'], 0) ?></td>
          <td><?= e(ucfirst($p['payment_method'])) ?></td>
          <td><?= e($p['created_by_name'] ?? '—') ?></td>
          <td><?= e(date('M j, Y g:i a', strtotime($p['created_at']))) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
