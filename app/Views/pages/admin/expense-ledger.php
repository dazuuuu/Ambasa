<section class="sales-sheet staff-sheet" style="margin:16px 0">
  <div style="padding:16px">
    <h2><?= $tab==='expenses'?'Expense history':'Expenses' ?></h2>
    <p><?= e($fromDate=== $toDate ? $toDate : "$fromDate – $toDate") ?> · Submitted KES <?= number_format($ledger['total'],2) ?></p>
    <div style="display:flex;gap:16px;flex-wrap:wrap;margin:10px 0">
      <?php foreach ($ledger['status'] as $state=>$amount): ?>
        <strong><?= ucfirst($state) ?> <span style="color:#b91c1c">KES <?= number_format($amount/100,2) ?></span></strong>
      <?php endforeach; ?>
    </div>
    <?php if ($tab==='finance'): ?>
      <p>Sales after approved expenses <strong>KES <?= number_format($financeDaily['userSales']['totals']['sales']-$ledger['status']['approved']/100,2) ?></strong></p>
    <?php endif; ?>
    <?php if ($tab!=='expenses'): ?><a class="report-filter-card" href="/admin/reports?tab=expenses">Expense history</a><?php endif; ?>
  </div>
  <?php $previousTown = null; foreach ($ledger['groups'] as $group): ?>
    <section class="sales-location">
      <?php if ($group['town'] && $previousTown !== $group['town']): ?><h3><?= e($group['town']) ?></h3><?php endif; ?>
      <?php $previousTown = $group['town']; ?>
      <h4><?= e($group['name']) ?></h4>
      <div class="sales-scroll">
        <table style="table-layout:auto">
          <thead><tr><th>Date</th><th>Recorded by</th><th>Expense</th><th>Amount (KES)</th><th>Status</th><th>Review</th></tr></thead>
          <tbody>
          <?php foreach ($group['rows'] as $x): ?>
            <tr>
              <th scope="row"><?= e($x['expense_date']) ?></th>
              <td><?= e($x['staff_name'] ?? 'Unknown') ?></td>
              <td style="white-space:normal;min-width:120px"><strong><?= e($x['category']) ?></strong><br><?= e($x['description'] ?? '') ?></td>
              <td><strong style="color:#b91c1c"><?= number_format($x['amount'],2) ?></strong></td>
              <td><?= ucfirst($x['approval_status']) ?></td>
              <td style="white-space:normal;min-width:175px">
                <?php if ($x['approval_status']!=='pending'): ?>
                  <?= e($ledger['reviewers'][$x['reviewed_by']] ?? '') ?> <?= e($x['reviewed_at'] ?? '') ?><br><?= e($x['review_note'] ?? '') ?>
                <?php elseif ($tab==='sales_collection' || $tab==='expenses'): ?>
                  <form method="post" action="/admin/expenses/<?= (int)$x['id'] ?>/review" class="report-filter-card">
                    <?= csrf_field() ?>
                    <input type="hidden" name="sale_date" value="<?= e($x['expense_date']) ?>">
                    <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                    <input name="note" aria-label="Review note" placeholder="Reason if rejecting" maxlength="255" style="width:100%;margin-bottom:4px">
                    <button name="decision" value="approved" style="background:#166534;color:white">Approve</button>
                    <button name="decision" value="rejected" style="background:#b91c1c;color:white">Reject</button>
                  </form>
                <?php else: ?>
                  <a class="report-filter-card" href="/admin/reports?tab=sales_collection&amp;sale_date=<?= e($x['expense_date']) ?>">Review in Sales Collection</a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <tr class="sales-band"><th colspan="3">Office submissions</th><td><strong style="color:#b91c1c"><?= number_format($group['cents']/100,2) ?></strong></td><td colspan="2"></td></tr>
          </tbody>
        </table>
      </div>
    </section>
  <?php endforeach; ?>
  <?php if (!$ledger['groups']): ?><p class="sales-empty">No expenses recorded for this period.</p><?php endif; ?>
</section>
