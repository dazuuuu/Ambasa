<section class="admin-card" style="max-width:620px">
  <h1 class="admin-card-title">Add Conductor</h1>
  <p>We’ll text a temporary PIN and staff sign-in link to this mobile number.</p>
  <?php foreach ($errors as $error): ?><p class="admin-auth-error"><?= e($error) ?></p><?php endforeach; ?>
  <form method="post" action="/admin/users/create/conductor" enctype="multipart/form-data" style="display:grid;gap:16px">
    <?= csrf_field() ?>
    <?php if (!empty($old['staff_id'])): ?>
      <input type="hidden" name="staff_id" value="<?= (int)$old['staff_id'] ?>">
      <strong>Linking to staff record #<?= (int)$old['staff_id'] ?></strong>
    <?php endif; ?>
    <div class="field">
      <label for="name">Full name</label>
      <input id="name" type="text" name="name" maxlength="100" value="<?= old($old,'name') ?>" required>
    </div>
    <div class="field">
      <label for="phone">Mobile number for SMS</label>
      <input id="phone" type="tel" name="phone" maxlength="20" value="<?= old($old,'phone') ?>" placeholder="07XXXXXXXX" required>
    </div>
    <div class="field">
      <label for="id_number">ID number</label>
      <input id="id_number" type="text" name="id_number" maxlength="30" value="<?= old($old,'id_number') ?>" required>
    </div>
    <div class="field">
      <label for="id_document">ID photo or scan</label>
      <input id="id_document" type="file" name="id_document" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
    </div>
    <div class="field">
      <label for="passport">Passport photo or scan</label>
      <input id="passport" type="file" name="passport" accept=".jpg,.jpeg,.png,.webp,.pdf" required>
      <small>Both files are required. Use JPG, PNG, WebP or PDF, up to 5 MB each.</small>
    </div>
    <div class="field">
      <label>Office</label>
      <select name="office_id">
        <option value="">— No office —</option>
        <?= office_options($offices, (int)($old['office_id'] ?? 0)) ?>
      </select>
    </div>
    <div class="field">
      <label>Or create a new office</label>
      <input type="text" name="new_office_name" placeholder="e.g. Mombasa Office" value="<?= old($old,'new_office_name') ?>" oninput="this.form.main_location.required = !!this.value.trim()">
      <label for="town">Main location for new office</label>
      <?= component('admin/shared/location-select', ['towns'=>$towns, 'selected'=>$old['main_location'] ?? '', 'required'=>!empty($old['new_office_name'])]) ?>
    </div>

    <div class="field">
      <label>Assign to bus <span style="font-weight:400;">(which bus they'll crew — can also be set later from Buses)</span></label>
      <select name="bus_id">
        <option value="">— Not assigned yet —</option>
        <?php foreach ($buses as $bus): ?>
          <option value="<?= (int) $bus['id'] ?>" <?= (int) ($old['bus_id'] ?? 0) === (int) $bus['id'] ? 'selected' : '' ?>><?= e($bus['name']) ?> (<?= e($bus['plate_number']) ?>)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <button class="admin-btn" type="submit">Create conductor &amp; send PIN</button>
      <a style="margin-left:12px" href="/admin/users?type=conductor">Cancel</a>
    </div>
  </form>
</section>
