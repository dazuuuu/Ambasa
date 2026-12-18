<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;">Staff</div>
  <div style="display:flex; gap:8px;">
    <a href="/admin/professions" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Manage Professions</a>
    <a href="/admin/staff/create" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Add Person</a>
  </div>
</div>

<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(160px, 1fr)); gap:14px;">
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
