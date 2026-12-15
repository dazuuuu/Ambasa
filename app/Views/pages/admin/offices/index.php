<?php /** @var array $offices */ ?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
  <div class="admin-card-title" style="margin:0;">Offices</div>
</div>

<div class="admin-card" style="margin-bottom:20px;">
  <?php if (empty($offices)): ?>
    <p style="color:var(--admin-text-soft); font-size:0.88rem;">No offices yet — add one below.</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table class="admin-table">
      <thead>
        <tr>
          <th>Office</th><th>Type</th><th>Location</th><th>Staff</th><th>Admins</th><th>Passengers</th><th>Collected</th><th>Expenses</th><th>Net</th><th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($offices as $o): ?>
          <tr>
            <td><a href="/admin/offices/<?= (int) $o['id'] ?>"><?= e($o['name']) ?></a></td>
            <td><?= $o['is_major'] ? '<strong>Major</strong>' : '<span style="color:var(--admin-text-soft);">Small</span>' ?></td>
            <td><?= e($o['location'] ?: '—') ?></td>
            <td><?= (int) $o['staff_count'] ?></td>
            <td><?= (int) $o['admin_count'] ?></td>
            <td><?= (int) $o['passengers'] ?></td>
            <td>KES <?= money($o['collected']) ?></td>
            <td>KES <?= money($o['expenses']) ?></td>
            <td>KES <?= money($o['collected'] - $o['expenses']) ?></td>
            <td><a href="/admin/offices/<?= (int) $o['id'] ?>">View</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<div class="admin-card" style="max-width:500px;">
  <div class="admin-card-title" style="margin-bottom:14px;">Add an Office</div>
  <form method="post" action="/admin/offices">
    <?= csrf_field() ?>
    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Name</label>
        <input type="text" name="name" placeholder="e.g. Mombasa Office" required>
      </div>
      <div class="field">
        <label>Location</label>
        <input type="text" name="location" placeholder="e.g. Mombasa">
      </div>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label><input type="checkbox" name="is_major" value="1"> Major office (a route origin/destination, e.g. Nairobi, Moyale)</label>
      <p style="color:var(--admin-text-soft); font-size:0.78rem; margin:4px 0 0;">Leave unchecked for a small office that's only a stop along a route.</p>
    </div>
    <button type="submit" class="admin-btn">Add Office</button>
  </form>
</div>
