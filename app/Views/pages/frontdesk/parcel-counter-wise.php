<?php /** @var array $rows, string $from, string $to */
$grandParcels = array_sum(array_column($rows, 'parcels'));
$grandCash = array_sum(array_column($rows, 'cash'));
$grandMpesa = array_sum(array_column($rows, 'mpesa'));
$grandTotal = array_sum(array_column($rows, 'total'));
?>
<div class="admin-card">
  <div class="admin-card-title">Parcel Counter Wise Report</div>
  <form method="get" action="/admin/reports/parcel-counter-wise" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field"><label>Start Date</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>End Date</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
  </form>

  <div style="display:flex; gap:20px; flex-wrap:wrap;">
    <div style="flex:1 1 60%; overflow-x:auto;">
      <table class="admin-table">
        <thead><tr><th>Counter</th><th>C.No</th><th>Parcels</th><th>Cash</th><th>Mpesa</th><th>On Account</th><th>FOC</th><th>Total</th></tr></thead>
        <tbody>
          <?php if (!$rows): ?><tr><td colspan="8">No data at the moment.</td></tr><?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e($r['counter']) ?></td>
              <td>—</td>
              <td><?= (int) $r['parcels'] ?></td>
              <td><?= number_format((float) $r['cash'], 2) ?></td>
              <td><?= number_format((float) $r['mpesa'], 2) ?></td>
              <td>0.00</td>
              <td>0.00</td>
              <td><?= number_format((float) $r['total'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($rows): ?>
          <tr style="font-weight:600;">
            <td colspan="2">Grand Total</td>
            <td><?= $grandParcels ?></td>
            <td><?= number_format($grandCash, 2) ?></td>
            <td><?= number_format($grandMpesa, 2) ?></td>
            <td>0.00</td>
            <td>0.00</td>
            <td><?= number_format($grandTotal, 2) ?></td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div style="flex:1 1 30%; min-width:220px;">
      <div class="admin-card" style="background:rgba(255,255,255,0.03);">
        <div class="admin-card-title" style="margin-bottom:10px;">Summary</div>
        <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);"><span>Cash</span><strong><?= number_format($grandCash, 2) ?></strong></div>
        <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);"><span>Mpesa</span><strong><?= number_format($grandMpesa, 2) ?></strong></div>
        <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);"><span>Corporate</span><strong>0.00</strong></div>
        <div style="display:flex; justify-content:space-between; padding:6px 0; border-bottom:1px solid var(--admin-border,#2a2d3d);"><span>FOC</span><strong>0.00</strong></div>
        <div style="display:flex; justify-content:space-between; padding:6px 0;"><span>Total Sales</span><strong><?= number_format($grandTotal, 2) ?></strong></div>
      </div>
    </div>
  </div>
</div>
