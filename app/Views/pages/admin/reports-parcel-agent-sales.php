<?php /** @var array $rows, string $from, string $to, array $agents, int $agentId, float $totalPaid
 * @var array $offices, int $officeFilter, bool $isScopedOffice, array $officeSummaries
 */ ?>
<div class="admin-card">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
    <div>
      <div style="margin:0; font-size:1rem; font-weight:400; text-transform:none; letter-spacing:normal; color:#1b2a3c;">Parcel agent sales report</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:4px 0 0;">You can filter report by office, agent and date.</p>
    </div>
    <a href="/admin/reports/parcel-agent-sales.csv?<?= e(http_build_query(['from' => $from, 'to' => $to, 'agent_id' => $agentId])) ?>" class="admin-logout" style="width:auto; padding:8px 16px; background:#6c757d; color:white; border:none; text-decoration:none;">&#128196; Export</a>
  </div>

  <form method="get" class="admin-row" style="margin-top:16px; display:flex; gap:16px; flex-wrap:wrap; align-items:end;">
    <?php if (!$isScopedOffice): ?>
    <div class="field" style="margin:0; min-width:180px;">
      <label>Office</label>
      <select name="office_id">
        <option value="0" <?= $officeFilter === 0 ? 'selected' : '' ?>>All offices</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $officeFilter === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="field" style="margin:0; min-width:220px;">
      <label>Select a user</label>
      <select name="agent_id">
        <?php foreach ($agents as $a): ?>
          <option value="<?= (int) $a['id'] ?>" <?= $agentId === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin:0;">
      <label>Start Date</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field" style="margin:0;">
      <label>End Date</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="field" style="margin:0;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px; background:#7cb305; border-color:#7cb305;">&#128269; Search</button>
    </div>
  </form>
</div>

<?php if ($officeSummaries): ?>
<div class="admin-card" style="margin-top:16px;">
  <div style="margin:0 0 10px; font-size:0.95rem; font-weight:600; color:#1b2a3c;">Summary by office</div>
  <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Office</th><th>Agent</th><th>Parcels</th><th>Amount Charged</th><th>Collected</th></tr></thead>
      <tbody>
        <?php foreach ($officeSummaries as $officeName => $group): ?>
          <?php foreach ($group['agents'] as $a): ?>
            <tr>
              <td><?= e($officeName) ?></td>
              <td><?= e($a['agent_name']) ?></td>
              <td><?= (int) $a['parcel_count'] ?></td>
              <td><?= number_format((float) $a['total_cost'], 2) ?></td>
              <td><?= number_format((float) $a['total_paid'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
          <tr style="font-weight:600; background:#f5f7fa;">
            <td colspan="2"><?= e($officeName) ?> — Office total</td>
            <td><?= (int) $group['parcel_count'] ?></td>
            <td><?= number_format((float) $group['total_cost'], 2) ?></td>
            <td><?= number_format((float) $group['total_paid'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<div class="admin-card" style="margin-top:16px;">
  <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>#</th><th>Parcel Code</th><th>Cno.</th><th>Sender</th><th>Receiver</th><th>From</th><th>To</th>
          <th>No. of Items</th><th>Amount Charged</th><th>Discount</th><th>Paid Amount</th><th>Payment Type</th>
          <th>Created By</th><th>Created On</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="14">No data at the moment.</td></tr>
        <?php else: ?>
          <?php foreach ($rows as $i => $r): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e($r['parcel_code']) ?></td>
              <td><?= e($r['waybill_number'] ?: 'None') ?></td>
              <td><?= e($r['sender_name']) ?></td>
              <td><?= e($r['recipient_name']) ?></td>
              <td><?= e(mb_strtoupper($r['origin_office_name'] ?: $r['origin'])) ?></td>
              <td><?= e(mb_strtoupper($r['destination_office_name'] ?: $r['destination'])) ?></td>
              <td><?= (int) $r['quantity'] ?></td>
              <td><?= number_format((float) $r['cost'], $r['cost'] == (int) $r['cost'] ? 0 : 2) ?></td>
              <td>0.0</td>
              <td><?= number_format((float) $r['amount_paid'], 1) ?></td>
              <td><?= e(ucfirst($r['payment_method'] ?: '')) ?></td>
              <td><?= e($r['agent_name']) ?></td>
              <td><?= e(date('M j, Y, g:i a', strtotime($r['created_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if ($rows): ?>
      <tfoot>
        <tr><th colspan="10" style="text-align:right;">Total</th><th><?= number_format($totalPaid, 0) ?></th><th colspan="3"></th></tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>
