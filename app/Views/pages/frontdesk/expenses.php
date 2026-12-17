<div class="admin-card">
  <?php if (!$office): ?>
    <p>Ask your administrator to assign your office before recording expenses.</p>
  <?php else: ?>
    <h2><?= e($office['name']) ?> · <?= e($today) ?></h2>
    <?php if ($error): ?><p role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($saved): ?><p role="status">Expense saved for today. Pending review.</p><?php endif; ?>
    <form method="post" action="/admin/my-expenses">
      <?= csrf_field() ?>
      <input type="hidden" name="entry" value="<?= e($entry) ?>">
      <div class="admin-row admin-row-2b">
        <div class="field">
          <label>Category<input required name="category" maxlength="100" list="expense-options" value="<?= old($old,'category') ?>" placeholder="e.g. Stationery"></label>
          <datalist id="expense-options"><?php foreach (['Transport','Stationery','Cleaning','Airtime','Repairs','Utilities','Supplies'] as $option): ?><option value="<?= $option ?>"></option><?php endforeach; ?></datalist>
        </div>
        <div class="field"><label>Amount (KES)<input required type="number" name="amount" step="0.01" min="0.01" max="99999999.99" value="<?= old($old,'amount') ?>"></label></div>
      </div>
      <div class="field"><label>What did you pay for?<input required name="description" maxlength="255" value="<?= old($old,'description') ?>" placeholder="e.g. Two rolls of receipt paper"></label></div>
      <button class="admin-btn">Save expense</button>
    </form>
  <?php endif; ?>
</div>
<div class="admin-card">
  <h2><?= $history?'My expense history':'Submitted today' ?> · KES <?= number_format($ledger['total'],2) ?></h2>
  <a href="/admin/my-expenses<?= $history?'':'?history=1' ?>"><?= $history?'Today':'Expense history' ?></a>
  <?php if (!$ledger['groups']): ?><p>No expenses recorded.</p><?php endif; ?>
  <?php foreach ($ledger['groups'] as $group): ?>
    <div style="overflow-x:auto"><table class="admin-table" style="min-width:580px">
      <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Amount (KES)</th><th>Status</th><th>Review</th></tr></thead>
      <tbody><?php foreach ($group['rows'] as $row): ?>
        <tr><td><?= e($row['expense_date']) ?></td><td><?= e($row['category']) ?></td><td style="overflow-wrap:anywhere"><?= e($row['description']) ?></td><td style="color:#b91c1c"><?= number_format($row['amount'],2) ?></td>
          <td><?= ucfirst($row['approval_status']) ?></td>
          <td><?= e($ledger['reviewers'][$row['reviewed_by']] ?? '') ?> <?= e($row['reviewed_at'] ?? '') ?><br><?= e($row['review_note'] ?? '') ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endforeach; ?>
</div>
