<?php
$professionId = (string) ($old['profession_id'] ?? '');
$lockedProfession = null;
if ($professionId !== '' && $professionId !== 'admin') {
    foreach ($professions as $p) {
        if ((string) $p['id'] === $professionId) {
            $lockedProfession = $p;
            break;
        }
    }
}
?>
<div class="admin-card" style="max-width:620px;">
  <div class="admin-card-title">Add Person</div>
  <h2 style="font-size:1.05rem; margin:4px 0 20px; text-transform:none;">
    <?= $lockedProfession ? 'Adding a new ' . e($lockedProfession['name']) : 'Choose a profession to see the right fields' ?>
  </h2>

  <?php if (!empty($errors)): ?>
    <div class="admin-auth-error">
      <?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <form method="post" action="/admin/staff" enctype="multipart/form-data" id="staffForm">
    <?= csrf_field() ?>

    <?php if ($lockedProfession): ?>
      <div class="field" style="margin-bottom:18px;">
        <label>Profession</label>
        <div style="display:flex; align-items:center; gap:10px;">
          <div style="flex:1; padding:10px 14px; border:1px solid var(--admin-border); border-radius:8px; background:var(--admin-bg-muted, rgba(127,127,127,0.06));"><?= e($lockedProfession['name']) ?></div>
          <a href="/admin/staff/create" style="font-size:0.8rem; white-space:nowrap;">Change</a>
        </div>
        <input type="hidden" name="profession_id" id="professionSelect" value="<?= (int) $lockedProfession['id'] ?>" data-driver="<?= $lockedProfession['is_driver'] ? '1' : '0' ?>">
      </div>
    <?php else: ?>
      <div class="field" style="margin-bottom:18px;">
        <label>Profession</label>
        <select name="profession_id" id="professionSelect" required>
          <option value="">Select one</option>
          <?php foreach ($professions as $p): ?>
            <option value="<?= (int) $p['id'] ?>" data-driver="<?= $p['is_driver'] ? '1' : '0' ?>" <?= $professionId === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="field" style="margin-bottom:16px;">
      <label>Photo (optional)</label>
      <input type="file" name="photo" accept="image/*">
    </div>

    <div class="admin-row admin-row-3">
      <div class="field">
        <label>First name</label>
        <input type="text" name="first_name" value="<?= old($old, 'first_name') ?>" required>
      </div>
      <div class="field">
        <label>Middle name</label>
        <input type="text" name="middle_name" value="<?= old($old, 'middle_name') ?>">
      </div>
      <div class="field">
        <label>Last name</label>
        <input type="text" name="last_name" value="<?= old($old, 'last_name') ?>">
      </div>
    </div>

    <div class="field" style="margin-bottom:16px;">
      <label>ID number</label>
      <input type="text" name="id_number" value="<?= old($old, 'id_number') ?>">
    </div>
    <div class="field" style="margin-bottom:16px;">
      <label>ID document (PDF, optional)</label>
      <input type="file" name="id_document" accept="application/pdf">
    </div>

    <!-- Staff: phone-based -->
    <div class="field-group-contact" style="display:none;">
      <div class="admin-row admin-row-2b">
        <div class="field">
          <label>Phone number</label>
          <input type="tel" name="phone" placeholder="07XXXXXXXX" value="<?= old($old, 'phone') ?>">
        </div>
        <div class="field">
          <label>Secondary phone (optional)</label>
          <input type="tel" name="phone_secondary" value="<?= old($old, 'phone_secondary') ?>">
        </div>
      </div>
      <div class="field" style="margin-bottom:16px;">
        <label>Email (optional)</label>
        <input type="email" name="email" value="<?= old($old, 'email') ?>">
      </div>
    </div>

    <!-- Driver profession only -->
    <div class="field-group-driver" style="display:none;">
      <div class="admin-row admin-row-2b">
        <div class="field">
          <label>Driving licence (PDF, optional)</label>
          <input type="file" name="license_document" accept="application/pdf">
        </div>
        <div class="field">
          <label>Years of experience</label>
          <input type="number" min="0" name="years_experience" value="<?= old($old, 'years_experience') ?>">
        </div>
      </div>
    </div>

    <!-- Staff: office -->
    <div class="field-group-office" style="display:none;">
      <div class="field" style="margin-bottom:16px;">
        <label>Office</label>
        <select name="office_id">
          <option value="">— No office —</option>
          <?= office_options($offices, (int)($old['office_id'] ?? 0)) ?>
        </select>
      </div>
    </div>

    <div style="display:flex; gap:10px; margin-top:10px;">
      <button type="submit" class="admin-btn">Create</button>
      <a href="/admin/staff" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>

<script>
(function () {
  const select = document.getElementById('professionSelect');
  const groups = {
    contact: document.querySelector('.field-group-contact'),
    driver: document.querySelector('.field-group-driver'),
    office: document.querySelector('.field-group-office'),
  };

  function sync() {
    const v = select.value;
    const isDriver = select.dataset.driver === '1';
    const isStaff = v !== '';

    groups.contact.style.display = isStaff ? 'block' : 'none';
    groups.driver.style.display = isDriver ? 'block' : 'none';
    groups.office.style.display = isStaff ? 'block' : 'none';
  }

  if (select.tagName === 'SELECT') {
    select.dataset.driver = select.options[select.selectedIndex]?.dataset.driver || '0';
    select.addEventListener('change', function () {
      select.dataset.driver = select.options[select.selectedIndex]?.dataset.driver || '0';
      sync();
    });
  }
  sync();
})();
</script>
