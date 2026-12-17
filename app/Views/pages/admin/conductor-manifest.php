<?php /** @var int $tripId, array $passengers, array $parcels */
$parcels = $parcels ?? [];
?>
<div class="admin-card" style="margin-bottom:16px;">
  <a href="/admin/conductor/trips">&larr; Back to Today's Trips</a>
</div>

<div class="admin-card" style="margin-bottom:16px;">
  <div class="admin-card-title" style="margin-bottom:12px;">Passenger Manifest</div>
  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No passengers booked yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="admin-excel-table">
        <thead><tr><th>Seat</th><th>Passenger</th><th>Phone</th><th>Pickup</th><th>Dropoff</th><th>Boarded</th></tr></thead>
        <tbody>
          <?php foreach ($passengers as $p): ?>
            <tr>
              <td><?= e($p['seat_label'] ?: $p['seat_number']) ?></td>
              <td><?= e($p['passenger_name']) ?></td>
              <td><?= e($p['phone'] ?: '—') ?></td>
              <td><?= e($p['pickup_point'] ?: '—') ?></td>
              <td><?= e($p['dropoff_point'] ?? '') !== '' ? e($p['dropoff_point']) : '—' ?></td>
              <td>
                <form method="post" action="/admin/conductor/passenger/<?= (int) $p['id'] ?>/boarded">
                  <?= csrf_field() ?>
                  <input type="hidden" name="boarded" value="<?= $p['boarded'] ? '0' : '1' ?>">
                  <button type="submit" class="<?= $p['boarded'] ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:4px 10px; font-size:0.78rem;">
                    <?= $p['boarded'] ? 'Boarded ✓' : 'Mark Boarded' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:12px;">My parcels on this trip</div>
  <?php if (empty($parcels)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">You have no parcels on this trip.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="admin-excel-table">
        <thead><tr><th>Code</th><th>Item</th><th>Sender</th><th>Recipient</th><th>Destination</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($parcels as $parcel): ?>
            <tr>
              <td><?= e($parcel['parcel_code']) ?></td>
              <td><?= e($parcel['item_name']) ?></td>
              <td><?= e($parcel['sender_name']) ?> <span style="color:var(--admin-text-soft);">(<?= e($parcel['sender_phone']) ?>)</span></td>
              <td><?= e($parcel['recipient_name']) ?> <span style="color:var(--admin-text-soft);">(<?= e($parcel['recipient_phone']) ?>)</span></td>
              <td><?= e($parcel['destination']) ?></td>
              <td><?= e(ucfirst(str_replace('_', ' ', $parcel['status']))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
