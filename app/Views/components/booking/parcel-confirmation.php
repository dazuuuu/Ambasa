<?php
$batch = $_SESSION['parcel_batch'] ?? null;
if (!$batch || $batch['user']!==$_SESSION['admin_id'] || (int)($_GET['receipt'] ?? 0)!==$batch['items'][0]['id']) return;
?>
<section class="admin-card" style="margin-bottom:16px;flex:none;border-left:4px solid var(--admin-green)">
  <h2>Parcels booked · KES <?= number_format($batch['total'],2) ?></h2>
  <?php if ($batch['notice']): ?><p><?= e($batch['notice']) ?></p><?php endif; ?>
  <?php foreach ($batch['items'] as $item): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:12px 0;border-top:1px solid var(--admin-border)">
      <div style="overflow-wrap:anywhere">
        <div><span style="color:var(--admin-text-soft);font-size:0.78rem;">Code</span> <strong><?= e($item['code']) ?></strong></div>
        <div><span style="color:var(--admin-text-soft);font-size:0.78rem;">Name</span> <?= e($item['item_name']) ?></div>
        <div><span style="color:var(--admin-text-soft);font-size:0.78rem;">Type</span> <?= e($item['packaging_type']) ?> · KES <?= number_format($item['cost'],2) ?></div>
      </div>
      <a href="/admin/receipt/parcel/<?= (int)$item['id'] ?>?stage=send" target="_blank" rel="noopener" class="admin-btn">Print receipt</a>
    </div>
  <?php endforeach; ?>
</section>
