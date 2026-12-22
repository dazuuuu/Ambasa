<?php
/** @var array $parcel, array $items, float $total, bool $allPaid, bool $isSuperadmin */
$statusLabels = [
    'in_transit' => 'In Transit', 'arrived' => 'Arrived — Awaiting Pickup',
    'picked_up' => 'Picked Up', 'lost' => 'Lost', 'refunded' => 'Refunded',
];
$cancellable = in_array($parcel['status'], ['in_transit', 'arrived'], true);
?>
<div class="admin-card" style="margin-bottom:16px;">
  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div class="admin-card-title" style="margin:0;">Parcel information</div>
    <div style="display:flex; gap:8px; flex-wrap:wrap;">
      <a href="/admin/parcels/send" class="admin-btn" style="background:#3cb043; width:auto; padding:8px 14px; text-decoration:none;">Add parcel</a>
      <button type="button" class="admin-logout" style="width:auto; padding:8px 14px;" disabled title="Coming soon">Edit details</button>
      <button type="button" class="admin-logout" style="width:auto; padding:8px 14px;" disabled title="Coming soon">Credit Note</button>
      <button type="button" class="admin-logout" style="width:auto; padding:8px 14px;" disabled title="Coming soon">Edit comments</button>
      <?php if ($cancellable): ?>
        <button type="button" class="admin-logout" style="width:auto; padding:8px 14px; background:#e07a1f; color:#fff;" onclick="document.getElementById('lostModal').style.display='flex';">Cancel</button>
      <?php endif; ?>
    </div>
  </div>
  <div style="display:flex; align-items:center; justify-content:space-between; margin-top:16px; flex-wrap:wrap; gap:10px;">
    <h2 style="margin:0;">KSH <?= number_format($total, 2) ?></h2>
    <div style="display:flex; gap:8px;">
      <a href="/admin/receipt/parcel/<?= (int) $parcel['id'] ?>?reprint=1&sticker=1" target="_blank" class="admin-logout" style="width:auto; padding:8px 14px; background:#c0271f; color:#fff; text-decoration:none;">Print Sticker</a>
      <a href="/admin/receipt/parcel/<?= (int) $parcel['id'] ?>?reprint=1" target="_blank" class="admin-logout" style="width:auto; padding:8px 14px; background:#c0271f; color:#fff; text-decoration:none;">Print Receipt</a>
    </div>
  </div>
</div>

<div class="admin-card">
  <div class="admin-row admin-row-2b" style="font-size:0.9rem;">
    <div>
      <p><strong>Parcel Code</strong><br><?= e($parcel['waybill_number'] ?: $parcel['parcel_code']) ?></p>
      <p><strong>Sender national ID</strong><br><?= e($parcel['sender_id_number'] ?: '—') ?></p>
      <p><strong>Receiver national ID</strong><br><?= e($parcel['recipient_id_number'] ?: 'None') ?></p>
      <p><strong>Waybill</strong><br><?= e($parcel['waybill_number'] ?: '—') ?></p>
      <p><strong>Created at</strong><br><?= e(date('M j, Y g:i a', strtotime($parcel['created_at']))) ?></p>
      <p><strong>Payment Method</strong><br><?= e(ucfirst($parcel['payment_method'])) ?></p>
      <p><strong>Parcel Description</strong><br><?= e($parcel['description'] ?: '—') ?></p>
      <p><strong>Parcel Type</strong><br><?= e($parcel['packaging_type']) ?></p>
    </div>
    <div>
      <p><strong>PRIORITY</strong><br><?= $parcel['at_owners_risk'] ? 'At owner\'s risk' : 'None' ?></p>
      <p><strong>Address</strong><br><?= e($parcel['delivered_at_office'] ?: 'office') ?></p>
      <p><strong>Origin</strong><br><?= e($parcel['origin']) ?></p>
      <p><strong>Destination</strong><br><?= e($parcel['destination']) ?></p>
      <p><strong>Created By</strong><br><?= e($parcel['created_by_name'] ?? '—') ?></p>
      <p><strong>Comments</strong><br>None</p>
    </div>
  </div>

  <div class="admin-row admin-row-2b" style="background:#eaf1fb; border-radius:8px; padding:14px; margin:16px 0;">
    <div>
      <strong>Sender information</strong>
      <p style="margin:6px 0 0;">Name<br><?= e($parcel['sender_name']) ?></p>
      <p>Phone Number<br><?= e($parcel['sender_phone']) ?></p>
    </div>
    <div>
      <strong>Receiver information</strong>
      <p style="margin:6px 0 0;">Name<br><?= e($parcel['recipient_name']) ?></p>
      <p>Phone Number<br><?= e($parcel['recipient_phone']) ?></p>
    </div>
  </div>

  <div class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div>
      <strong>Dispatch items</strong>
      <p style="color:var(--admin-text-soft); font-size:0.82rem;">Assign this consignment to a trip from Parcel &rsaquo; Dispatch Parcel.</p>
    </div>
    <div>
      <strong>Receive dispatched items</strong>
      <p style="color:var(--admin-text-soft); font-size:0.82rem;">Click on Receive Items to receive already dispatched items on this parcel</p>
    </div>
  </div>

  <h3 class="parcel-section-title">Parcel items</h3>
  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead><tr><th>Item Group Code</th><th>Content</th><th>Quantity</th><th>Weight</th><th>Dispatched</th><th>Received</th><th>Issued</th></tr></thead>
    <tbody>
      <?php foreach ($items as $item): ?>
        <tr>
          <td><?= e($item['parcel_code']) ?></td>
          <td><?= e($item['item_name']) ?></td>
          <td><?= (int) $item['quantity'] ?></td>
          <td><?= $item['weight'] !== null ? $item['weight'] : '0' ?></td>
          <td><span class="parcel-status-pill <?= $item['driver_received_at'] ? 'ok' : 'bad' ?>"><?= $item['driver_received_at'] ? 'Dispatched' : 'Not Dispatched' ?></span></td>
          <td><span class="parcel-status-pill <?= $item['driver_delivered_at'] ? 'ok' : 'bad' ?>"><?= $item['driver_delivered_at'] ? 'Received' : 'Not Received' ?></span></td>
          <td><span class="parcel-status-pill <?= $item['status']==='picked_up' ? 'ok' : 'bad' ?>"><?= $item['status']==='picked_up' ? 'Issued' : 'Not Issued' ?></span></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<?php if ($cancellable): ?>
<div id="lostModal" style="display:none; position:fixed; inset:0; background:rgba(11,22,36,0.5); z-index:50; align-items:center; justify-content:center;">
  <div class="admin-card" style="width:100%; max-width:380px;">
    <div class="admin-card-title" style="margin-bottom:14px;">Cancel parcel — <?= e($parcel['waybill_number'] ?: $parcel['parcel_code']) ?></div>
    <form method="post" action="/admin/parcels/<?= (int) $parcel['id'] ?>/lost">
      <?= csrf_field() ?>
      <div class="field" style="margin-bottom:16px;">
        <label>Reason</label>
        <textarea name="investigation_notes" rows="3" placeholder="Why is this parcel being cancelled?"></textarea>
      </div>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="admin-btn">Confirm cancel</button>
        <button type="button" class="admin-logout" style="width:auto; padding:10px 16px;" onclick="document.getElementById('lostModal').style.display='none';">Back</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
