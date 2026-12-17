<div class="admin-card">
  <form method="get" class="desk-row">
    <label>Travel date<input type="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($browseDate) ?>"></label>
    <button class="admin-btn">Show departures</button>
  </form>
  <table class="admin-table">
    <thead><tr><th>Route</th><th>Departure</th><th>Bus</th><th>Fare</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($trips as $t): ?>
      <tr><td><?= e($t['origin'].' → '.$t['destination']) ?></td><td><?= e($t['departure_time']) ?></td>
      <td><?= e($t['bus_name']) ?></td><td>KES <?= money($t['price']) ?></td>
      <td><a class="admin-btn" href="/admin/bookings/trip/<?= (int)$t['id'] ?>">Select seat</a></td></tr>
    <?php endforeach; ?>
    <?php if (!$trips): ?><tr><td colspan="5">No departures for this date.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
