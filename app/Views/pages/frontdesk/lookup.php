<div class="admin-card">
  <?php if (!$matches): ?>
    <p>No match. Enter the full ticket number, PNR, receipt or parcel code.</p>
  <?php endif; ?>
  <?php foreach ($matches as $match): ?>
    <article>
      <?php if (isset($match['parcel_code'])): ?>
        <h2>Parcel <?= e($match['parcel_code']) ?></h2>
        <p><?= e($match['item_name']) ?> · Recipient <?= e($match['recipient_name']) ?></p>
        <p>Sent <?= e($match['created_at']) ?></p>
      <?php else: ?>
        <h2>Ticket <?= e($match['receipt_number'] ?? '') ?></h2>
        <p><?= e($match['passenger_name']) ?> · Seat <?= e($match['seat_label'] ?: $match['seat_number']) ?></p>
        <p><?= e($match['travel_date'].' '.substr($match['departure_time'],0,5)) ?> · <?= e(ucfirst($match['payment_status'])) ?></p>
      <?php endif; ?>
      <p><?= e($match['origin'].' → '.$match['destination']) ?> · <?= e(ucfirst(str_replace('_',' ',$match['status']))) ?></p>
    </article>
  <?php endforeach; ?>
</div>
