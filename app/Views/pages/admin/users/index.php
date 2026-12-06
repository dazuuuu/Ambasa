<?php
/**
 * @var array $admins
 * @var int $currentAdminId
 */
$permissionLabels = [
    'dashboard' => 'Dashboard', 'routes' => 'Routes', 'bookings' => 'Bookings',
    'fleet' => 'Fleet', 'analytics' => 'Analytics',
];
?>
<div class="admin-card">
  <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:18px;">
    <div class="admin-card-title" style="margin:0;">Admin Accounts</div>
    <a href="/admin/users/create" class="admin-btn">Add admin</a>
  </div>

  <table style="width:100%; border-collapse:collapse;">
    <thead>
      <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Name</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Email</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Role</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Permissions</th>
        <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($admins as $admin): ?>
        <tr style="font-size:0.85rem;">
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($admin['name']) ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e($admin['email']) ?></td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
            <?php if ($admin['role'] === 'superadmin'): ?>
              <span style="color:var(--admin-pink); font-weight:700;">Superadmin</span>
            <?php else: ?>
              <span style="color:var(--admin-blue);">Admin</span>
            <?php endif; ?>
          </td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);">
            <?php if ($admin['role'] === 'superadmin'): ?>
              All features
            <?php else: ?>
              <?= e(implode(', ', array_map(fn ($p) => $permissionLabels[$p] ?? $p, array_filter(explode(',', (string) $admin['permissions']))))) ?: '&mdash;' ?>
            <?php endif; ?>
          </td>
          <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right;">
            <?php if ($admin['role'] !== 'superadmin' && (int) $admin['id'] !== (int) $currentAdminId): ?>
              <form method="post" action="/admin/users/<?= (int) $admin['id'] ?>/delete" onsubmit="return confirm('Remove this admin account?');">
                <?= csrf_field() ?>
                <button type="submit" class="admin-logout" style="width:auto; padding:6px 12px;">Remove</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
