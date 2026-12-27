<?php
/**
 * Read-only passenger listing for a trip whose travel date has already
 * passed — same columns as the Passenger Manifest table, minus the parcel,
 * check-in, onboarded and action columns, since none of that applies once
 * the trip is over. Shared by the admin Travel List page and the frontdesk
 * trip page so both show the same shape for history.
 *
 * @var array $trip        The trip row (origin/destination fallbacks).
 * @var array $passengers  trip_passengers rows (payment_status != 'failed', or kept for history).
 */
$passengers = $passengers ?? [];
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin:0 0 16px;">Passengers on this trip (<?= count($passengers) ?>)</div>
  <?php if (empty($passengers)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No passengers were booked on this trip.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table class="admin-excel-table">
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
            <th>Original Amount</th>
            <th>Top-up</th>
            <th>Final Amount</th>
            <th>Pay</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($passengers as $i => $r): ?>
            <?php
              $original = (float) ($r['amount'] ?? 0);
              $final = (float) ($r['amount_paid'] ?? 0);
              $topUp = $final - $original > 0 ? $final - $original : 0;
            ?>
            <tr>
              <td><?= $i + 1 ?></td>
              <td><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
              <td><?= e($r['receipt_number'] ?: '—') ?></td>
              <td><?= e($r['pickup_point'] ?: $trip['origin']) ?></td>
              <td><?= e($r['dropoff_point'] ?: $trip['destination']) ?></td>
              <td><?= e($r['seat_label'] ?: $r['seat_number']) ?></td>
              <td><?= e($r['passenger_name']) ?></td>
              <td><?= e($r['phone'] ?: '—') ?></td>
              <td><?= e($r['id_number'] ?: '—') ?></td>
              <td><?= number_format($original, 2) ?></td>
              <td><?= number_format($topUp, 2) ?></td>
              <td><?= number_format($final, 2) ?></td>
              <td><?= e($r['payment_status'] === 'failed' ? '—' : ucfirst($r['payment_method'] ?: 'pending')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
