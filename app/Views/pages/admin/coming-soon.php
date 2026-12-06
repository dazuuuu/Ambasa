<?php
/** @var string $featureLabel */
?>
<div class="admin-card" style="text-align:center; padding:60px 24px;">
  <div style="width:64px; height:64px; border-radius:16px; background:rgba(139,111,240,0.12); display:flex; align-items:center; justify-content:center; margin:0 auto 22px;">
    <svg viewBox="0 0 24 24" fill="none" stroke="var(--admin-purple)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="width:30px; height:30px;">
      <path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>
    </svg>
  </div>
  <div class="admin-card-title" style="margin-bottom:8px;">Coming Soon</div>
  <h2 style="font-size:1.2rem; margin:0 0 10px; text-transform:none;"><?= e($featureLabel) ?></h2>
  <p style="color:var(--admin-text-soft); font-size:0.9rem; max-width:360px; margin:0 auto;">
    This feature is still being built and will be available in an upcoming update.
  </p>
</div>
