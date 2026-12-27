<?php
/**
 * @var array $tiers  ['frontdesk' => [...], 'manager' => [...], 'admin' => [...], 'superadmin' => [...]]
 * @var string|null $type
 * @var int $currentAdminId
 */
$tierMeta = [
    'frontdesk' => ['label' => 'Frontdesk', 'desc' => 'Office desk — bookings &amp; parcels. Signs in with a PIN texted to their phone.', 'color' => 'var(--admin-blue)'],
    'conductor' => ['label' => 'Conductors', 'desc' => "Personal sales, parcels and assigned trips. Signs in with a PIN texted to their phone.", 'color' => 'var(--admin-purple, #8b5cf6)'],
    'manager' => ['label' => 'Managers', 'desc' => 'Bookings, parcels, reports and customer service. Cannot create users or close trips.', 'color' => 'var(--admin-orange)'],
    'admin' => ['label' => 'Admins', 'desc' => 'Daily operations and trip management. Cannot create users.', 'color' => 'var(--admin-green)'],
    'superadmin' => ['label' => 'Superadmin', 'desc' => 'Full system control, own sign-in page.', 'color' => 'var(--admin-pink)'],
];
?>
<?php if (($_GET['credential_sent'] ?? '') === '1'): ?>
  <div class="admin-card" style="margin-bottom:16px; border-color:var(--admin-green); color:var(--admin-green);">A new temporary login credential was texted to that account's phone.</div>
<?php elseif (($_GET['credential_error'] ?? '') === '1'): ?>
  <div class="admin-card" style="margin-bottom:16px; border-color:var(--admin-red, #d33); color:var(--admin-red, #d33);">Couldn't send — that account has no phone number on file. Add one on the Edit page first.</div>
<?php endif; ?>
<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:18px; flex-wrap:wrap; gap:10px;">
  <div class="admin-card-title" style="margin:0;"><?= $type ? e($tierMeta[$type]['label']) : 'Admin Accounts' ?></div>
  <div style="display:flex; gap:8px; flex-wrap:wrap;">
    <?php if ($type): ?>
      <a href="/admin/users" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">&larr; All tiers</a>
    <?php endif; ?>
    <a class="admin-logout" style="width:auto;padding:10px 16px;text-decoration:none" href="/admin/preview<?= $type && $type !== 'superadmin' ? '?role='.e($type) : '' ?>">Dashboard previews</a>
    <a href="/admin/users/export.xlsx<?= $type ? '?type=' . $type : '' ?>" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Download Report</a>
    <?php if ($type === 'conductor'): ?>
      <a href="/admin/staff/create" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Add Conductor</a>
    <?php else: ?>
      <a href="/admin/users/create<?= $type ? '/' . $type : '' ?>" class="admin-btn" style="text-decoration:none; display:inline-block;">+ Add <?= $type ? e(ucfirst($type)) : 'account' ?></a>
    <?php endif; ?>
  </div>
</div>

<?php if (!$type): ?>
  <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(190px, 1fr)); gap:14px; margin-bottom:22px;">
    <?php foreach ($tierMeta as $key => $meta): ?>
      <a href="/admin/users?type=<?= $key ?>" class="admin-card" style="text-decoration:none; color:inherit; display:block;">
        <div style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.05em; color:var(--admin-text-soft);"><?= e($meta['label']) ?></div>
        <div style="font-size:1.8rem; font-weight:700; margin-top:6px; color:<?= $meta['color'] ?>;"><?= count($tiers[$key]) ?></div>
        <div style="font-size:0.78rem; color:var(--admin-text-soft); margin-top:6px;"><?= $meta['desc'] ?></div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php
$tiersToShow = $type ? [$type => $tiers[$type]] : $tiers;
foreach ($tiersToShow as $key => $admins):
    if (!$type && empty($admins)) continue;
    $meta = $tierMeta[$key];
