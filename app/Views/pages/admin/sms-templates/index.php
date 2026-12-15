<?php
/** @var array $byCategory, bool $saved */
$categoryLabels = [
    'ticket' => 'Tickets & Travel',
    'parcel' => 'Parcels',
    'notice' => 'Office Notices',
    'marketing' => 'Offers & Promotions',
    'general' => 'General',
];
?>
<div class="admin-card" style="margin-bottom:20px;">
  <div class="admin-card-title" style="margin-bottom:10px;">SMS Templates</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0 0 10px;">
    Every automatic text message the system sends, in one place. Edit the wording any time — the curly-brace
    placeholders (e.g. <code>{name}</code>, <code>{seat}</code>) are filled in automatically when a message is sent,
    so keep them exactly as shown. Turning a template off stops that message type from sending at all.
  </p>
  <a href="/admin/sms-templates/broadcast" class="admin-btn" style="display:inline-block; margin-right:10px;">Send Office Notice / Promotion</a>
  <a href="/admin/sms-templates/test" class="admin-btn" style="display:inline-block; background:var(--admin-green, #1f9d55);">Test SMS</a>
</div>

<?php if ($saved): ?>
  <div class="admin-card" style="margin-bottom:20px; border-color:var(--admin-green);">
    <strong style="color:var(--admin-green);">Saved.</strong> The template is updated and will be used for every new message from now on.
  </div>
<?php endif; ?>

<?php foreach ($byCategory as $category => $templates): ?>
  <div class="admin-card" style="margin-bottom:20px;">
    <div class="admin-card-title" style="margin-bottom:14px;"><?= e($categoryLabels[$category] ?? ucfirst($category)) ?></div>

    <?php foreach ($templates as $t): ?>
      <form method="post" action="/admin/sms-templates/<?= (int) $t['id'] ?>" style="margin-bottom:18px; padding-bottom:18px; border-bottom:1px solid var(--admin-border, #2a2d3d);">
        <?= csrf_field() ?>
        <div style="display:flex; justify-content:space-between; align-items:baseline; gap:12px; margin-bottom:6px;">
          <strong style="font-size:0.9rem;"><?= e($t['label']) ?></strong>
          <label style="font-size:0.78rem; color:var(--admin-text-soft); display:flex; align-items:center; gap:6px; white-space:nowrap;">
            <input type="checkbox" name="is_active" value="1" <?= $t['is_active'] ? 'checked' : '' ?>> Active
          </label>
        </div>
        <textarea name="body" rows="3" style="width:100%; font-family:inherit; font-size:0.85rem; padding:10px; border-radius:8px; background:#11131d; color:#f0f1f7; border:1px solid var(--admin-border, #2a2d3d);"><?= e($t['body']) ?></textarea>
        <?php if ($t['placeholders']): ?>
          <div style="font-size:0.75rem; color:var(--admin-text-soft); margin-top:6px;">Placeholders: <code><?= e($t['placeholders']) ?></code></div>
        <?php endif; ?>
        <button type="submit" class="admin-btn" style="margin-top:10px; padding:6px 16px; font-size:0.8rem;">Save</button>
      </form>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
