<?php
/** @var array $parcels, string $status */
$pageHeading = $pageHeading ?? 'Parcels';
$isSuperadmin = ($_SESSION['admin_role'] ?? 'admin') === 'superadmin';
$tabs = ['active' => 'Active', 'picked_up' => 'Picked Up', 'lost' => 'Lost', 'refunded' => 'Refunded'];
$statusColors = [
    'in_transit' => 'var(--admin-blue)', 'arrived' => 'var(--admin-orange)',
    'picked_up' => 'var(--admin-green)', 'lost' => 'var(--admin-red, #d33)', 'refunded' => 'var(--admin-text-soft)',
];
$statusLabels = [
    'in_transit' => 'In Transit', 'arrived' => 'Arrived — Awaiting Pickup',
    'picked_up' => 'Picked Up', 'lost' => 'Lost', 'refunded' => 'Refunded',
];
?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;"><?= e($pageHeading) ?></div>
  <a href="/admin/parcels/send" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Send a Parcel</a>
</div>

<div style="display:flex; gap:6px; margin-bottom:16px; flex-wrap:wrap;">
  <?php foreach ($tabs as $key => $label): ?>
    <a href="/admin/parcels?status=<?= $key ?>" class="<?= $status === $key ? 'admin-btn' : 'admin-logout' ?>" style="text-decoration:none; width:auto; display:inline-block; padding:8px 16px;"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<?php if (isset($_GET['error']) && $_GET['error'] === 'id_mismatch'): ?>
  <div class="admin-auth-error" style="margin-bottom:16px;">That ID number doesn't match the recipient on record — verify and try again.</div>
<?php endif; ?>

<?php if (!empty($_GET['receipt'])): ?>
  <div class="admin-card" style="margin-bottom:16px; background:#eefbf1; border-color:#bfe8cc; display:flex; align-items:center; justify-content:space-between; gap:12px;">
    <span>Parcel booked. Print the receipt for the customer.</span>
    <a href="/admin/receipt/parcel/<?= (int) $_GET['receipt'] ?>?stage=send" target="_blank" class="admin-btn" style="text-decoration:none;">Print Receipt</a>
  </div>
<?php endif; ?>

