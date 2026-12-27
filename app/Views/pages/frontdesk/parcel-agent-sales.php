<?php /** @var array $rows, string $from, string $to, array $agents, int $agentId */
$grandParcels = array_sum(array_column($rows, 'parcel_count'));
$grandCost = array_sum(array_column($rows, 'total_cost'));
$grandPaid = array_sum(array_column($rows, 'total_paid'));
?>
<div class="admin-card">
  <div class="admin-card-title">Parcel Agent Sales</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">Parcel sales totals for this date range — switch between desks to see another agent's.</p>
  <form method="get" action="/admin/reports/parcel-agent-sales" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>Select a user</label>
      <select name="agent_id">
        <?php foreach ($agents as $a): ?>
          <option value="<?= (int) $a['id'] ?>" <?= $agentId === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field"><label>Start Date</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>End Date</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
  </form>

  <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Agent</th><th>Office</th><th>Parcels</th><th>Total Cost</th><th>Collected</th></tr></thead>
      <tbody>
        <?php if (!$rows): ?><tr><td colspan="5">No data at the moment.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= e($r['agent_name']) ?></td>
            <td><?= e($r['office_name']) ?></td>
            <td><?= (int) $r['parcel_count'] ?></td>
            <td><?= number_format((float) $r['total_cost'], 2) ?></td>
            <td><?= number_format((float) $r['total_paid'], 2) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ($rows): ?>
        <tr style="font-weight:600;">
          <td colspan="2">Total</td>
          <td><?= $grandParcels ?></td>
          <td><?= number_format($grandCost, 2) ?></td>
          <td><?= number_format($grandPaid, 2) ?></td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
