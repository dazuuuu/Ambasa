<?php
/** @var array $complaints */
$kindLabels = ['complaint' => 'Complaint', 'send_request' => 'Parcel Send Request'];
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Complaints &amp; Parcel Requests</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">
    Submitted from the public site's Parcels page. Open items are listed first.
  </p>
</div>

<?php if (!$complaints): ?>
  <div class="admin-card"><p style="color:var(--admin-text-soft); margin:0;">Nothing here yet.</p></div>
<?php endif; ?>

<?php foreach ($complaints as $c): ?>
  <div class="admin-card" style="margin-bottom:16px; <?= $c['status'] === 'resolved' ? 'opacity:0.6;' : '' ?>">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:8px;">
      <div>
        <span class="admin-badge" style="background:<?= $c['kind'] === 'complaint' ? 'var(--admin-pink, #d33)' : 'var(--admin-green)' ?>; color:#fff; padding:2px 10px; border-radius:999px; font-size:0.7rem; font-weight:700;">
          <?= e($kindLabels[$c['kind']] ?? $c['kind']) ?>
        </span>
        <strong style="margin-left:10px;"><?= e($c['subject']) ?></strong>
      </div>
      <span style="font-size:0.75rem; color:var(--admin-text-soft); white-space:nowrap;"><?= e(date('j M Y, H:i', strtotime($c['created_at']))) ?></span>
    </div>
    <p style="white-space:pre-line; font-size:0.86rem; margin:0 0 10px;"><?= e($c['message']) ?></p>
    <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-bottom:10px;">
      From <strong><?= e($c['customer_name']) ?></strong> (<?= e($c['customer_phone']) ?>)
      <?= $c['office_name'] ? ' &middot; ' . e($c['office_name']) . ' office' : '' ?>
      <?= $c['parcel_code'] ? ' &middot; Parcel ' . e($c['parcel_code']) : '' ?>
    </div>
    <?php if ($c['status'] !== 'resolved'): ?>
      <form method="post" action="/admin/complaints/<?= (int) $c['id'] ?>/resolve">
        <?= csrf_field() ?>
        <button type="submit" class="admin-btn" style="padding:6px 16px; font-size:0.8rem;">Mark Resolved</button>
      </form>
    <?php else: ?>
      <span style="font-size:0.78rem; color:var(--admin-green); font-weight:700;">Resolved</span>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
