<section class="admin-card profile-card">
  <div class="admin-user">
    <div class="avatar" id="profilePreview">
      <?php if ($profile['photo_path']): ?><img src="/admin/profile/photo" alt="Current photo">
      <?php else: ?><?= e(mb_substr($profile['name'],0,1)) ?><?php endif; ?>
    </div>
    <div><h2><?= e($profile['name']) ?></h2>
      <?= e(ucfirst($profile['account_type'])) ?> · <?= e($profile['office'] ?? 'No assigned office') ?>
    </div>
  </div>
  <?php if ($error): ?><p role="alert" class="admin-auth-error"><?= e($error) ?></p>
  <?php elseif (isset($_GET['saved'])): ?><p role="status">Profile updated.</p><?php endif; ?>
  <form method="post" action="/admin/profile" style="margin-bottom:20px;">
    <?= csrf_field() ?>
    <input type="hidden" name="_form" value="name">
    <div class="field">
      <label for="profileName">Your name</label>
      <input id="profileName" type="text" name="name" value="<?= e($profile['name']) ?>" maxlength="100" required>
    </div>
    <button class="admin-btn">Save name</button>
  </form>
  <form method="post" action="/admin/profile" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field">
      <label for="profilePhoto">Change profile picture</label>
      <input id="profilePhoto" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
      <small>JPG, PNG or WebP up to 3 MB. The center of your photo will be used.</small>
    </div>
    <button class="admin-btn">Save picture</button>
  </form>
</section>
<script>
document.getElementById('profilePhoto').addEventListener('change',function(){
  if (!this.files.length) return;
  const img = new Image();
  img.alt = 'Preview';
  img.onload = () => { URL.revokeObjectURL(img.src); document.getElementById('profilePreview').replaceChildren(img); };
  img.src = URL.createObjectURL(this.files[0]);
});
</script>
