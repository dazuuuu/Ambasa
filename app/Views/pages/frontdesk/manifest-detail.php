<?php /** @var array $trip, array $rows, array $tripSummary, bool $showAmt */ ?>
<div class="admin-card">
  <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
    <div>
      <div class="admin-card-title" style="margin-bottom:2px;">Passenger manifest</div>
      <div style="font-size:0.78rem; color:#777;">Date / Trip / Schedule for this bus.</div>
    </div>
    <div style="white-space:nowrap;">
      <a href="/admin/reports/manifest/<?= (int) $trip['id'] ?>?amt=1" class="admin-logout" style="width:auto; padding:6px 12px; font-size:0.76rem; text-decoration:none; background:#2c3e50; color:#fff; border-color:#2c3e50; <?= $showAmt ? 'font-weight:700;' : '' ?>">Manifest with amt</a>
      <a href="/admin/reports/manifest/<?= (int) $trip['id'] ?>?amt=0" class="admin-btn" style="width:auto; padding:6px 12px; font-size:0.76rem; text-decoration:none; <?= !$showAmt ? 'font-weight:700;' : '' ?>">Manifest</a>
    </div>
  </div>

  <div style="display:flex; flex-wrap:wrap; gap:12px; margin:14px 0; font-size:0.82rem;">
    <div><strong>Date:</strong> <?= e($trip['travel_date']) ?></div>
    <div><strong>Trip:</strong> <?= e($trip['origin']) ?>-<?= e($trip['destination']) ?></div>
    <div><strong>Schedule:</strong> <?= e(date('H:i', strtotime($trip['departure_time']))) ?></div>
    <div><strong>Office:</strong> <?= e($trip['office_name'] ?? '—') ?></div>
    <div><strong>Passengers:</strong> <?= count($rows) ?></div>
  </div>

  <div style="overflow-x:auto;">
  <table class="admin-table">
    <thead>
      <tr>
        <th>#</th>
        <th>Booking Date</th>
        <th>Booking ID</th>
        <th>Pickup</th>
        <th>Dropoff</th>
        <th>Seat</th>
        <th>Name</th>
        <th>Phone</th>
        <th>National ID</th>
        <th>Check In Status</th>
        <th>Onboarded</th>
        <th>Action</th>
        <?php if ($showAmt): ?>
          <th>Original Amount</th>
          <th>Top-up</th>
          <th>Final Amount</th>
          <th>Pay</th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="<?= $showAmt ? 16 : 12 ?>">No passengers booked for this trip.</td></tr>
      <?php else: ?>
        <?php foreach ($rows as $i => $row): ?>
          <?php
            $original = (float) ($row['amount'] ?? 0);
            $final = (float) ($row['amount_paid'] ?? 0);
            $topUp = $final - $original > 0 ? $final - $original : 0;
          ?>
          <tr>
            <td><?= $i + 1 ?></td>
            <td><?= e(date('M j, Y', strtotime($row['created_at']))) ?></td>
            <td><?= e($row['receipt_number'] ?: '—') ?></td>
            <td><?= e($row['pickup_point'] ?: $trip['origin']) ?></td>
            <td><?= e($row['dropoff_point'] ?: $trip['destination']) ?></td>
            <td><?= e($row['seat_label'] ?: $row['seat_number']) ?></td>
            <td><?= e($row['passenger_name'] ?? '—') ?></td>
            <td><?= e($row['phone'] ?: '—') ?></td>
            <td><?= e($row['id_number'] ?: '—') ?></td>
            <td><?= $row['payment_status'] === 'failed' ? 'Reset' : ($row['boarded'] ? 'Checked In' : 'Yet To Check In') ?></td>
            <td><?= $row['payment_status'] !== 'failed' && $row['boarded'] ? 'Yes' : 'No' ?></td>
            <td style="white-space:nowrap;"><a href="/admin/receipt/ticket/<?= (int) $row['id'] ?>?reprint=1" target="_blank" class="admin-btn" style="padding:4px 10px; font-size:0.78rem; text-decoration:none;">Print</a></td>
            <?php if ($showAmt): ?>
              <td><?= number_format($original, 2) ?></td>
              <td><?= number_format($topUp, 2) ?></td>
              <td><?= number_format($final, 2) ?></td>
              <td><?= e($row['payment_method'] ?? '—') ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <?php if ($rows): ?>
      <tfoot>
        <tr>
          <th colspan="<?= $showAmt ? 12 : 11 ?>" style="text-align:right;">Total (<?= count($rows) ?> passenger<?= count($rows) === 1 ? '' : 's' ?>)</th>
          <?php if ($showAmt): ?>
            <th><?= number_format(array_sum(array_column($rows, 'amount')), 2) ?></th>
            <th></th>
            <th><?= number_format(array_sum(array_column($rows, 'amount_paid')), 2) ?></th>
            <th></th>
          <?php endif; ?>
        </tr>
      </tfoot>
    <?php endif; ?>
  </table>
  </div>
</div>

<?= component('shared/trip-summary', ['summary' => $tripSummary]) ?>
