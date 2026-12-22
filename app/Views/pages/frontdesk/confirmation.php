<?php if (($previewRole ?? $_SESSION['admin_account_type'] ?? '') !== 'conductor' && $from===$to && $from<=date('Y-m-d') && $totals['sales']>0): ?>
  <?php if ($confirmation): ?><p><?= $confirmation==='collected'?'Collected':'Confirmed · Awaiting collection' ?></p>
  <?php else: ?><form method="post" class="no-print" action="/admin/reports/sales/confirm">
    <?= csrf_field() ?><input type="hidden" name="sale_date" value="<?= e($from) ?>">
    <button class="admin-btn">Confirm daily handover for <?= e($from) ?></button>
  </form><?php endif; ?>
<?php endif; ?>
