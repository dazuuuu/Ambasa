<?php /** @var array $parcels, array $offices, array $statuses, string $from, string $to, string $status, ?int $receivingOfficeId, bool $isProjects, bool $isBranch, bool $isHeadoffice, float $totalAmount */ ?>
<div class="admin-card" style="margin-bottom:16px;max-width:360px;">
  <div style="display:flex;gap:8px;">
    <input type="text" id="parcelItemsQuickFilter" placeholder="Enter Filter Value" style="flex:1;" oninput="filterParcelItemsTable()">
    <button type="button" class="admin-btn" style="width:auto;padding:9px 14px;background:#6cbf3a;" onclick="filterParcelItemsTable()">🔍</button>
  </div>
  <div style="display:flex;justify-content:space-between;margin-top:10px;">
    <button type="button" class="admin-logout" style="width:auto;padding:6px 16px;" onclick="pageParcelItemsTable(-1)">Previous</button>
    <button type="button" class="admin-logout" style="width:auto;padding:6px 16px;" onclick="pageParcelItemsTable(1)">Next</button>
  </div>
</div>

<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-row" style="justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;">
    <div>
      <div class="admin-card-title" style="margin-bottom:4px;">Parcel items report</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem;margin:0;">You can filter report by agent, status and date.</p>
    </div>
    <div style="display:flex;gap:8px;">
      <button type="submit" form="parcelItemsFilters" class="admin-btn" style="width:auto;padding:9px 16px;background:#2c3e50;">📄 View Summary Report</button>
      <button type="button" class="admin-btn" style="width:auto;padding:9px 16px;background:#c0271f;" onclick="window.print()">🖨 Print</button>
      <button type="button" class="admin-btn" style="width:auto;padding:9px 16px;background:#6c757d;" onclick="exportParcelItemsCsv()">⬇ Export</button>
    </div>
  </div>

  <form method="get" action="/admin/reports/parcel-items" id="parcelItemsFilters" class="admin-row" style="margin-top:16px;flex-wrap:wrap;gap:10px;">
    <div class="field">
      <label>Select status</label>
      <select name="status">
        <option value="">All</option>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Receiving counter</label>
      <select name="receiving_office_id">
        <option value="">All locations</option>
        <?php foreach ($offices as $o): ?>
          <option value="<?= (int) $o['id'] ?>" <?= $receivingOfficeId === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label>Start Date</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>End Date</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div style="flex-basis:100%;display:flex;justify-content:space-between;align-items:center;margin-top:4px;flex-wrap:wrap;gap:10px;">
      <div style="display:flex;gap:24px;">
        <label style="font-weight:400;display:flex;align-items:center;gap:6px;">
          <input type="checkbox" name="is_projects" value="1" <?= $isProjects ? 'checked' : '' ?>> Is Projects
        </label>
        <label style="font-weight:400;display:flex;align-items:center;gap:6px;">
          <input type="checkbox" name="is_branch" value="1" <?= $isBranch ? 'checked' : '' ?>> Is Branch
        </label>
        <label style="font-weight:400;display:flex;align-items:center;gap:6px;">
          <input type="checkbox" name="is_headoffice" value="1" <?= $isHeadoffice ? 'checked' : '' ?>> Is Headoffice
        </label>
      </div>
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">🔍 Search</button>
    </div>
  </form>
</div>

<div class="admin-card">
  <div style="overflow-x:auto;">
    <table class="admin-table" id="parcelItemsTable">
      <thead>
        <tr>
          <th>#</th><th>PARCEL_CODE</th><th>WAYBILL</th><th>CONTENT</th><th>FROM</th><th>TO</th>
          <th>SENDER NAME</th><th>RECEIVER NAME</th><th>STATUS</th><th>AMOUNT</th><th>PAYMENT TYPE</th><th>CREATED BY</th><th>CREATED ON</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$parcels): ?>
          <tr><td colspan="13">No data at the moment.</td></tr>
        <?php else: ?>
          <?php foreach ($parcels as $i => $p): ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e($p['parcel_code']) ?></td>
              <td><?= e($p['waybill_number'] ?? '') ?></td>
              <td><?= e($p['item_name']) ?></td>
              <td><?= e($p['origin_office_name'] ?? $p['origin']) ?></td>
              <td><?= e($p['destination_office_name'] ?? $p['destination']) ?></td>
              <td><?= e($p['sender_name']) ?></td>
              <td><?= e($p['recipient_name']) ?></td>
              <td><?= e(ucfirst($p['status'])) ?></td>
              <td><?= number_format((float) $p['amount_paid'], 0) ?></td>
              <td><?= e(ucfirst($p['payment_method'] ?? '')) ?></td>
              <td><?= e($p['recorded_by_name'] ?? '') ?></td>
              <td><?= e(date('M j, Y, g:i a', strtotime($p['created_at']))) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
      <?php if ($parcels): ?>
      <tfoot>
        <tr><th colspan="9" style="text-align:right;">Total (<?= count($parcels) ?>)</th><th><?= number_format($totalAmount, 2) ?></th><th colspan="3"></th></tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<script>
function exportParcelItemsCsv() {
  const rows = [...document.querySelectorAll('#parcelItemsTable tr')].map(tr =>
    [...tr.children].map(td => '"' + td.textContent.trim().replace(/"/g, '""') + '"').join(',')
  );
  const blob = new Blob([rows.join('\n')], { type: 'text/csv' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'parcel-items-<?= e($from) ?>-to-<?= e($to) ?>.csv';
  a.click();
}

const PARCEL_ITEMS_PAGE_SIZE = 25;
let parcelItemsPage = 0;
function filterParcelItemsTable() {
  parcelItemsPage = 0;
  renderParcelItemsPage();
}
function pageParcelItemsTable(delta) {
  parcelItemsPage = Math.max(0, parcelItemsPage + delta);
  renderParcelItemsPage();
}
function renderParcelItemsPage() {
  const q = (document.getElementById('parcelItemsQuickFilter').value || '').toLowerCase();
  const rows = [...document.querySelectorAll('#parcelItemsTable tbody tr')];
  const matches = rows.filter(tr => !q || tr.textContent.toLowerCase().includes(q));
  rows.forEach(tr => tr.style.display = 'none');
  const start = parcelItemsPage * PARCEL_ITEMS_PAGE_SIZE;
  matches.slice(start, start + PARCEL_ITEMS_PAGE_SIZE).forEach(tr => tr.style.display = '');
}
document.addEventListener('DOMContentLoaded', renderParcelItemsPage);
</script>
