<?php if (isset($search)): ?>
<?php $filters = ['q'=>$search] + ($travel ? ['from'=>$from,'to'=>$to,'trip_id'=>$tripId] : []); ?>
<form method="get" class="admin-card desk-row no-print">
  <?php if ($travel): ?>
    <label>From
      <input type="date" name="from" value="<?= e($from) ?>" required>
    </label>
    <label>To
      <input type="date" name="to" value="<?= e($to) ?>" required>
    </label>
    <label>Departure
      <select name="trip_id" onchange="this.form.requestSubmit()">
        <option value="0">All departures</option>
        <?php foreach ($trips as $run): ?>
          <option value="<?= (int)$run['id'] ?>" <?= $tripId===(int)$run['id'] ? 'selected' : '' ?>>
            <?= e(($run['travel_date'] ?? '').' '.substr($run['departure_time'],0,5).' · '.$run['origin'].' → '.$run['destination'].' · '.$run['bus_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
  <?php endif; ?>
  <label>Passenger, phone, route, receipt or PNR
    <input name="q" value="<?= e($search) ?>">
  </label>
  <button class="admin-btn"><?= $travel ? 'Show travel list' : 'Search my tickets' ?></button>
  <?php if ($travel): ?>
    <a class="admin-logout" href="<?= $tripId ? '/admin/reports/manifest/'.$tripId : '/admin/reports/manifest-trips?date='.e($from) ?>">Passenger Manifest</a>
    <button class="admin-logout" type="button" onclick="window.print()">Print</button>
  <?php endif; ?>
</form>
<?php endif; ?>
<div class="admin-card">
  <h2>My tickets<?= isset($trip) ? ' on this trip' : (!empty($travel) ? ' · '.e($from).' to '.e($to) : '') ?></h2>
  <?php if (isset($_GET['transferred'])): ?><p>Seat transferred. Use Notify to send the new passenger a trip reminder.</p><?php endif; ?>
  <table class="admin-table">
    <thead><tr><th>Passenger</th><th>Journey</th><th>Seat</th><th>Channel</th><th>Receipt</th><th>Paid</th><th class="no-print">Actions</th></tr></thead>
    <tbody>
    <?php foreach (array_slice($passengers,0,isset($page)?50:null) as $p): ?>
      <?php $journey = $trip ?? $p; $url = '/admin/bookings/passenger/'.(int)$p['id']; ?>
      <tr>
        <td><?= e($p['passenger_name']) ?><br><?= e($p['phone']) ?></td>
        <td><a href="/admin/bookings/trip/<?= (int)$p['trip_id'] ?>"><?= e($journey['origin'].' → '.$journey['destination']) ?></a><br><?= e($journey['travel_date'].' · '.substr($journey['departure_time'],0,5)) ?></td>
        <td><?= e($p['seat_label'] ?? (string)$p['seat_number']) ?></td>
        <td><span style="background:<?= $p['channel']==='office' ? '#722ed1' : '#2f7bd6' ?>; color:white; padding:2px 10px; border-radius:4px; font-size:0.76rem; font-weight:700; white-space:nowrap;"><?= $p['channel']==='office' ? 'OFFICE' : 'ONLINE' ?></span></td>
        <td><a target="_blank" rel="noopener" href="/admin/receipt/ticket/<?= (int)$p['id'] ?>"><?= e($p['receipt_number']) ?></a></td>
        <td>KES <?= number_format($p['amount_paid'],2) ?><br><?= e($p['payment_status']) ?></td>
        <td class="no-print">
          <?php if ($journey['status']==='scheduled' && !$p['boarded']): ?>
            <?php if ($p['channel']==='online' && $p['payment_status']==='pending'): ?>
              <form method="post" action="/admin/online-approvals/<?= e($p['group_token']) ?>/approve" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                <button type="submit" class="admin-btn">Approve</button>
              </form>
            <?php endif; ?>
            <?php if ($p['payment_status']==='pending'): ?>
              <form method="post" action="<?= $url ?>/collect-payment" onsubmit="return confirm('Confirm the balance has been received?')"><?= csrf_field() ?>
              <button class="admin-btn">Collect KES <?= number_format($p['amount']-$p['amount_paid'],2) ?></button></form>
            <?php elseif (\App\Services\SeatTransfer::allowed($_SESSION,$journey,$p)): ?>
              <form method="post" action="<?= $url ?>/notify"><?= csrf_field() ?><button class="admin-logout">Notify</button></form>
              <a href="/admin/luggage?ticket=<?= rawurlencode($p['receipt_number']) ?>">Add luggage</a>
              <details><summary>Transfer seat</summary>
                <form method="post" action="<?= $url ?>/transfer" onsubmit="return confirm('Transfer this ticket at no extra charge?')">
                  <?= csrf_field() ?><input type="hidden" name="previous_name" value="<?= e($p['passenger_name']) ?>">
                  <label>New passenger<input required name="passenger_name" maxlength="150"></label>
                  <label>Phone<input required type="tel" data-local-mobile name="phone"></label>
                  <button class="admin-btn">Transfer</button>
                </form>
              </details>
            <?php endif; ?>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$passengers): ?><tr><td colspan="7">No matching tickets.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($passengers): $shown = array_slice($passengers,0,isset($page)?50:null); ?>
    <tfoot>
      <tr>
        <th colspan="5" style="text-align:right;">Total (<?= count($shown) ?>)</th>
        <th>KES <?= number_format(array_sum(array_column($shown,'amount_paid')),2) ?></th>
        <th class="no-print"></th>
      </tr>
    </tfoot>
    <?php endif; ?>
  </table>
  <?php if (isset($page) && $page>1): ?><a href="?<?= e(http_build_query($filters+['page'=>$page-1])) ?>">Previous</a><?php endif; ?>
  <?php if (isset($page) && count($passengers)>50): ?><a href="?<?= e(http_build_query($filters+['page'=>$page+1])) ?>">Next</a><?php endif; ?>
</div>
