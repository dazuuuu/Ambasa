<?php if (isset($page)): ?>
<?= component('booking/parcel-confirmation') ?>
<nav>
  <?php foreach (['all'=>'All mine','sent'=>'Sent by me','received'=>'Received by me'] as $key=>$label): ?>
    <a class="<?= $mode===$key?'admin-btn':'admin-logout' ?>" href="?mode=<?= $key ?>"><?= $label ?></a>
  <?php endforeach; ?>
</nav>
<?php else: ?>
<form class="desk-row" method="get">
  <label>Parcel code <input required name="code" autocomplete="off"></label>
  <button class="admin-btn">Find for release</button>
</form>
<?php endif; ?>
<div class="admin-card">
<?php if (isset($_GET['error'])): ?><p>Release failed. Verify the recipient ID.</p><?php endif; ?>
<table class="admin-table">
<thead><tr><th>Code</th><th>Recipient</th><th>Journey</th><th>Status</th><th><?= isset($page)?'My activity':'Release' ?></th></tr></thead>
<tbody>
<?php foreach (array_slice($parcels,0,isset($page)?50:null) as $p): ?>
<tr><td><?= e($p['parcel_code']) ?><br><?= e($p['item_name']) ?></td><td><?= e($p['recipient_name']) ?></td><td><?= e($p['origin'].' → '.$p['destination']) ?></td>
<td><?= e($p['status']) ?></td><td>
<?php if (isset($page)): ?>
<?php if ((int)$p['received_by']===(int)$_SESSION['admin_id']): ?>
Received <?= e($p['received_at']) ?><br>
<?php endif; ?>
<?php if ((int)$p['recorded_by']===(int)$_SESSION['admin_id']): ?>
Sent <?= e($p['created_at']) ?> · KES <?= number_format($p['amount_paid'],2) ?> · <a target="_blank" rel="noopener" href="/admin/receipt/parcel/<?= (int)$p['id'] ?>">Receipt</a>
<?php endif; ?>
<?php else: ?>
<form method="post" action="/admin/parcels/<?= (int)$p['id'] ?>/pickup"><?= csrf_field() ?>
<input type="hidden" name="code" value="<?= e($p['parcel_code']) ?>">
<label>Recipient ID<input name="id_number" required></label><button class="admin-btn">Release</button></form>
<?php endif; ?>
</td></tr>
<?php endforeach; ?>
<?php if (!$parcels): ?><tr><td colspan="5">No parcels found.</td></tr><?php endif; ?>
</tbody></table>
<?php if (isset($page) && $page>1): ?><a href="?mode=<?= e($mode) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?>
<?php if (isset($page) && count($parcels)>50): ?><a href="?mode=<?= e($mode) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?>
</div>
