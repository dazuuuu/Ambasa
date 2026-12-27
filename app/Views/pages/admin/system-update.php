<?php
/** @var array $pending, array|null $log */
?>
<div class="admin-card">
  <div class="admin-card-title" style="margin-bottom:4px;">Update</div>
  <p style="color:var(--admin-text-soft); font-size:0.86rem; margin:0 0 16px;">
    Applies any database changes the code needs that aren't on this server yet. Checked live against the database each time — nothing is recorded, so this always reflects what the server actually has.
  </p>

  <?php if ($log !== null): ?>
    <div class="admin-card" style="background:var(--admin-bg); margin-bottom:16px;">
      <div class="admin-card-title" style="margin-bottom:8px; font-size:0.9rem;">Update result</div>
      <?php if (empty($log)): ?>
        <p style="margin:0; color:var(--admin-text-soft); font-size:0.86rem;">Nothing to apply.</p>
      <?php else: ?>
        <ul style="margin:0; padding-left:18px; font-size:0.84rem;">
          <?php foreach ($log as $line): ?>
            <li style="margin-bottom:4px; color:<?= str_contains($line, 'FAILED') ? '#d33' : 'inherit' ?>;"><?= e($line) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($pending)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No updates. This server is up to date.</p>
  <?php else: ?>
    <p style="font-size:0.86rem; margin:0 0 12px;"><?= count($pending) ?> update<?= count($pending) === 1 ? '' : 's' ?> pending:</p>
    <ul style="margin:0 0 16px; padding-left:18px; font-size:0.84rem; color:var(--admin-text-soft);">
      <?php foreach ($pending as $file): ?>
        <li><?= e($file) ?></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="/admin/system/update" onsubmit="return confirm('Apply all pending updates now?');">
      <?= csrf_field() ?>
      <button type="submit" class="admin-btn">Update</button>
    </form>
  <?php endif; ?>
</div>
