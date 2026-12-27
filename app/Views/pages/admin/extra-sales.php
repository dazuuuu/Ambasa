<?php
use App\Services\ExtraSale;
$ticket = (string) ($old['ticket'] ?? $_GET['ticket'] ?? '');
$action = $desk ? '/admin/luggage' : '/admin/extra-sales';
$category = $desk ? 'luggage' : ($old['category'] ?? ($ticket ? 'upgrades' : 'vouchers'));
?>
<div class="admin-card" style="flex:none">
  <?php if (!$desk): ?><h2>Record an extra sale</h2><?php endif; ?>
  <p>Enter only the additional amount received. The original ticket fare stays on the ticket.</p>
  <?php if ($error): ?><p class="admin-auth-error" role="alert"><?= e($error) ?></p>
  <?php elseif (isset($_GET['saved'])): ?><p role="status"><?= $desk ? 'Luggage added.' : 'Sale saved.' ?> See the receipt below.</p><?php endif; ?>
  <form method="post" action="<?= $action ?>" id="extraForm">
    <?= csrf_field() ?>
    <input type="hidden" name="receipt" value="<?= bin2hex(random_bytes(12)) ?>">
    <div class="admin-row admin-row-2b">
      <?php if ($desk): ?>
        <input type="hidden" name="category" value="luggage">
      <?php else: ?>
      <div class="field"><label for="category">Sale type</label>
        <select name="category" id="category">
          <?php foreach (ExtraSale::TYPES as $key=>$label): ?>
            <option value="<?= $key ?>" <?= $key===$category?'selected':'' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="field"><label for="description" id="descriptionLabel">Description</label>
        <input id="description" name="description" maxlength="200" required value="<?= e($old['description'] ?? '') ?>">
      </div>
      <div class="field"><label for="ticket">Paid ticket receipt number</label>
        <input id="ticket" name="ticket" value="<?= e($ticket) ?>">
      </div>
      <?php if (!$desk): ?>
      <div class="field"><label for="seat">New seat label</label>
        <input id="seat" name="seat" value="<?= e($old['seat'] ?? '') ?>">
      </div>
      <?php endif; ?>
      <div class="field"><label for="amount">Amount received (KES)</label>
        <input id="amount" name="amount" type="number" min="0.01" max="99999999.99" step="0.01" required value="<?= e($old['amount'] ?? '') ?>">
      </div>
      <div class="field"><label for="method">Payment</label>
        <select id="method" name="method"><option value="cash">Cash</option>
          <option value="mpesa" <?= ($old['method'] ?? '')==='mpesa'?'selected':'' ?>>M-Pesa (manually confirmed)</option>
        </select>
      </div>
      <div class="field"><label for="reference">Confirmed M-Pesa code</label>
        <input id="reference" name="reference" maxlength="32" value="<?= e($old['reference'] ?? '') ?>">
      </div>
    </div>
    <button type="submit" class="admin-btn" style="width:auto"> <?= $desk ? 'Add luggage' : 'Save sale' ?></button>
  </form>
</div>
<div class="admin-card" style="overflow-x:auto;flex:none">
  <h2><?= $desk?'Recent luggage fees':'Recent extra sales' ?></h2>
  <table class="admin-table">
    <thead><tr><th>Date</th><th>Receipt</th><?php if (!$desk): ?><th>Seller</th><?php endif; ?><th>Category</th><th>Details</th><th>Payment</th><th>KES</th></tr></thead>
    <tbody>
    <?php foreach ($records as $r): ?>
      <tr><td><?= e($r['created_at']) ?></td><td><a target="_blank" rel="noopener" href="<?= $action ?>?print=<?= e($r['receipt']) ?>">Print <?= e($r['receipt']) ?></a></td>
        <?php if (!$desk): ?><td><?= e($r['name']) ?></td><?php endif; ?>
        <td><?= e(ExtraSale::TYPES[$r['category']]) ?></td><td><?= e($r['description']) ?></td>
        <td><?= $r['method']==='cash'?'Cash':'M-Pesa '.e($r['mpesa_reference']) ?></td>
        <td><?= number_format($r['amount'],2) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <?php if ($records): ?>
    <tfoot>
      <tr><th colspan="<?= $desk ? 5 : 6 ?>" style="text-align:right;">Total (<?= count($records) ?>)</th><th>KES <?= number_format(array_sum(array_column($records,'amount')),2) ?></th></tr>
    </tfoot>
    <?php endif; ?>
  </table>
  <?php if (!$records): ?><p><?= $desk ? 'No luggage fees yet.' : 'No extra sales recorded yet.' ?></p><?php endif; ?>
</div>
<script>
(() => {
  const form = document.getElementById('extraForm');
  const fields = form.elements;
  function show(field, visible) {
    field.parentElement.hidden = !visible;
    field.required = visible;
    field.disabled = !visible;
  }
  function update() {
    const type = fields.category.value;
    show(fields.ticket, ['upgrades','luggage'].includes(type));
    if (fields.seat) show(fields.seat, type === 'upgrades');
    show(fields.reference, fields.method.value === 'mpesa');
    document.getElementById('descriptionLabel').textContent = {
      vouchers:'Voucher number and customer', cargo:'Cargo and destination', upgrades:'Upgrade details',
      luggage:'Luggage description', other:'Source of income'
    }[type];
  }
  form.addEventListener('change', update);
  form.addEventListener('submit', event => {
    if (!confirm('Record KES ' + fields.amount.value + (fields.category.value==='upgrades'?' and move passenger to seat '+fields.seat.value:'') + '?')) event.preventDefault();
  });
  update();
})();
</script>
