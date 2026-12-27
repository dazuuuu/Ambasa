<?= component('frontdesk/report-filter', compact('tab','from','to')) ?>
<section class="admin-card">
  <header>
    <h2><?= e($pageTitle) ?></h2>
    <div class="desk-row no-print">
      <?php if ($rows): ?>
        <a class="admin-logout" href="/admin/reports?<?= e(http_build_query(compact('tab','from','to')+['trip_id'=>$tripId,'export'=>'xlsx'])) ?>">Download Excel</a>
      <?php endif; ?>
      <?php if ($tab==='passengers'): ?>
        <a class="admin-logout" href="/admin/travel-list?date=<?= e($from) ?>&amp;trip_id=<?= $tripId ?>">Travel List</a>
      <?php endif; ?>
      <button type="button" class="admin-btn no-print" onclick="window.print()">Print</button>
    </div>
  </header>
  <p><?= e($_SESSION['admin_name']) ?> · <?= e($from) ?> – <?= e($to) ?><?= $tripId ? ' · Trip #'.$tripId : '' ?></p>
  <?php if ($tripId): ?><a class="no-print" href="/admin/reports?tab=passengers&amp;from=<?= e($from) ?>&amp;to=<?= e($to) ?>">Show all departures</a><?php endif; ?>
  <?php if (!$rows): ?>
    <p>No matching records for these dates.</p>
  <?php else: ?>
    <table class="admin-table">
      <thead><tr><?php foreach (array_keys($rows[0]) as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
          <tr><?php foreach ($row as $key=>$value): ?>
            <td><?= $key==='KES' ? number_format((float)$value,2) : e((string)$value) ?></td>
          <?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <?php foreach (array_keys($rows[0]) as $i => $label): ?>
            <?php if ($i === 0): ?>
              <th style="text-align:right;">Total (<?= count($rows) ?>)</th>
            <?php elseif ($label === 'KES'): ?>
              <th>KES <?= number_format(array_sum(array_column($rows, 'KES')), 2) ?></th>
            <?php else: ?>
              <th></th>
            <?php endif; ?>
          <?php endforeach; ?>
        </tr>
      </tfoot>
    </table>
  <?php endif; ?>
</section>
