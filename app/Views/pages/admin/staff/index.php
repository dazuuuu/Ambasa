<?php
/** @var array $professions, int $adminCount, string|null $tempPassword, string|null $tempPasswordFor */
?>
<?php if ($tempPassword): ?>
  <div class="admin-card" style="margin-bottom:20px; border-color:var(--admin-green);">
    <div class="admin-card-title" style="color:var(--admin-green);">Account created &middot; <?= e($tempPasswordFor) ?></div>
    <p style="font-size:0.85rem; color:var(--admin-text-soft); margin:6px 0 12px;">
      This temporary password is shown once — copy it now. They'll be asked to set their own password on first login.
    </p>
    <div style="display:flex; align-items:center; gap:10px;">
      <code id="tempPasswordText" style="background:var(--admin-bg-muted, rgba(127,127,127,0.08)); padding:8px 14px; border-radius:8px; font-size:1rem; font-weight:700; letter-spacing:0.04em;"><?= e($tempPassword) ?></code>
      <button type="button" class="admin-btn" id="copyTempPassword">Copy</button>
    </div>
  </div>
  <script>
  document.getElementById('copyTempPassword').addEventListener('click', function () {
    navigator.clipboard.writeText(document.getElementById('tempPasswordText').textContent);
    this.textContent = 'Copied!';
    setTimeout(() => { this.textContent = 'Copy'; }, 1500);
  });
  </script>
<?php endif; ?>

<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;">Staff</div>
  <div style="display:flex; gap:8px;">
    <a href="/admin/professions" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Manage Professions</a>
    <a href="/admin/staff/create" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Add Person</a>
  </div>
</div>

<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(160px, 1fr)); gap:14px;">
  <a href="/admin/users" class="admin-card" style="text-decoration:none; color:inherit; display:block;">
    <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.05em; color:var(--admin-text-soft);">Admins</div>
    <div style="font-size:1.8rem; font-weight:700; margin-top:6px; color:var(--admin-pink);"><?= (int) $adminCount ?></div>
  </a>
  <?php foreach ($professions as $p): ?>
    <a href="/admin/staff/profession/<?= (int) $p['id'] ?>" class="admin-card" style="text-decoration:none; color:inherit; display:block;">
      <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.05em; color:var(--admin-text-soft);"><?= e($p['name']) ?></div>
      <div style="font-size:1.8rem; font-weight:700; margin-top:6px;"><?= (int) $p['people_count'] ?></div>
    </a>
  <?php endforeach; ?>
  <?php if (empty($professions)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No professions yet — <a href="/admin/professions">create one</a>.</p>
  <?php endif; ?>
</div>
