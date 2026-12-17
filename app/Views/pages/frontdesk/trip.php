<p><?= e($trip['origin'].' → '.$trip['destination'].' · '.$trip['travel_date'].' · '.$trip['departure_time'].' · '.$trip['bus_name']) ?></p>
<?php if (isset($_GET['ticket']) || isset($_GET['transferred'])) require __DIR__.'/tickets.php'; ?>
<?php if ($trip['status']==='scheduled'): ?>
  <?php require __DIR__.'/../../components/booking/walkin.php'; ?>
<?php endif; ?>
<?php if (!isset($_GET['ticket']) && !isset($_GET['transferred'])) require __DIR__.'/tickets.php'; ?>
