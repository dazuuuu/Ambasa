<?php
/** @var array $parcels */
?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;">Receive Parcels</div>
  <a href="/admin/parcels/waiting" class="admin-logout" style="text-decoration:none; display:inline-block; width:auto; padding:8px 16px;">View Waiting &rarr;</a>
</div>
<p style="color:var(--admin-text-soft); font-size:0.86rem; margin:0 0 16px;">
  Parcels in transit, headed to your office. Tick the ones that just arrived with this bus and release them all at
  once — each recipient gets an SMS telling them to come collect theirs.
</p>

<?php if (\App\Policies\Frontdesk::active()): ?>
<form class="desk-row" method="get">
  <label>Parcel code <input required name="code" autocomplete="off"></label>
  <button class="admin-btn">Find for receipt</button>
</form>
<?php endif; ?>
<div class="admin-card">
  <?php if (empty($parcels)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No matching parcel in transit to this office.</p>
  <?php else: ?>
  <form method="post" action="/admin/parcels/receive">
    <?= csrf_field() ?>
    <?php if (\App\Policies\Frontdesk::active()): ?>
      <input type="hidden" name="code" value="<?= e($parcels[0]['parcel_code']) ?>">
    <?php endif; ?>
    <div style="overflow-x:auto;">
      <table class="admin-table">
        <thead>
          <tr><th></th><th>Code</th><th>Route</th><th>Item</th><th>Sender</th><th>Recipient</th></tr>
        </thead>
        <tbody>
          <?php foreach ($parcels as $p): ?>
            <tr>
              <td><input type="checkbox" name="parcel_ids[]" value="<?= (int) $p['id'] ?>"></td>
              <td style="font-weight:700;"><?= e($p['parcel_code']) ?></td>
              <td><?= e($p['origin']) ?> &rsaquo; <?= e($p['destination']) ?></td>
              <td><?= e($p['item_name']) ?> &middot; <?= e($p['packaging_type']) ?> &times;<?= (int) $p['quantity'] ?></td>
              <td><?= e($p['sender_name']) ?><br><span style="font-size:0.75rem; color:var(--admin-text-soft);"><?= e($p['sender_phone']) ?></span></td>
              <td><?= e($p['recipient_name']) ?><br><span style="font-size:0.75rem; color:var(--admin-text-soft);"><?= e($p['recipient_phone']) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <button type="submit" class="admin-btn" style="margin-top:14px;" onclick="return confirm('Mark the ticked parcels arrived and text every recipient to come collect theirs?');">Mark Ticked Arrived &amp; Notify</button>
  </form>
  <?php endif; ?>
</div>
