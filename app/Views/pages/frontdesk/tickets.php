<?php if (isset($search)): ?>
<form method="get" class="admin-card desk-row"><label>Passenger, phone, route, receipt or PNR
<input name="q" value="<?= e($search) ?>"></label><button class="admin-btn">Search my tickets</button></form>
<?php endif; ?>
<div class="admin-card">
  <h2>My tickets<?= isset($trip) ? ' on this trip' : '' ?></h2>
  <?php if (isset($_GET['transferred'])): ?><p>Seat transferred. Use Notify to send the new passenger a trip reminder.</p><?php endif; ?>
  <table class="admin-table">
    <thead><tr><th>Passenger</th><th>Journey</th><th>Seat</th><th>Receipt</th><th>Paid</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach (array_slice($passengers,0,isset($page)?50:null) as $p): ?>
      <?php $journey = $trip ?? $p; $url = '/admin/bookings/passenger/'.(int)$p['id']; ?>
      <tr>
        <td><?= e($p['passenger_name']) ?><br><?= e($p['phone']) ?></td>
        <td><a href="/admin/bookings/trip/<?= (int)$p['trip_id'] ?>"><?= e($journey['origin'].' → '.$journey['destination']) ?></a><br><?= e($journey['travel_date']) ?></td>
        <td><?= e($p['seat_label'] ?? (string)$p['seat_number']) ?></td>
        <td><a target="_blank" rel="noopener" href="/admin/receipt/ticket/<?= (int)$p['id'] ?>"><?= e($p['receipt_number']) ?></a></td>
        <td>KES <?= number_format($p['amount_paid'],2) ?><br><?= e($p['payment_status']) ?></td>
        <td>
          <?php if ($journey['status']==='scheduled' && !$p['boarded']): ?>
            <?php if ($p['payment_status']==='pending'): ?>
              <form method="post" action="<?= $url ?>/collect-payment" onsubmit="return confirm('Confirm the balance has been received?')"><?= csrf_field() ?>
              <button class="admin-btn">Collect KES <?= number_format($p['amount']-$p['amount_paid'],2) ?></button></form>
            <?php elseif (\App\Services\SeatTransfer::allowed($_SESSION,$journey,$p)): ?>
              <form method="post" action="<?= $url ?>/notify"><?= csrf_field() ?><button class="admin-logout">Notify</button></form>
              <a href="/admin/extra-sales?ticket=<?= rawurlencode($p['receipt_number']) ?>">Upgrade or add luggage</a>
              <details><summary>Transfer seat</summary>
                <form method="post" action="<?= $url ?>/transfer" onsubmit="return confirm('Transfer this ticket at no extra charge?')">
                  <?= csrf_field() ?><input type="hidden" name="previous_name" value="<?= e($p['passenger_name']) ?>">
                  <label>New passenger<input required name="passenger_name" maxlength="150"></label>
                  <label>Phone<input required type="tel" name="phone"></label>
                  <button class="admin-btn">Transfer</button>
                </form>
              </details>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$passengers): ?><tr><td colspan="6">No matching tickets.</td></tr><?php endif; ?>
    </tbody>
  </table>
  <?php if (isset($page) && $page>1): ?><a href="?page=<?= $page-1 ?>&amp;q=<?= rawurlencode($search) ?>">Previous</a><?php endif; ?>
  <?php if (isset($page) && count($passengers)>50): ?><a href="?page=<?= $page+1 ?>&amp;q=<?= rawurlencode($search) ?>">Next</a><?php endif; ?>
</div>
