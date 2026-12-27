<?php
use App\Services\UserSales;

$columns = $payments ? UserSales::DAILY : UserSales::SALES;
$title = $payments ? 'Daily user payments' : 'Daily user sales';
$dates = date('M. j, Y', strtotime($from));
if ($to !== $from) $dates .= ' – ' . date('M. j, Y', strtotime($to));
$exportQuery = http_build_query(['from'=>$from, 'to'=>$to, 'view'=>$payments ? 'payments' : 'sales']);
$switchQuery = http_build_query(['tab'=>'daily', 'from'=>$from, 'to'=>$to, 'view'=>$payments ? 'sales' : 'payments']);
$branch = array_key_first($userSales['groups']);
$seller = $userSales['groups'][$branch][0] ?? [];
$renderCells = static function (array $row) use ($columns): void {
    foreach ($columns as $key => $label) {
        $value = $row[$key];
        echo '<td>' . number_format($value, (float) $value == (int) $value ? 0 : 2) . '</td>';
    }
};
?>
<div class="admin-content daily-report" style="padding:0;display:block;overflow:visible">
<section class="sales-sheet">
  <div class="sales-tools report-filter-card">
    <div class="sales-heading">
      <div><h2><?= $title ?></h2><p>View <?= strtolower($title) ?> report.</p></div>
      <div class="sales-actions">
        <button type="button" onclick="window.print()">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6z"/></svg>Print
        </button>
        <a href="/admin/reports/daily.csv?<?= e($exportQuery) ?>">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H5v18h14V8l-5-5v5h5M12 10v8m-3-3 3 3 3-3"/></svg>Export
        </a>
      </div>
    </div>
    <form method="get" action="/admin/reports">
      <input type="hidden" name="tab" value="daily">
      <input type="hidden" name="view" value="<?= $payments ? 'payments' : 'sales' ?>">
      <div class="sales-fields">
        <label>From Date<input required type="date" name="from" value="<?= e($from) ?>"></label>
        <label>To Date<input required type="date" name="to" value="<?= e($to) ?>"></label>
        <label>Currency<select name="currency"><option value="KES">Kenyan Shilling (KES)</option></select></label>
        <label>Select a user<select disabled><option><?= e($seller['name'] ?? $_SESSION['admin_name']) ?></option></select></label>
        <label>Branch<select disabled><option><?= e($seller['office'] ?? 'Unassigned') ?></option></select></label>
      </div>
      <button type="submit">Search</button>
    </form>
  </div>
  <div class="sales-meta">
    <span>Printed By: <?= e($_SESSION['admin_name'] ?? 'Admin') ?></span>
    <span>Daily <?= $payments ? 'Payments' : 'Sales' ?>: <?= e($dates) ?></span>
  </div>
  <?php if (!$userSales['locations']): ?>
    <p class="sales-empty">No users match these filters.</p>
  <?php endif; ?>
  <?php foreach ($userSales['locations'] as $location): ?>
    <section class="sales-location">
      <h3><?= e($location['title']) ?></h3>
      <?php foreach ($location['offices'] as $id => $officeName): ?>
        <?php if ($officeName !== null): ?><h4><?= e($officeName) ?></h4><?php endif; ?>
        <div class="sales-scroll" tabindex="0" role="region" aria-label="<?= e($officeName ?? $location['title']) ?>">
          <table aria-label="<?= e($location['title'].' '.($officeName ?? '').' '.$title) ?> in KES">
            <thead><tr><th scope="col">User</th>
              <?php foreach ($columns as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?>
            </tr></thead>
            <tbody>
              <?php foreach ($userSales['groups'][$id] as $row): ?>
                <tr><th scope="row"><?= e($row['name']) ?></th><?php $renderCells($row); ?></tr>
              <?php endforeach; ?>
              <?php if (!$userSales['groups'][$id]): ?>
                <tr><td colspan="<?= count($columns)+1 ?>">No users assigned.</td></tr>
              <?php endif; ?>
              <tr class="sales-band"><th scope="row">Sub-Totals</th><?php $renderCells($userSales['subtotals'][$id]); ?></tr>
            </tbody>
            <?php if ($id === array_key_last($userSales['groups'])): ?>
              <tfoot id="daily-totals"><tr><th scope="row">Grand Total</th><?php $renderCells($userSales['totals']); ?></tr></tfoot>
            <?php endif; ?>
          </table>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
</section>
<div class="sales-links report-filter-card">
  <a href="/admin/reports?from=<?= date('Y-m-01') ?>&amp;view=<?= $payments ? 'payments' : 'sales' ?>">This month</a>
  <?php if ($userSales['groups']): ?><label><input type="checkbox" checked onchange="document.getElementById('daily-totals').hidden = !this.checked"> Show totals</label><?php endif; ?>
  <a href="/admin/reports?<?= e($switchQuery) ?>"><?= $payments ? 'View daily user sales' : 'View M-Pesa and cash breakdown' ?></a>
</div>
<?php if (!$payments): ?>
  <p class="sales-info">Seat Transfer counts transfers without adding a fare.</p>
<?php endif; ?>
</div>
<?php if (isset($destinationBreakdown)): ?>
  <?= component('shared/destination-breakdown', ['breakdown' => $destinationBreakdown]) ?>
<?php endif; ?>
<?php require __DIR__.'/confirmation.php'; ?>
