<?php /** @var array $parcels, array $offices, array $routes, array $packagingTypes, string $from, string $to, ?int $originOfficeId, ?int $destinationOfficeId, string $packagingType, ?int $routeId, float $totalAmount */ ?>
<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-row" style="justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">
    <div>
      <div style="margin:0 0 4px; font-size:1.05rem; font-weight:400; text-transform:none; letter-spacing:normal; color:#1b2a3c;">Parcel Manifest Report</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem;margin:0;">Use the filters below to get the report for a given date range.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <select name="packaging_type" form="parcelManifestFilters" onchange="document.getElementById('parcelManifestFilters').submit()">
        <option value="">Choose parcel type</option>
        <?php foreach ($packagingTypes as $t): ?>
          <option value="<?= e($t) ?>" <?= $packagingType === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" form="parcelManifestFilters" class="admin-logout" style="width:auto;padding:9px 16px; background:#6c757d; color:#fff; border:none;">View Summary Report</button>
    </div>
  </div>
  <div style="display:flex;gap:8px;margin-top:12px;">
    <button type="button" class="admin-logout" style="width:auto;padding:9px 16px;background:#c0271f; color:#fff; border:none;" onclick="window.print()">Print</button>
    <button type="button" class="admin-logout" style="width:auto;padding:9px 16px;background:#2c3e50; color:#fff; border:none;" onclick="exportParcelManifestCsv()">Export</button>
    <a href="/admin/reports/parcel-manifest.xlsx?<?= e(http_build_query(['from'=>$from,'to'=>$to,'origin_office_id'=>$originOfficeId,'destination_office_id'=>$destinationOfficeId,'packaging_type'=>$packagingType,'route_id'=>$routeId])) ?>" class="admin-logout" style="width:auto;padding:9px 16px;background:#d33; color:#fff; border:none; text-decoration:none;">Download Excel</a>
  </div>

  <form method="get" action="/admin/reports/parcel-manifest" id="parcelManifestFilters" class="admin-row" style="margin-top:16px;flex-wrap:wrap;gap:10px;">
    <div class="field">
      <label>Sending office</label>
      <select name="origin_office_id">
        <option value="">All offices</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $originOfficeId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Receiving office</label>
      <select name="destination_office_id">
        <option value="">All offices</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $destinationOfficeId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Start date</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>End date</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="field">
      <label>Route</label>
      <select name="route_id">
        <option value="">All routes</option>
        <?php foreach ($routes as $r): ?>
          <option value="<?= (int) $r['id'] ?>" <?= $routeId === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['origin']) ?> &rarr; <?= e($r['destination']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-logout" style="width:auto; padding:9px 20px; background:#3cb043; color:#fff; border:none;">Search</button>
    </div>
  </form>
</div>

<div class="admin-card">
  <div style="overflow-x:auto;">
    <table class="admin-table" id="parcelManifestTable">
      <thead>
        <tr>
          <th>#</th><th>PARCEL CODE</th><th>WAYBIL NO</th><th>SENDER</th><th>RECEIVER</th>
          <th>PARCEL TYPE</th><th>NOI</th><th>DESCRIPTION</th><th>WEIGHT</th><th>AMOUNT</th><th>SIGNATURE</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$parcels): ?>
          <tr><td colspan="11">No data at the moment.</td></tr>
        <?php else: ?>
          <?php foreach ($parcels as $i => $p): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e($p['parcel_code']) ?></td>
              <td><?= e($p['waybill_number'] ?? '') ?></td>
              <td><?= e($p['sender_name']) ?></td>
              <td><?= e($p['recipient_name']) ?></td>
              <td><?= e($p['packaging_type'] ?? '') ?></td>
              <td><?= (int) ($p['quantity'] ?? 1) ?></td>
              <td><?= e($p['description'] ?? $p['item_name']) ?></td>
              <td><?= e($p['weight'] ?? '') ?></td>
              <td>KES <?= number_format((float) $p['cost'], 2) ?></td>
              <td></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if ($parcels): ?>
      <tfoot>
        <tr><th colspan="9" style="text-align:right;">Total (<?= count($parcels) ?>)</th><th>KES <?= number_format($totalAmount, 2) ?></th><th></th></tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<script>
function exportParcelManifestCsv() {
  const rows = [...document.querySelectorAll('#parcelManifestTable tr')].map(tr =>
    [...tr.children].map(td => '"' + td.textContent.trim().replace(/"/g, '""') + '"').join(',')
  );
  const blob = new Blob([rows.join('\n')], { type: 'text/csv' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'parcel-manifest-<?= e($from) ?>-to-<?= e($to) ?>.csv';
  a.click();
}
</script>
