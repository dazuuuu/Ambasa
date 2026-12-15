<?php
/** @var array $staff, int $sent */
$byProfession = [];
foreach ($staff as $s) {
    $label = $s['profession_name'] ?: ($s['profession'] === 'driver' ? 'Driver' : 'Employee');
    $byProfession[$label][] = $s;
}
ksort($byProfession);
?>
<div class="admin-card" style="margin-bottom:20px; max-width:720px;">
  <div class="admin-card-title" style="margin-bottom:10px;">Message Staff</div>
  <p style="color:var(--admin-text-soft); font-size:0.85rem; margin:0;">
    Send a text to your drivers and other employees directly — for a schedule change, an urgent notice, anything
    that doesn't need an office visit. Pick who to message below, by profession or individually.
  </p>
</div>

<?php if ($sent >= 0): ?>
  <div class="admin-card" style="margin-bottom:20px; max-width:720px; border-color:<?= $sent > 0 ? 'var(--admin-green)' : 'var(--admin-pink, #d33)' ?>;">
    <?php if ($sent > 0): ?>
      <strong style="color:var(--admin-green);">Sent to <?= (int) $sent ?> staff member<?= $sent === 1 ? '' : 's' ?>.</strong>
    <?php else: ?>
      <strong style="color:var(--admin-pink, #d33);">Nothing sent</strong> — pick at least one staff member and write a message.
    <?php endif; ?>
  </div>
<?php endif; ?>

<div class="admin-card" style="max-width:720px;">
  <form method="post" action="/admin/staff/sms" onsubmit="return confirm('Send this message to everyone selected?');">
    <?= csrf_field() ?>

    <div class="field" style="margin-bottom:14px;">
      <label>Message</label>
      <textarea name="message" rows="4" required style="width:100%; font-family:inherit; font-size:0.85rem; padding:10px; border-radius:8px; background:#11131d; color:#f0f1f7; border:1px solid var(--admin-border, #2a2d3d);"></textarea>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label style="margin-bottom:10px; display:block;">Recipients</label>
      <?php foreach ($byProfession as $label => $members): ?>
        <div style="margin-bottom:14px; padding-bottom:12px; border-bottom:1px solid var(--admin-border, #2a2d3d);">
          <label style="display:flex; align-items:center; gap:8px; font-weight:700; font-size:0.82rem; margin-bottom:8px;">
            <input type="checkbox" class="profession-toggle" data-profession="<?= e($label) ?>">
            <?= e($label) ?> (<?= count($members) ?>)
          </label>
          <div style="display:flex; flex-wrap:wrap; gap:10px 18px; padding-left:24px;">
            <?php foreach ($members as $m): ?>
              <label style="display:flex; align-items:center; gap:6px; font-weight:400; text-transform:none; font-size:0.8rem; color:var(--admin-text-soft);">
                <input type="checkbox" name="staff_ids[]" value="<?= (int) $m['id'] ?>" class="staff-checkbox" data-profession="<?= e($label) ?>">
                <?= e(trim($m['first_name'] . ' ' . ($m['last_name'] ?? ''))) ?> &middot; <?= e($m['phone']) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$byProfession): ?>
        <p style="color:var(--admin-text-soft); font-size:0.85rem;">No active staff yet — add some from the <a href="/admin/staff/create">Staff</a> page.</p>
      <?php endif; ?>
    </div>

    <button type="submit" class="admin-btn">Send Message</button>
  </form>
</div>

<script>
document.querySelectorAll('.profession-toggle').forEach(function (toggle) {
  toggle.addEventListener('change', function () {
    var profession = this.getAttribute('data-profession');
    document.querySelectorAll('.staff-checkbox[data-profession="' + CSS.escape(profession) + '"]').forEach(function (cb) {
      cb.checked = toggle.checked;
    });
  });
});
</script>