?>
  <div class="admin-card" style="margin-bottom:20px;">
    <?php if (!$type): ?>
      <div class="admin-card-title" style="margin-bottom:14px; color:<?= $meta['color'] ?>;"><?= e($meta['label']) ?> (<?= count($admins) ?>)</div>
    <?php endif; ?>

    <?php if (empty($admins)): ?>
      <p style="color:var(--admin-text-soft); font-size:0.88rem;">No <?= e(strtolower($meta['label'])) ?> accounts yet.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <table style="width:100%; border-collapse:collapse;">
      <thead>
        <tr style="text-align:left; font-size:0.72rem; letter-spacing:0.06em; text-transform:uppercase; color:var(--admin-text-soft);">
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Name</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Email</th>
          <?php if ($key === 'frontdesk'): ?>
            <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Phone (PIN)</th>
          <?php endif; ?>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Office</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);">Status</th>
          <th style="padding:10px 8px; border-bottom:1px solid var(--admin-border);"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($admins as $admin): ?>
          <tr style="font-size:0.85rem;">
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);"><?= e($admin['name']) ?></td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e($admin['email'] ?? '—') ?></td>
            <?php if ($key === 'frontdesk'): ?>
              <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);"><?= e($admin['phone'] ?? '—') ?></td>
            <?php endif; ?>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); color:var(--admin-text-soft);">
              <?= e($admin['office_name'] ?? '—') ?>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border);">
              <span style="color:<?= ($admin['status'] ?? 'active') === 'suspended' ? 'var(--admin-red, #d33)' : 'var(--admin-green)' ?>; font-weight:600;"><?= e(ucfirst($admin['status'] ?? 'active')) ?></span>
            </td>
            <td style="padding:12px 8px; border-bottom:1px solid var(--admin-border); text-align:right; white-space:nowrap;">
              <a href="/admin/users/<?= (int) $admin['id'] ?>/edit">Edit</a>
              &middot;
              <?php if ($admin['role'] !== 'superadmin' && (int) $admin['id'] !== (int) $currentAdminId): ?>
                <?php if ($admin['status']==='active'): ?>
                <form method="post" action="/admin/users/<?= (int)$admin['id'] ?>/preview" style="display:inline">
                  <?= csrf_field() ?>
                  <button style="background:none;border:none;color:inherit;text-decoration:underline;cursor:pointer;font:inherit">Open live account</button>
                </form>
                <?php endif; ?>
                &middot;
              <?php endif; ?>
              <form method="post" action="/admin/users/<?= (int) $admin['id'] ?>/message-credentials" style="display:inline;" onsubmit="return confirm('Text a brand new temporary login credential to this account\'s phone? Their current PIN/password will stop working.');">
                <?= csrf_field() ?>
                <input type="hidden" name="type" value="<?= e($type ?? '') ?>">
                <button type="submit" style="background:none; border:none; padding:0; color:inherit; text-decoration:underline; cursor:pointer; font-size:inherit;">Message login</button>
              </form>
              &middot;
              <button type="button" class="js-copy-login" data-url="https://ambasaliners.com/staff/login" style="background:none; border:none; padding:0; color:inherit; text-decoration:underline; cursor:pointer; font-size:inherit;">Copy login link</button>
              <?php if ($admin['role'] !== 'superadmin' && (int) $admin['id'] !== (int) $currentAdminId): ?>
                &middot;
                <form method="post" action="/admin/users/<?= (int) $admin['id'] ?>/suspend" style="display:inline;">
                  <?= csrf_field() ?>
                  <button type="submit" style="background:none; border:none; padding:0; color:inherit; text-decoration:underline; cursor:pointer; font-size:inherit;"><?= ($admin['status'] ?? 'active') === 'suspended' ? 'Activate' : 'Suspend' ?></button>
                </form>
                &middot;
                <form method="post" action="/admin/users/<?= (int) $admin['id'] ?>/delete" style="display:inline;" onsubmit="return confirm('Remove this admin account?');">
                  <?= csrf_field() ?>
                  <button type="submit" style="background:none; border:none; padding:0; color:var(--admin-red, #d33); text-decoration:underline; cursor:pointer; font-size:inherit;">Remove</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
<script>
document.querySelectorAll('.js-copy-login').forEach(btn => {
  btn.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(btn.dataset.url);
      const original = btn.textContent;
      btn.textContent = 'Copied!';
      setTimeout(() => { btn.textContent = original; }, 1500);
    } catch {
      prompt('Copy this login link:', btn.dataset.url);
    }
  });
});
</script>
