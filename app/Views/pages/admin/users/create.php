<?php
/**
 * @var array $allPermissions
 * @var array $errors
 * @var array $old
 */
$permissionLabels = [
    'dashboard' => 'Dashboard', 'routes' => 'Routes', 'bookings' => 'Bookings',
    'fleet' => 'Fleet', 'analytics' => 'Analytics',
];
$selected = $old['permissions'] ?? [];
?>
<div class="admin-card" style="max-width:520px;">
  <div class="admin-card-title">New Admin Account</div>
  <h2 style="font-size:1.05rem; margin:4px 0 20px; text-transform:none;">Create a limited-access admin</h2>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/users">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:16px;">
      <label>Full name</label>
      <input type="text" name="name" value="<?= old($old, 'name') ?>" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Email</label>
      <input type="email" name="email" value="<?= old($old, 'email') ?>" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Password</label>
      <input type="password" name="password" minlength="8" required>
    </div>

    <div class="field" style="margin-bottom:22px;">
      <label>Allowed features</label>
      <div style="display:flex; flex-direction:column; gap:10px; margin-top:6px;">
        <?php foreach ($allPermissions as $key): ?>
          <label style="display:flex; align-items:center; gap:8px; font-weight:400; text-transform:none; font-size:0.85rem; color:var(--admin-text);">
            <input type="checkbox" name="permissions[]" value="<?= e($key) ?>" <?= in_array($key, $selected, true) ? 'checked' : '' ?>>
            <?= e($permissionLabels[$key] ?? $key) ?>
          </label>
        <?php endforeach; ?>
      </div>
    </div>

    <div style="display:flex; gap:10px;">
      <button type="submit" class="admin-btn">Create admin</button>
      <a href="/admin/users" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>
