<?php
/** @var array $person, array $offices, array $professions, array $errors */
$isDriver = false;
foreach ($professions as $p) {
    if ((int) $p['id'] === (int) $person['profession_id']) {
        $isDriver = (bool) $p['is_driver'];
    }
}
?>
<div class="admin-card" style="max-width:620px;">
  <div class="admin-card-title">Edit <?= e($person['first_name']) ?></div>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (($_GET['converted'] ?? '') === '1'): ?>
    <div style="background:#eefbf1; border:1px solid #bfe8cc; padding:10px 14px; border-radius:8px; margin-bottom:16px; font-size:0.86rem;">
      Login account created and the PIN was texted to their phone.
    </div>
  <?php elseif (($_GET['error'] ?? '') === 'already_converted'): ?>
    <div class="admin-auth-error" style="margin-bottom:16px;">This person already has a login account.</div>
  <?php endif; ?>

  <?php if (!empty($person['admin_user_id'])): ?>
    <div class="admin-card" style="margin-bottom:18px; background:var(--admin-bg-muted);">
      Has a login account — <a href="/admin/users">view in All Admin Accounts</a>.
    </div>
  <?php else: ?>
    <div class="admin-card" style="margin-bottom:18px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
      <span style="font-size:0.84rem; color:var(--admin-text-soft);">No login yet — give this person a portal account using the details already on file:</span>
      <form method="post" action="/admin/staff/<?= (int) $person['id'] ?>/convert" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="account_type" value="frontdesk">
        <button type="submit" class="admin-btn" style="padding:6px 12px;">Convert to Frontdesk</button>
      </form>
      <form method="post" action="/admin/staff/<?= (int) $person['id'] ?>/convert" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="account_type" value="conductor">
        <button type="submit" class="admin-logout" style="width:auto; padding:6px 12px;">Convert to Conductor</button>
      </form>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/staff/<?= (int) $person['id'] ?>" enctype="multipart/form-data" id="staffEditForm">
    <?= csrf_field() ?>

    <div class="field" style="margin-bottom:18px;">
      <label>Profession</label>
      <select name="profession_id" id="professionSelect" required>
        <?php foreach ($professions as $p): ?>
          <option value="<?= (int) $p['id'] ?>" data-driver="<?= $p['is_driver'] ? '1' : '0' ?>" <?= (int) $person['profession_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <?php if ($person['photo_path']): ?>
        <img src="/admin/staff/<?= (int) $person['id'] ?>/photo" alt="" style="width:56px; height:56px; border-radius:50%; object-fit:cover; display:block; margin-bottom:8px;">
      <?php endif; ?>
      <label>Photo (optional — leave blank to keep current)</label>
      <input type="file" name="photo" accept="image/*">
    </div>

    <div class="admin-row admin-row-3">
      <div class="field">
        <label>First name</label>
        <input type="text" name="first_name" value="<?= e($person['first_name']) ?>" required>
      </div>
      <div class="field">
        <label>Middle name</label>
        <input type="text" name="middle_name" value="<?= e($person['middle_name'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Last name</label>
        <input type="text" name="last_name" value="<?= e($person['last_name'] ?? '') ?>">
      </div>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>ID number</label>
      <input type="text" name="id_number" value="<?= e($person['id_number'] ?? '') ?>">
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>ID document (PDF — leave blank to keep current)</label>
      <input type="file" name="id_document" accept="application/pdf">
    </div>

    <div class="admin-row admin-row-2b">
      <div class="field">
        <label>Phone number</label>
        <input type="tel" name="phone" value="<?= e($person['phone'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Secondary phone (optional)</label>
        <input type="tel" name="phone_secondary" value="<?= e($person['phone_secondary'] ?? '') ?>">
      </div>
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>Email (optional)</label>
      <input type="email" name="email" value="<?= e($person['email'] ?? '') ?>">
    </div>

    <div class="field-group-driver admin-row admin-row-2b" style="<?= $isDriver ? '' : 'display:none;' ?>">
      <div class="field">
        <label>Driving licence (PDF — leave blank to keep current)</label>
        <input type="file" name="license_document" accept="application/pdf">
      </div>
      <div class="field">
        <label>Years of experience</label>
        <input type="number" min="0" name="years_experience" value="<?= e($person['years_experience'] ?? '') ?>">
      </div>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>Office</label>
      <select name="office_id">
        <option value="">— No office —</option>
        <?php foreach ($offices as $office): ?>
          <option value="<?= (int) $office['id'] ?>" <?= (int) $person['office_id'] === (int) $office['id'] ? 'selected' : '' ?>><?= e($office['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div style="display:flex; gap:10px; margin-top:10px;">
      <button type="submit" class="admin-btn">Save</button>
      <a href="/admin/staff/profession/<?= (int) $person['profession_id'] ?>" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>

<script>
(function () {
  const select = document.getElementById('professionSelect');
  const driverGroup = document.querySelector('.field-group-driver');
  select.addEventListener('change', function () {
    const opt = select.options[select.selectedIndex];
    driverGroup.style.display = opt && opt.dataset.driver === '1' ? 'flex' : 'none';
  });
})();
</script>
