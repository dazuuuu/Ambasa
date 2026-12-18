<?php $selectedType = $lockedType; ?>
<div class="admin-card" style="max-width:520px;">
  <div class="admin-card-title">Add <?= e(ucfirst($lockedType)) ?></div>
  <p>A temporary PIN and staff login link will be sent by SMS.</p>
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
      <label>Phone <span style="font-weight:400;">(required — their temporary PIN and reset code are both texted here)</span></label>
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
        <?= office_options($offices, (int)($old['office_id'] ?? 0)) ?>
      </select>
    </div>
    <div class="field" style="margin-bottom:22px;">
      <label>Or create a new office</label>
      <input type="text" name="new_office_name" placeholder="e.g. Mombasa Office" value="<?= old($old,'new_office_name') ?>" oninput="this.form.main_location.required = !!this.value.trim()">
      <label for="town">Main location for new office</label>
      <?= component('admin/shared/location-select', ['towns'=>$towns, 'selected'=>$old['main_location'] ?? '', 'required'=>!empty($old['new_office_name'])]) ?>
    </div>

    <input type="hidden" name="account_type" value="<?= e($lockedType) ?>">
    <?php if ($lockedType === 'conductor'): ?>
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
    <?php if ($lockedType==='frontdesk'): ?>
      <label><input type="checkbox" name="can_mark_departed" value="1"> Allow recording bus departures</label>
    <?php endif; ?>
    <div style="display:flex; gap:10px;">
      <button type="submit" class="admin-btn">Create account &amp; text credential</button>
      <a href="/admin/users" class="admin-logout" style="width:auto; display:inline-flex; align-items:center; padding:10px 16px; text-decoration:none;">Cancel</a>
    </div>
  </form>
</div>
