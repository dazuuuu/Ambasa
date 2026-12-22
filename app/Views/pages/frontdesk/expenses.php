<div class="admin-card">
  <?php if (!$office): ?>
    <p>Ask your administrator to assign your office before recording expenses.</p>
  <?php else: ?>
    <div class="admin-card-title">Expenses details</div>
    <?php if ($error): ?><p role="alert" class="admin-auth-error"><?= e($error) ?></p><?php endif; ?>
    <?php if ($saved): ?><p role="status">Expenses saved for today. Pending review.</p><?php endif; ?>
    <form method="post" action="/admin/my-expenses" id="expenseForm">
      <?= csrf_field() ?>
      <input type="hidden" name="entry" value="<?= e($entry) ?>">
      <div class="admin-row admin-row-2b" style="margin-bottom:16px;">
        <div class="field">
          <label>Expense date</label>
          <input type="date" name="expense_date_display" value="<?= e($today) ?>" max="<?= e($today) ?>" disabled>
        </div>
        <div class="field">
          <label>Expense type</label>
          <select name="expense_type">
            <?php foreach (['Other','Transport','Stationery','Cleaning','Airtime','Repairs','Utilities','Supplies'] as $option): ?>
              <option value="<?= e($option) ?>"><?= e($option) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="admin-card-title" style="margin-bottom:8px;">Other expenses</div>
      <div style="overflow-x:auto;">
      <table class="admin-table">
        <thead><tr><th>Description</th><th>Amount</th><th></th></tr></thead>
        <tbody id="expenseItems"></tbody>
      </table>
      </div>
      <p id="noItemsHint" style="color:var(--admin-text-soft); font-size:0.85rem;">Click Add expense item button to add new expense</p>

      <div style="display:flex; justify-content:space-between; align-items:center; margin-top:16px;">
        <button type="button" id="addExpenseItem" class="admin-logout" style="width:auto; padding:8px 16px;">Add expense item</button>
        <button type="submit" class="admin-btn" style="background:#3cb043; width:auto; padding:10px 20px;">Save expenses</button>
      </div>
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
<script>
(() => {
  const body = document.getElementById('expenseItems');
  const hint = document.getElementById('noItemsHint');
  function refresh() { hint.style.display = body.children.length ? 'none' : 'block'; }
  document.getElementById('addExpenseItem').addEventListener('click', () => {
    const i = body.children.length;
    body.insertAdjacentHTML('beforeend', `<tr>
      <td><input type="text" name="items[${i}][description]" maxlength="255" placeholder="Description" required></td>
      <td><input type="number" step="0.01" min="0.01" name="items[${i}][amount]" placeholder="Amount" required></td>
      <td><button type="button" class="admin-logout expense-remove-row" style="width:auto; padding:5px 10px; color:#c0271f;">Remove</button></td>
    </tr>`);
    refresh();
  });
  body.addEventListener('click', event => {
    if (!event.target.classList.contains('expense-remove-row')) return;
    event.target.closest('tr').remove();
    refresh();
  });
  refresh();
})();
</script>
