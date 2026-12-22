<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <?php if ($waiting && !$failed): ?><meta http-equiv="refresh" content="4"><?php endif; ?>
  <title>Ticket payment</title>
  <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="admin-body">
  <main class="admin-card" style="max-width:520px;margin:10vh auto">
    <?php if ($failed): ?>
      <h1>Payment failed</h1><p>No ticket was issued. Check the payment before trying again.</p>
    <?php elseif ($waiting): ?>
      <h1>Waiting for M-Pesa</h1><p>Ask the passenger to approve the prompt. Keep this page open. The receipt will print once payment is confirmed.</p>
    <?php else: ?>
      <h1>Payment outstanding</h1><p>Check the payment in My tickets before collecting any balance. No paid receipt has been issued.</p>
    <?php endif; ?>
    <a href="/admin/bookings/trip/<?= $tripId ?>">Back to trip</a> · <a href="/admin/tickets">My tickets</a>
  </main>
</body>
</html>
