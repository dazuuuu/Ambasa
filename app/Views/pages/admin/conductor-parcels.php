<?php /** @var array $trips, bool $linked, string $from, string $to */ ?>
<div class="admin-card">
  <div class="admin-card-title">Parcels</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">Every parcel riding on your assigned bus's trip(s) in the date range below — your route only.</p>
  <form method="get" action="/admin/conductor/parcels" class="admin-row admin-row-2b" style="margin-bottom:16px;">
    <div class="field">
      <label>From</label>
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </div>
    <div class="field">
      <label>To</label>
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </div>
    <div class="field" style="align-self:end;">
      <button type="submit" class="admin-btn" style="width:auto; padding:9px 20px;">Search</button>
    </div>
  </form>

  <?php if (!$linked): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">This account isn't linked to a staff record yet, so no bus assignment could be found. Ask a superadmin to check it.</p>
  <?php elseif (empty($trips)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No trips assigned to you in this date range.</p>
  <?php else: ?>
    <?php foreach ($trips as $trip): ?>
      <div class="admin-card-title" style="font-size:.95rem;margin:18px 0 10px;">
        <?= e($trip['origin']) ?> &rsaquo; <?= e($trip['destination']) ?>
        <span style="font-weight:400;color:var(--admin-text-soft);font-size:.8rem;">
          &middot; <?= e(date('d M Y', strtotime($trip['travel_date']))) ?>
          &middot; <?= e($trip['bus_name']) ?> (<?= e($trip['plate_number']) ?>) &middot; Departs <?= e(date('H:i', strtotime($trip['departure_time']))) ?>
        </span>
      </div>
      <?php if (empty($trip['parcels'])): ?>
        <p style="color:var(--admin-text-soft); font-size:0.85rem;">No parcels on this trip.</p>
      <?php else: ?>
        <div style="overflow-x:auto;">
        <table class="admin-table">
          <thead><tr><th>Code</th><th>Item</th><th>Sender</th><th>Recipient</th><th>Destination</th><th>Status</th><th>On board</th><th>Arrived</th></tr></thead>
          <tbody>
            <?php foreach ($trip['parcels'] as $parcel): ?>
              <tr>
                <td><?= e($parcel['parcel_code']) ?></td>
                <td><?= e($parcel['item_name']) ?></td>
                <td><?= e($parcel['sender_name']) ?></td>
                <td><?= e($parcel['recipient_name']) ?></td>
                <td><?= e($parcel['destination']) ?></td>
                <td><?= e(ucfirst(str_replace('_',' ',$parcel['status']))) ?></td>
                <td>
                  <form method="post" action="/admin/conductor/parcel/<?= (int) $parcel['id'] ?>/loaded">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="/admin/conductor/parcels?from=<?= e($from) ?>&to=<?= e($to) ?>">
                    <input type="hidden" name="loaded" value="<?= $parcel['conductor_loaded_at'] ? '0' : '1' ?>">
                    <button type="submit" class="<?= $parcel['conductor_loaded_at'] ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:5px 10px; font-size:0.74rem;">
                      <?= $parcel['conductor_loaded_at'] ? 'On board ✓' : 'Mark on board' ?>
                    </button>
                  </form>
                </td>
                <td>
                  <form method="post" action="/admin/conductor/parcel/<?= (int) $parcel['id'] ?>/arrived">
                    <?= csrf_field() ?>
                    <input type="hidden" name="return" value="/admin/conductor/parcels?from=<?= e($from) ?>&to=<?= e($to) ?>">
                    <input type="hidden" name="arrived" value="<?= $parcel['conductor_arrived_at'] ? '0' : '1' ?>">
                    <button type="submit" class="<?= $parcel['conductor_arrived_at'] ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:5px 10px; font-size:0.74rem;">
                      <?= $parcel['conductor_arrived_at'] ? 'Arrived ✓' : 'Mark arrived' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr><th colspan="8" style="text-align:right;">Total parcels: <?= count($trip['parcels']) ?></th></tr>
          </tfoot>
        </table>
        </div>
      <?php endif; ?>
    <?php endforeach; ?>
  <?php endif; ?>
</div>
