<?php /** @var array $rows, string $from, string $to, string $method, string $officeName, int $officeId, array $offices */
$grandParcels = array_sum(array_column($rows, 'parcels'));
$grandCash = array_sum(array_column($rows, 'cash'));
$grandMpesa = array_sum(array_column($rows, 'mpesa'));
$grandTotal = array_sum(array_column($rows, 'total'));
$byBranch = [];
foreach ($rows as $r) { $byBranch[$r['branch']][] = $r; }
$plainCell = 'border:1px solid #d9d9d9; padding:4px 10px; font-size:0.82rem;';
$headCell = 'border:1px solid #d9d9d9; padding:4px 10px; font-size:0.78rem; font-weight:700; background:#fafafa;';
?>
<div class="admin-card">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">
    <div>
      <div class="admin-card-title">Counter Wise report</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem;margin:4px 0 0;">You can filter report by counter and date.</p>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="button" class="admin-btn" style="width:auto;padding:9px 16px;background:#c0271f;" onclick="window.print()">🖨 Print</button>
      <button type="button" class="admin-btn" style="width:auto;padding:9px 16px;background:#6c757d;" onclick="exportParcelCounterWiseCsv()">⬇ Export</button>
    </div>
  </div>
  <form method="get" action="/admin/reports/parcel-counter-wise" class="admin-row admin-row-2b" style="margin:16px 0;">
    <div class="field">
      <label>Counter</label>
      <select name="office_id">
        <option value="0" <?= $officeId === 0 ? 'selected' : '' ?>>All offices</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $officeId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field"><label>Start Date</label><input type="date" name="from" value="<?= e($from) ?>"></div>
    <div class="field"><label>End Date</label><input type="date" name="to" value="<?= e($to) ?>"></div>
    <div class="field">
      <label>Payment method</label>
      <select name="method">
        <option value="" <?= $method === '' ? 'selected' : '' ?>>All</option>
        <option value="cash" <?= $method === 'cash' ? 'selected' : '' ?>>Cash only</option>
        <option value="mpesa" <?= $method === 'mpesa' ? 'selected' : '' ?>>Mpesa only</option>
      </select>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">🔍 Search</button>
    </div>
  </form>

  <div style="display:flex; gap:0; flex-wrap:wrap; margin-top:10px;">
    <div style="flex:1 1 65%; overflow-x:auto;">
      <table id="parcelCounterWiseTable" style="border-collapse:collapse; width:100%;">
        <thead>
          <tr>
            <th style="<?= $headCell ?>">COUNTER</th><th style="<?= $headCell ?>">C.NO</th><th style="<?= $headCell ?>">PARCELS</th>
            <th style="<?= $headCell ?>">LETTERS</th><th style="<?= $headCell ?>">CASH</th><th style="<?= $headCell ?>">MPESA</th>
            <th style="<?= $headCell ?>">ON ACCOUNT</th><th style="<?= $headCell ?>">FOC</th><th style="<?= $headCell ?>">TOTAL</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?><tr><td colspan="9" style="<?= $plainCell ?>">No data at the moment.</td></tr><?php endif; ?>
          <?php foreach ($byBranch as $branch => $branchRows): ?>
            <tr><td colspan="9" style="<?= $plainCell ?> font-weight:700;"><?= e($branch) ?></td></tr>
            <?php
              $subParcels = array_sum(array_column($branchRows, 'parcels'));
              $subCash = array_sum(array_column($branchRows, 'cash'));
              $subMpesa = array_sum(array_column($branchRows, 'mpesa'));
              $subTotal = array_sum(array_column($branchRows, 'total'));
            ?>
            <?php foreach ($branchRows as $r): ?>
              <tr>
                <td style="<?= $plainCell ?>"><?= e($r['counter']) ?></td>
                <td style="<?= $plainCell ?>">—</td>
                <td style="<?= $plainCell ?>"><?= (int) $r['parcels'] ?></td>
                <td style="<?= $plainCell ?>">0</td>
                <td style="<?= $plainCell ?>"><?= number_format((float) $r['cash'], 2) ?></td>
                <td style="<?= $plainCell ?>"><?= number_format((float) $r['mpesa'], 2) ?></td>
                <td style="<?= $plainCell ?>">0.00</td>
                <td style="<?= $plainCell ?>">0.00</td>
                <td style="<?= $plainCell ?>"><?= number_format((float) $r['total'], 2) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr style="font-weight:700;">
              <td style="<?= $plainCell ?>">Sub Total</td>
              <td style="<?= $plainCell ?>">—</td>
              <td style="<?= $plainCell ?>"><?= $subParcels ?></td>
              <td style="<?= $plainCell ?>">0</td>
              <td style="<?= $plainCell ?>"><?= number_format($subCash, 2) ?></td>
              <td style="<?= $plainCell ?>"><?= number_format($subMpesa, 2) ?></td>
              <td style="<?= $plainCell ?>">0.00</td>
              <td style="<?= $plainCell ?>">0.00</td>
              <td style="<?= $plainCell ?>"><?= number_format($subTotal, 2) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($rows): ?>
          <tr style="font-weight:700;">
            <td style="<?= $plainCell ?>">Grand Total</td>
            <td style="<?= $plainCell ?>">—</td>
            <td style="<?= $plainCell ?>"><?= $grandParcels ?></td>
            <td style="<?= $plainCell ?>">0</td>
            <td style="<?= $plainCell ?>"><?= number_format($grandCash, 2) ?></td>
            <td style="<?= $plainCell ?>"><?= number_format($grandMpesa, 2) ?></td>
            <td style="<?= $plainCell ?>">0.00</td>
            <td style="<?= $plainCell ?>">0.00</td>
            <td style="<?= $plainCell ?>"><?= number_format($grandTotal, 2) ?></td>
          </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div style="flex:1 1 30%; min-width:220px;">
      <div style="font-weight:700; font-size:0.78rem; border:1px solid #d9d9d9; padding:4px 10px; background:#fafafa;">SUMMARY</div>
      <table style="border-collapse:collapse; width:100%;">
        <tr><td style="<?= $plainCell ?>">CASH</td><td style="<?= $plainCell ?> text-align:right;"><?= number_format($grandCash, 2) ?></td></tr>
        <tr><td style="<?= $plainCell ?>">Mpesa</td><td style="<?= $plainCell ?> text-align:right;"><?= number_format($grandMpesa, 2) ?></td></tr>
        <tr><td style="<?= $plainCell ?>">CORPORATE</td><td style="<?= $plainCell ?> text-align:right;">0.00</td></tr>
        <tr><td style="<?= $plainCell ?>">FOC</td><td style="<?= $plainCell ?> text-align:right;">0.00</td></tr>
        <tr><td style="<?= $plainCell ?> font-weight:700;">TOTAL SALES</td><td style="<?= $plainCell ?> font-weight:700; text-align:right;"><?= number_format($grandTotal, 2) ?></td></tr>
      </table>
    </div>
  </div>
</div>

<script>
function exportParcelCounterWiseCsv() {
  const rows = [...document.querySelectorAll('#parcelCounterWiseTable tr')].map(tr =>
    [...tr.children].map(td => '"' + td.textContent.trim().replace(/"/g, '""') + '"').join(',')
  );
  const blob = new Blob([rows.join('\n')], { type: 'text/csv' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'parcel-counter-wise-<?= e($from) ?>-to-<?= e($to) ?>.csv';
  a.click();
}
</script>
