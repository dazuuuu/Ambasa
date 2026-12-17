<?php
/**
 * @var array $allPermissions
 * @var array $offices
 * @var array $buses
 * @var array $errors
 * @var array $old
 * @var string|null $lockedType
 */
$buses = $buses ?? [];
$selectedType = $old['account_type'] ?? ($lockedType ?? 'frontdesk');
$typeLabels = ['frontdesk' => 'Frontdesk', 'conductor' => 'Conductor', 'manager' => 'Manager', 'admin' => 'Admin', 'superadmin' => 'Superadmin'];
?>
<div class="admin-card" style="max-width:520px;">
  <div class="admin-card-title">New <?= $lockedType ? e($typeLabels[$lockedType]) . ' ' : '' ?>Admin Account</div>
  <h2 style="font-size:1.05rem; margin:4px 0 20px; text-transform:none;">
    A temporary sign-in credential is generated and texted automatically — nobody types a password or PIN for someone else.
  </h2>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/users" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field" style="margin-bottom:16px;">
      <label>Full name</label>
      <input type="text" name="name" value="<?= old($old, 'name') ?>" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>ID number</label>
      <input type="text" name="id_number" value="<?= old($old, 'id_number') ?>" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>ID picture <span style="font-weight:400;">(photo or scan of their ID)</span></label>
      <input type="file" name="id_document" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Passport <span style="font-weight:400;">(optional — can be uploaded later by the staff member themselves)</span></label>
      <input type="file" name="passport" accept=".jpg,.jpeg,.png,.webp,.pdf">
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Email <span style="font-weight:400;">(optional)</span></label>
      <input type="email" name="email" value="<?= old($old, 'email') ?>">
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Phone <span style="font-weight:400;">(required — their temporary PIN/password and reset code are both texted here)</span></label>
      <input type="tel" name="phone" value="<?= old($old, 'phone') ?>" placeholder="07XXXXXXXX" required>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Secondary phone <span style="font-weight:400;">(optional)</span></label>
      <input type="tel" name="phone_secondary" value="<?= old($old, 'phone_secondary') ?>" placeholder="07XXXXXXXX">
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Office</label>
      <select name="office_id">
        <option value="">— No office —</option>
        <?php foreach ($offices as $office): ?>
          <option value="<?= (int) $office['id'] ?>" <?= (int) ($old['office_id'] ?? 0) === (int) $office['id'] ? 'selected' : '' ?>><?= e($office['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field" style="margin-bottom:22px;">
      <label>Or create a new office</label>
      <input type="text" name="new_office_name" placeholder="e.g. Mombasa Office" value="<?= old($old,'new_office_name') ?>" oninput="this.form.main_location.required = !!this.value.trim()">
      <label for="town">Main location for new office</label>
      <input id="town" name="main_location" list="towns" maxlength="100" placeholder="Town or city" value="<?= old($old,'main_location') ?>" <?= !empty($old['new_office_name']) ? 'required' : '' ?>>
      <datalist id="towns">
        <?php foreach (array_unique(array_filter(array_column($offices,'main_location'))) as $town): ?>
          <option value="<?= e($town) ?>"></option>
        <?php endforeach; ?>
      </datalist>
    </div>

    <?php if ($lockedType === 'conductor'): ?>
      <input type="hidden" name="account_type" value="conductor">
      <p style="font-size:0.82rem; color:var(--admin-text-soft); margin:0 0 10px;">Account type: <strong>Conductor</strong> (set by the page you came from — <a href="/admin/users/create">choose a different tier here</a>).</p>
    <?php elseif ($lockedType): ?>
      <input type="hidden" name="account_type" value="<?= e($lockedType) ?>">
      <p style="font-size:0.82rem; color:var(--admin-text-soft); margin:0 0 18px;">Account type: <strong><?= e($typeLabels[$lockedType]) ?></strong> (set by the page you came from — <a href="/admin/users/create">choose a different tier here</a>).</p>
    <?php endif; ?>
    <?php if ($lockedType === 'conductor' || !$lockedType): ?>
    <div class="field" id="conductorBusField" style="margin-bottom:22px; <?= ($lockedType === 'conductor' || $selectedType === 'conductor') ? '' : 'display:none;' ?>">
      <label>Assign to bus <span style="font-weight:400;">(which bus they'll crew — can also be set later from Buses)</span></label>
      <select name="bus_id">
        <option value="">— Not assigned yet —</option>
        <?php foreach ($buses as $bus): ?>
          <option value="<?= (int) $bus['id'] ?>" <?= (int) ($old['bus_id'] ?? 0) === (int) $bus['id'] ? 'selected' : '' ?>><?= e($bus['name']) ?> (<?= e($bus['plate_number']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <?php if (!$lockedType): ?>
    <div class="field" style="margin-bottom:22px;">
      <label>Account type</label>
      <div style="display:flex; flex-direction:column; gap:10px; margin-top:8px;">
        <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
          <input type="radio" name="account_type" value="frontdesk" <?= $selectedType === 'frontdesk' ? 'checked' : '' ?> style="margin-top:3px;">
          <span><strong>Frontdesk</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Office desk only — bookings and parcels. Signs in with a PIN texted to their phone.</span></span>
        </label>
        <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
          <input type="radio" name="account_type" value="conductor" <?= $selectedType === 'conductor' ? 'checked' : '' ?> style="margin-top:3px;">
          <span><strong>Conductor</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Only sees today's trip(s) on the bus they're crewing and the passenger manifest. Signs in with a PIN texted to their phone.</span></span>
        </label>
        <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
          <input type="radio" name="account_type" value="manager" <?= $selectedType === 'manager' ? 'checked' : '' ?> style="margin-top:3px;">
          <span><strong>Manager</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Everything Frontdesk has, plus Dashboard, Analytics, Reports, Customers, and messaging staff. Can't manage offices, staff, buses, routes, or other admin accounts.</span></span>
        </label>
        <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
          <input type="radio" name="account_type" value="admin" <?= $selectedType === 'admin' ? 'checked' : '' ?> style="margin-top:3px;">
          <span><strong>Admin</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Everything Manager has, plus every other permission key. Signs in at the same /admin page as Manager. Offices, staff, buses, routes, other admin accounts and system settings stay superadmin-only.</span></span>
        </label>
        <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px;">
          <input type="radio" name="account_type" value="superadmin" <?= $selectedType === 'superadmin' ? 'checked' : '' ?> style="margin-top:3px;">
          <span><strong>Superadmin</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">Full rights — identical to your own account, including managing offices, staff, buses, routes, other admin accounts and system settings. Grant this only to someone you fully trust.</span></span>
        </label>
      </div>
    </div>
    <?php endif; ?>

    <label style="display:flex; align-items:flex-start; gap:10px; font-weight:400; text-transform:none; font-size:0.86rem; color:var(--admin-text); border:1px solid var(--admin-border, #2a2d3d); border-radius:8px; padding:12px; margin-bottom:16px;">
      <input type="hidden" name="can_mark_departed" value="0">
      <input type="checkbox" name="can_mark_departed" value="1" <?= $selectedType !== 'frontdesk' ? 'checked' : '' ?> style="margin-top:3px;">
      <span><strong>Can mark a bus "Departed"</strong><br><span style="color:var(--admin-text-soft); font-size:0.8rem;">
        Manager and Admin have this by default. For Frontdesk it's off unless you tick it here — only tick it
        for a Frontdesk account you specifically want to let record a bus's departure.
      </span></span>
    </label>

    <p style="font-size:0.82rem; color:var(--admin-text-soft); margin:0 0 18px;">
      After signing in with the temporary credential, they'll be asked to verify a code texted to their phone, then set their own PIN/password.
    </p>

    <div style="display:flex; gap:10px;">
      <button type="submit" class="admin-btn">Create account &amp; text credential</button>
      <a href="/admin/users" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>
<?php if (!$lockedType): ?>
<script>
  (function () {
    var radios = document.querySelectorAll('input[name="account_type"]');
    var busField = document.getElementById('conductorBusField');
    function sync() {
      var checked = document.querySelector('input[name="account_type"]:checked');
      if (busField) busField.style.display = (checked && checked.value === 'conductor') ? '' : 'none';
    }
    radios.forEach(function (r) { r.addEventListener('change', sync); });
    sync();
  })();
</script>
<?php endif; ?>
