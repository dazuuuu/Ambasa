<?php if (empty($schedule)): ?>
  <?= component('booking/trip-header', ['trip'=>$trip, 'deskBooking'=>true]) ?>
<?php endif; ?>
<?php if (isset($_GET['held'])): ?>
  <p role="status">Payment outstanding. Collect the balance below to issue the ticket.</p>
<?php endif; ?>
<?php if (isset($_GET['prompt_failed'])): ?>
  <p role="alert" class="admin-auth-error">The M-Pesa prompt could not be sent. Payment is outstanding. Check the booking below before collecting payment.</p>
<?php endif; ?>
<?php $isPast = $isPast ?? false; ?>
<?php if ($trip['status']==='scheduled' || $isPast): ?>
  <?php require __DIR__.'/../../components/booking/walkin.php'; ?>
<?php else: ?>
  <p>This departure is closed for booking.</p>
<?php endif; ?>
<?php if ($isPast): ?>
  <?= component('shared/past-bookings-table', ['trip' => $trip, 'passengers' => $passengers]) ?>
<?php elseif ($passengers): ?>
  <details class="admin-card" id="myTickets" <?= isset($_GET['held']) || isset($_GET['transferred']) || isset($_GET['prompt_failed']) ? 'open' : '' ?>>
    <summary style="cursor:pointer">My tickets on this trip (<?= count($passengers) ?>)</summary>
    <?php require __DIR__.'/tickets.php'; ?>
  </details>
<?php endif; ?>

<?= component('shared/trip-summary', ['summary' => $tripSummary]) ?>
