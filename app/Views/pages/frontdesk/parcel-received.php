<?php /** @var array $rows, string $from, string $to, ?int $sendingOffice, ?int $receivingOffice, array $offices */ ?>
<div class="admin-card">
  <div class="admin-card-title">Parcel Received Report</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">Filter report for different parcel Received.</p>
  <form method="get" action="/admin/reports/parcel-received" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>Sending office</label>
      <select name="sending_office">
        <option value="0">all locations</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $sendingOffice === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Receiving office</label>
      <select name="receiving_office">
        <option value="0">all locations</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $receivingOffice === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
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
      <th>Receiver Counter</th><th>Agent Name</th><th>Received Date</th><th>Booking Date</th><th>Content</th><th>Received At Counters</th></tr></thead>
    <tbody>
      <?php if (!$rows): ?><tr><td colspan="12">No data at the moment.</td></tr><?php endif; ?>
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
          <td><?= e(date('M j, Y g:i a', strtotime($p['received_at']))) ?></td>
          <td><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td>
          <td><?= e($p['item_name']) ?></td>
          <td><?= e($p['destination']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
    <?php if ($rows): ?>
    <tfoot>
      <tr><th colspan="12" style="text-align:right;">Total received: <?= count($rows) ?></th></tr>
    </tfoot>
    <?php endif; ?>
  </table>
  </div>
</div>