<div class="admin-card">
  <?php if (empty($parcels)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No parcels here.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Code</th><th>Route</th><th>Item</th><th>Sender</th><th>Recipient</th><th>Cost</th><th>Payment</th><th>Status</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($parcels as $p): ?>
          <tr>
            <td style="font-weight:700;"><?= e($p['parcel_code']) ?></td>
            <td><?= e($p['origin']) ?> &rsaquo; <?= e($p['destination']) ?><br><span style="font-size:0.75rem; color:var(--admin-text-soft);">Drop at: <?= e($p['destination_office_name'] ?? '—') ?></span></td>
            <td><?= e($p['item_name']) ?> &middot; <?= e($p['packaging_type']) ?> &times;<?= (int) $p['quantity'] ?></td>
            <td><?= e($p['sender_name']) ?><br><span style="font-size:0.75rem; color:var(--admin-text-soft);"><?= e($p['sender_phone']) ?></span></td>
            <td><?= e($p['recipient_name']) ?><br><span style="font-size:0.75rem; color:var(--admin-text-soft);"><?= e($p['recipient_phone']) ?></span></td>
            <td>KES <?= money($p['cost']) ?></td>
            <td><?= $p['payment_status'] === 'paid' ? '<span style="color:var(--admin-green); font-weight:700;">Paid</span>' : '<span style="color:var(--admin-orange); font-weight:700;">Pending</span>' ?></td>
            <td><span style="color:<?= $statusColors[$p['status']] ?>; font-weight:700;"><?= e($statusLabels[$p['status']]) ?></span></td>
            <td style="white-space:nowrap;">
              <a href="/admin/receipt/parcel/<?= (int) $p['id'] ?>?reprint=1" target="_blank" class="admin-logout" style="width:auto; padding:5px 10px; text-decoration:none;">Print</a>
              <?php if ($p['status'] === 'in_transit'): ?>
                <form method="post" action="/admin/parcels/<?= (int) $p['id'] ?>/notify" style="display:inline;">
                  <?= csrf_field() ?>
                  <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px;">Mark Arrived &amp; Notify</button>
                </form>
              <?php elseif ($p['status'] === 'arrived'): ?>
                <button type="button" class="admin-btn" style="padding:5px 10px;" onclick="document.getElementById('pickup<?= (int) $p['id'] ?>').style.display='flex';">Verify &amp; Release</button>
              <?php endif; ?>
              <?php if (in_array($p['status'], ['in_transit', 'arrived'], true)): ?>
                <button type="button" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-red, #d33);" onclick="document.getElementById('lost<?= (int) $p['id'] ?>').style.display='flex';">Mark Lost</button>
              <?php endif; ?>
              <?php if ($isSuperadmin && $p['status'] === 'lost'): ?>
                <form method="post" action="/admin/parcels/<?= (int) $p['id'] ?>/refund" style="display:inline;" onsubmit="return confirm('Refund this parcel and log it as a company expense?');">
                  <?= csrf_field() ?>
                  <button type="submit" class="admin-btn" style="padding:5px 10px;">Refund</button>
                </form>
              <?php endif; ?>
              <?php if ($isSuperadmin && in_array($p['status'], ['picked_up', 'lost', 'refunded'], true)): ?>
                <form method="post" action="/admin/parcels/<?= (int) $p['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Delete this parcel record? This cannot be undone.');">
                  <?= csrf_field() ?>
                  <button type="submit" class="admin-logout" style="width:auto; padding:5px 10px; color:var(--admin-red, #d33);">Delete</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<?php foreach ($parcels as $p): ?>
  <?php if ($p['status'] === 'arrived'): ?>
    <div id="pickup<?= (int) $p['id'] ?>" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
      <div class="admin-card" style="width:100%; max-width:380px;">
        <div class="admin-card-title" style="margin-bottom:14px;">Verify &amp; Release — <?= e($p['parcel_code']) ?></div>
        <p style="font-size:0.85rem; color:var(--admin-text-soft); margin:0 0 14px;">Recipient: <?= e($p['recipient_name']) ?></p>
        <form method="post" action="/admin/parcels/<?= (int) $p['id'] ?>/pickup">
          <?= csrf_field() ?>
          <div class="field" style="margin-bottom:16px;">
            <label>Recipient's ID Number</label>
            <input type="text" name="id_number" required autofocus>
          </div>
          <div style="display:flex; gap:10px;">
            <button type="submit" class="admin-btn">Release Parcel</button>
            <button type="button" class="admin-logout" style="width:auto; padding:10px 16px;" onclick="document.getElementById('pickup<?= (int) $p['id'] ?>').style.display='none';">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
  <?php if (in_array($p['status'], ['in_transit', 'arrived'], true)): ?>
    <div id="lost<?= (int) $p['id'] ?>" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
      <div class="admin-card" style="width:100%; max-width:380px;">
        <div class="admin-card-title" style="margin-bottom:14px;">Mark Lost — <?= e($p['parcel_code']) ?></div>
        <form method="post" action="/admin/parcels/<?= (int) $p['id'] ?>/lost">
          <?= csrf_field() ?>
          <div class="field" style="margin-bottom:16px;">
            <label>Investigation notes</label>
            <textarea name="investigation_notes" rows="3" placeholder="What happened, last known status..."></textarea>
          </div>
          <div style="display:flex; gap:10px;">
            <button type="submit" class="admin-btn">Mark Lost</button>
            <button type="button" class="admin-logout" style="width:auto; padding:10px 16px;" onclick="document.getElementById('lost<?= (int) $p['id'] ?>').style.display='none';">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
<?php endforeach; ?>
