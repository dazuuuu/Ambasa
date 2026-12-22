<section class="admin-card" style="max-width:620px">
  <h1 class="admin-card-title">Add Manager</h1>
  <p>Handles bookings, parcels and reporting. Cannot create users, manage the fleet or close trips.</p>
  <?php foreach ($errors as $error): ?><p class="admin-auth-error"><?= e($error) ?></p><?php endforeach; ?>
  <form method="post" action="/admin/users/create/manager" enctype="multipart/form-data" style="display:grid;gap:16px">
    <?= csrf_field() ?>
    <div class="field">
      <label for="name">Full name</label>
      <input id="name" type="text" name="name" maxlength="100" value="<?= old($old,'name') ?>" required>
    </div>
    <div class="field"><label for="accountEmail">Login email</label><input id="accountEmail" name="email" type="email" maxlength="150" required value="<?= old($old,'email') ?>"></div>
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
    <p style="color:var(--admin-text-soft);font-size:.87rem">We’ll text a temporary password and sign-in link. They’ll verify their phone, choose a password and can add a photo from My profile.</p>
    <div>
      <button class="admin-btn" type="submit">Create manager &amp; send password</button>
      <a style="margin-left:12px" href="/admin/users?type=manager">Cancel</a>
    </div>
  </form>
</section>
