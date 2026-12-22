<?php
/** @var array $admin, array $offices, array $allPermissions, array $errors */
$currentPermissions = array_filter(explode(',', (string) ($admin['permissions'] ?? '')));
$isSuperadmin = $admin['role'] === 'superadmin';
$canMarkDeparted = in_array('mark_departed', $currentPermissions, true);
$currentType = $admin['account_type'] ?? 'frontdesk';
$isFrontdesk = !$isSuperadmin && in_array($currentType, ['frontdesk', 'conductor'], true);
?>
<div class="admin-card" style="max-width:560px;">
  <div class="admin-card-title">Edit <?= e(ucfirst($isSuperadmin ? 'superadmin' : $currentType)) ?></div>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/users/<?= (int) $admin['id'] ?>/edit" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="field" style="margin-bottom:16px;">
      <?php if (!empty($admin['photo_path'])): ?>
        <img src="/admin/users/<?= (int) $admin['id'] ?>/photo" alt="" style="width:56px; height:56px; border-radius:50%; object-fit:cover; display:block; margin-bottom:8px;">
      <?php endif; ?>
      <label>Photo (optional — leave blank to keep current)</label>
      <input type="file" name="photo" accept="image/*">
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Name</label>
      <input type="text" name="name" value="<?= e($admin['name']) ?>" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Email <?= $isFrontdesk ? '(optional)' : '(login)' ?></label>
      <input type="email" name="email" value="<?= e($admin['email'] ?? '') ?>" <?= $isFrontdesk ? '' : 'required' ?>>
    </div>
    <?php if (!$isSuperadmin): ?>
    <div class="field" style="margin-bottom:16px;">
      <label>Username (login)</label>
      <input type="text" value="<?= e($admin['username'] ?? '') ?>" disabled placeholder="Not set yet">
    </div>
    <?php endif; ?>
    <?php if ($isFrontdesk): ?>
    <div class="field" style="margin-bottom:16px;">
      <label>ID number</label>
      <input type="text" name="id_number" value="<?= e($admin['id_number'] ?? '') ?>" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <?php if (!empty($admin['id_document_path'])): ?>
        <p style="font-size:0.8rem; color:var(--admin-text-soft); margin:0 0 6px;">An ID picture is already on file.</p>
      <?php endif; ?>
      <label>ID picture <span style="font-weight:400;">(leave blank to keep current)</span></label>
      <input type="file" name="id_document" accept=".jpg,.jpeg,.png,.webp,.pdf">
    </div>
    <div class="field" style="margin-bottom:16px;">
      <?php if (!empty($admin['passport_path'])): ?>
        <p style="font-size:0.8rem; color:var(--admin-text-soft); margin:0 0 6px;">A passport scan is already on file.</p>
      <?php endif; ?>
      <label>Passport <span style="font-weight:400;">(optional — leave blank to keep current)</span></label>
      <input type="file" name="passport" accept=".jpg,.jpeg,.png,.webp,.pdf">
    </div>
    <?php endif; ?>
    <div class="field" style="margin-bottom:16px;">
      <label>Phone <span style="font-weight:400;">(required — temporary credential and reset code are both texted here)</span></label>
      <input type="tel" name="phone" value="<?= e($admin['phone'] ?? '') ?>" placeholder="07XXXXXXXX" required>
    </div>
    <?php if ($isFrontdesk): ?>
    <div class="field" style="margin-bottom:16px;">
      <label>Secondary phone <span style="font-weight:400;">(optional)</span></label>
      <input type="tel" name="phone_secondary" value="<?= e($admin['phone_secondary'] ?? '') ?>" placeholder="07XXXXXXXX">
    </div>
    <label style="display:flex; align-items:center; gap:8px; font-weight:400; text-transform:none; font-size:0.85rem; color:var(--admin-text); margin-bottom:16px;">
      <input type="checkbox" name="resend_pin" value="1">
      Generate a new temporary <?= $isFrontdesk ? 'PIN' : 'password' ?> and text it to this account's phone (forces them to verify + reset on next sign-in)
    </label>
    <?php endif; ?>

    <?php if (!$isSuperadmin): ?>
      <div class="field" style="margin-bottom:16px;">
        <label>Office</label>
        <select name="office_id">
          <option value="">— No office —</option>
          <?= office_options($offices, (int)($admin['office_id'] ?? 0)) ?>
        </select>
      </div>
      <div class="field" style="margin-bottom:10px;">
        <label>Account type</label>
        <div style="display:flex; flex-direction:column; gap:10px; margin-top:8px;">
          <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
            <input type="radio" name="account_type" value="frontdesk" <?= $currentType === 'frontdesk' ? 'checked' : '' ?> style="margin-top:3px;">
            <span><strong>Frontdesk</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Office desk only — bookings and parcels.</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
            <input type="radio" name="account_type" value="conductor" <?= $currentType === 'conductor' ? 'checked' : '' ?> style="margin-top:3px;">
            <span><strong>Conductor</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Only today's assigned trip manifest.</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
            <input type="radio" name="account_type" value="manager" <?= $currentType === 'manager' ? 'checked' : '' ?> style="margin-top:3px;">
            <span><strong>Manager</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Plus Dashboard, Analytics, Reports, Customers, and messaging staff.</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
            <input type="radio" name="account_type" value="admin" <?= $currentType === 'admin' ? 'checked' : '' ?> style="margin-top:3px;">
            <span><strong>Admin</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Everything Manager has, plus every other permission key. Signs in at /admin, same as Manager.</span></span>
          </label>
          <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;" onclick="return confirm('Promote this account to Superadmin? This grants full system control, including managing offices, staff, buses, routes, other admin accounts and system settings. This cannot be undone from this page.');">
            <input type="radio" name="account_type" value="superadmin" <?= $currentType === 'superadmin' ? 'checked' : '' ?> style="margin-top:3px;">
            <span><strong>Superadmin</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Full rights — identical to your own account. Grant this only to someone you fully trust.</span></span>
          </label>
        </div>
      </div>

      <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px; margin-bottom:16px;">
        <input type="hidden" name="can_mark_departed" value="0">
        <input type="checkbox" name="can_mark_departed" value="1" <?= $canMarkDeparted ? 'checked' : '' ?> style="margin-top:3px;">
        <span><strong>Can mark a bus "Departed"</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">
          Manager and Admin have this by default. For Frontdesk it's off unless you tick it here — only tick it
          for a Frontdesk account you specifically want to let record a bus's departure.
        </span></span>
      </label>
    <?php endif; ?>

    <?php if ($isFrontdesk):
      $currentReportPerms = array_filter(explode(',', (string) ($admin['report_permissions'] ?? '')));
      $hasLimitedReports = (bool) $currentReportPerms;
    ?>
      <div class="field" style="margin-bottom:16px;">
        <label>Report access</label>
        <div style="display:flex; flex-direction:column; gap:8px; margin-top:8px;">
          <label style="display:flex; align-items:center; gap:8px; font-weight:400; text-transform:none; font-size:0.86rem;">
            <input type="radio" name="report_access" value="all" <?= !$hasLimitedReports ? 'checked' : '' ?> onclick="document.getElementById('reportChecklist').style.display='none';">
            All reports
          </label>
          <label style="display:flex; align-items:center; gap:8px; font-weight:400; text-transform:none; font-size:0.86rem;">
            <input type="radio" name="report_access" value="selected" <?= $hasLimitedReports ? 'checked' : '' ?> onclick="document.getElementById('reportChecklist').style.display='grid';">
            Only selected reports
          </label>
        </div>
        <div id="reportChecklist" style="display:<?= $hasLimitedReports ? 'grid' : 'none' ?>; grid-template-columns:repeat(2,1fr); gap:6px; margin-top:10px; max-height:260px; overflow:auto; border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
          <?php foreach (\App\Services\FrontdeskReport::TILES as $slug => [$label, $url]): ?>
            <label style="display:flex; align-items:center; gap:6px; font-weight:400; text-transform:none; font-size:0.8rem;">
              <input type="checkbox" name="report_permissions[]" value="<?= e($slug) ?>" <?= in_array($slug, $currentReportPerms, true) ? 'checked' : '' ?>>
              <?= e($label) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div style="display:flex; gap:10px; margin-top:16px;">
      <button type="submit" class="admin-btn">Save</button>
      <a href="/admin/users" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>

<?php if (!$isSuperadmin): ?>
<div class="admin-card" style="max-width:560px; margin-top:16px;">
  <div class="admin-card-title">Reset login</div>
  <?php if (!empty($_GET['new_username'])): ?>
    <p role="status">New username: <strong><?= e($_GET['new_username']) ?></strong> — share this with them to sign in at /staff/login.</p>
  <?php endif; ?>
  <p style="color:var(--admin-text-soft); font-size:0.85rem;">
    Generates (or regenerates) this account's username, from their name, for the shared sign-in page.
    Their password or PIN does not change.
  </p>
  <form method="post" action="/admin/users/<?= (int) $admin['id'] ?>/reset-username">
    <?= csrf_field() ?>
    <button type="submit" class="admin-logout" style="width:auto; padding:9px 18px;">
      <?= $admin['username'] ? 'Regenerate username' : 'Generate username' ?>
    </button>
  </form>
</div>
<?php endif; ?>
