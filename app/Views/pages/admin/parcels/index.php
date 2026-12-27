<?php
/** @var array $parcels, string $status, string $q, int $page, int $pages, string $mode */
$mode = $mode ?? '';
?>
<div class="admin-card" style="margin-bottom:16px;">
  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px;">
    <div>
      <div style="margin:0; font-size:1rem; font-weight:400; text-transform:none; letter-spacing:normal; color:#1b2a3c;">Parcel list</div>
      <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:4px 0 0;">List of all parcels send on the system.</p>
    </div>
    <div style="display:flex; gap:8px; align-items:center;">
      <form method="get" action="/admin/parcels" style="display:flex; gap:8px;">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name or parcel code">
        <button type="submit" class="admin-logout" style="width:auto; padding:9px 16px; background:#6c757d; color:white; border:none;">Search</button>
      </form>
      <a href="/admin/parcels/send" class="admin-btn" style="background:#3cb043; width:auto; padding:9px 16px; text-decoration:none;">Add parcel</a>
    </div>
  </div>
</div>

<?php if (isset($_GET['error']) && $_GET['error'] === 'id_mismatch'): ?>
  <div class="admin-auth-error" style="margin-bottom:16px;">That ID number doesn't match the recipient on record — verify and try again.</div>
<?php endif; ?>

<?= component('booking/parcel-confirmation') ?>

<div class="admin-card">
  <?php if (empty($parcels)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No parcels here.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Parcel Code</th><th>Sender</th><th>Phone Number</th><th>Receiver</th><th>Phone Number</th>
          <th>From</th><th>To</th><th>Dispatch Status</th><th>Received Status</th><th>Payment Status</th><th>Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($parcels as $p): ?>
          <tr>
            <td style="font-weight:700;"><a href="/admin/parcels/<?= (int) $p['id'] ?>" style="color:inherit; font-weight:700;"><?= e($p['waybill_number'] ?: $p['parcel_code']) ?></a></td>
            <td><?= e($p['sender_name']) ?></td>
            <td><?= e($p['sender_phone']) ?></td>
            <td><?= e($p['recipient_name']) ?></td>
            <td><?= e($p['recipient_phone']) ?></td>
            <td><?= e($p['origin']) ?></td>
            <td><?= e($p['destination']) ?></td>
            <td><span class="parcel-status-pill <?= $p['driver_received_at'] ? 'ok' : 'bad' ?>"><?= $p['driver_received_at'] ? 'Dispatched' : 'Not Dispatched' ?></span></td>
            <td><span class="parcel-status-pill <?= $p['driver_delivered_at'] ? 'ok' : 'bad' ?>"><?= $p['driver_delivered_at'] ? 'Received' : 'Not Received' ?></span></td>
            <td><span class="parcel-status-pill <?= $p['all_paid'] ? 'ok' : 'bad' ?>"><?= $p['all_paid'] ? 'Paid' : 'Pending' ?></span></td>
            <td><a href="/admin/parcels/<?= (int) $p['id'] ?>" style="color:#c0271f; font-weight:600;">Edit</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php if ($pages > 1): ?>
      <div class="admin-pagination" style="display:flex; gap:6px; margin-top:16px; flex-wrap:wrap;">
        <a class="admin-logout <?= $page<=1 ? 'disabled' : '' ?>" style="width:auto; padding:6px 12px; text-decoration:none;" href="?<?= http_build_query(['q'=>$q,'status'=>$status,'mode'=>$mode,'page'=>1]) ?>">First</a>
        <a class="admin-logout <?= $page<=1 ? 'disabled' : '' ?>" style="width:auto; padding:6px 12px; text-decoration:none;" href="?<?= http_build_query(['q'=>$q,'status'=>$status,'mode'=>$mode,'page'=>max(1,$page-1)]) ?>">&lt;</a>
        <?php for ($i=1;$i<=$pages;$i++): ?>
          <a class="<?= $i===$page ? 'admin-btn' : 'admin-logout' ?>" style="width:auto; padding:6px 12px; text-decoration:none;" href="?<?= http_build_query(['q'=>$q,'status'=>$status,'mode'=>$mode,'page'=>$i]) ?>"><?= $i ?></a>
        <?php endfor; ?>
        <a class="admin-logout <?= $page>=$pages ? 'disabled' : '' ?>" style="width:auto; padding:6px 12px; text-decoration:none;" href="?<?= http_build_query(['q'=>$q,'status'=>$status,'mode'=>$mode,'page'=>min($pages,$page+1)]) ?>">&gt;</a>
        <a class="admin-logout <?= $page>=$pages ? 'disabled' : '' ?>" style="width:auto; padding:6px 12px; text-decoration:none;" href="?<?= http_build_query(['q'=>$q,'status'=>$status,'mode'=>$mode,'page'=>$pages]) ?>">Last</a>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
