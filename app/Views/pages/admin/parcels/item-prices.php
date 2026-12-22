<?php /** @var array $prices */ ?>
<div class="admin-card" style="margin-bottom:16px; max-width:520px;">
  <div class="admin-card-title">Add item price</div>
  <form method="post" action="/admin/parcels/item-prices" class="admin-row admin-row-2b" style="align-items:end;">
    <?= csrf_field() ?>
    <div class="field">
      <label>Item name</label>
      <input type="text" name="item_name" maxlength="191" required>
    </div>
    <div class="field">
      <label>Price (KES)</label>
      <input type="text" inputmode="decimal" name="price" required>
    </div>
    <button type="submit" class="admin-btn" style="width:auto; padding:10px 20px;">Save</button>
  </form>
</div>

<div class="admin-card">
  <div class="admin-card-title">Saved item prices</div>
  <?php if (empty($prices)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No item prices saved yet.</p>
  <?php else: ?>
    <table class="admin-table">
      <thead><tr><th>Item name</th><th>Price</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($prices as $p): ?>
          <tr>
            <td><?= e($p['item_name']) ?></td>
            <td>KES <?= money($p['price']) ?></td>
            <td>
              <form method="post" action="/admin/parcels/item-prices/<?= (int) $p['id'] ?>/delete" onsubmit="return confirm('Delete this item price?');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:#c0271f;">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
