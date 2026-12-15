<?php /** @var array $professions */ ?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
  <div class="admin-card-title" style="margin:0;">Professions</div>
  <a href="/admin/staff" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Back to Staff</a>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <?php if (empty($professions)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No professions yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead><tr><th>Name</th><th>Is driver?</th><th>People</th></tr></thead>
      <tbody>
        <?php foreach ($professions as $p): ?>
          <tr>
            <td><a href="/admin/staff/profession/<?= (int) $p['id'] ?>"><?= e($p['name']) ?></a></td>
            <td><?= $p['is_driver'] ? 'Yes' : 'No' ?></td>
            <td><?= (int) $p['people_count'] ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<div class="admin-card" style="max-width:420px;">
  <div class="admin-card-title">Add a profession</div>
  <form method="post" action="/admin/professions">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:14px;">
      <label>Name</label>
      <input type="text" name="name" placeholder="e.g. Cashier" required>
    </div>
    <label style="display:flex; align-items:center; gap:8px; font-weight:400; text-transform:none; font-size:0.85rem; color:var(--admin-text); margin-bottom:14px;">
      <input type="checkbox" name="is_driver" value="1">
      This profession drives buses (shows licence/experience fields)
    </label>
    <button type="submit" class="admin-btn">Create</button>
  </form>
</div>
