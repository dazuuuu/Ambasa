<?php
use App\Services\Website;
$home = $kind === 'home';
$service = $kind === 'services';
$label = $service ? 'service' : 'post';
$base = '/admin/website?section=' . $kind;
$image = $entry['image_path'] ?? ($home ? Website::HERO : null);
?>
<div class="website-tabs">
  <?php foreach (Website::SECTIONS as $key => $name): ?>
    <a class="<?= $key === $kind ? 'admin-btn' : 'admin-logout' ?>" href="/admin/website?section=<?= $key ?>"><?= $name ?></a>
  <?php endforeach; ?>
  <a class="admin-logout" href="/<?= $home ? '' : $kind ?>" target="_blank" rel="noopener">View live page ↗</a>
</div>
<div class="website-editor">
  <form class="admin-card" action="/admin/website" method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="section" value="<?= $kind ?>">
    <input type="hidden" name="id" value="<?= (int) ($entry['id'] ?? 0) ?>">
    <h2><?= $home ? 'Homepage hero' : ((!empty($entry['id']) ? 'Edit ' : 'New ') . $label) ?></h2>
    <?php if ($error): ?><p class="admin-auth-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <div class="field"><label for="title"><?= $home ? 'Headline' : ($service ? 'Service name' : 'Post title') ?></label>
      <input id="title" name="title" maxlength="150" required value="<?= e($entry['title'] ?? '') ?>">
    </div>
    <?php if ($service): ?>
      <div class="field"><label for="price">Price (KES)</label>
        <input id="price" name="price" type="number" min="0" max="99999999.99" step="0.01" required value="<?= e($entry['price'] ?? '') ?>">
      </div>
    <?php endif; ?>
    <div class="field"><label for="body"><?= $kind === 'blog' ? 'Article text' : 'Description' ?></label>
      <textarea id="body" rows="<?= $kind === 'blog' ? 14 : 5 ?>" name="body" maxlength="<?= $home ? 500 : ($service ? 1000 : 50000) ?>" required><?= e($entry['body'] ?? '') ?></textarea>
    </div>
    <div class="field">
      <label for="photo"><?= $home ? 'Hero' : 'Cover' ?> image · JPEG, PNG or WebP, up to 5 MB</label>
      <input type="file" name="image" id="photo" accept="image/jpeg,image/png,image/webp">
    </div>
    <?php if (!empty($entry['image_path'])): ?>
      <label><input type="checkbox" name="remove_image"> <?= $home ? 'Restore the original bus photo' : 'Remove current photo' ?></label>
    <?php endif; ?>
    <?php if (!$home): ?>
      <label><input type="checkbox" name="published" <?= !empty($entry['published_at']) ? 'checked' : '' ?>> Published on the website</label>
      <small>Leave unchecked to save a private draft or unpublish this <?= $label ?>.</small>
    <?php endif; ?>
    <div class="website-tabs">
      <button type="submit" class="admin-btn"><?= $home ? 'Update homepage' : 'Save ' . $label ?></button>
      <?php if (!$home && !empty($entry['id'])): ?>
        <a class="admin-logout" href="<?= $base ?>">Cancel</a>
        <button type="submit" class="admin-logout" name="action" value="delete" formnovalidate
          onclick="return confirm('Permanently delete this <?= $label ?>?')">Delete</button>
      <?php endif; ?>
    </div>
  </form>
  <aside>
    <div class="admin-card" id="photoPreview" <?= !$image ? 'hidden' : '' ?>>
      <div class="admin-card-title">Image preview</div>
      <img alt="Selected photo" <?= $image ? 'src="' . e($image) . '"' : '' ?>>
    </div>
    <?php if ($home): ?>
      <form class="admin-card" method="post" action="/admin/website" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="section" value="home">
        <input type="hidden" name="action" value="logo">
        <h2>Website logo</h2>
        <p>Shown in the website header and footer.</p>
        <img id="logoPreview" src="<?= e(Website::logo()) ?>" alt="Website logo preview"
             style="display:block;width:100%;height:92px;object-fit:contain;background:#11233a;padding:14px;margin:14px 0;border-radius:8px">
        <div class="field">
          <label for="logo">JPEG, PNG or WebP · up to 5 MB</label>
          <input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp">
          <small>Use a transparent PNG to keep the background clear.</small>
        </div>
        <?php if (Website::logo()!==Website::LOGO): ?>
          <label><input type="checkbox" name="restore_logo"> Restore original logo</label>
        <?php endif; ?>
        <div class="website-tabs"><button class="admin-btn">Update logo</button></div>
      </form>
    <?php else: ?>
      <div class="admin-card">
        <div class="website-tabs"><h2><?= Website::SECTIONS[$kind] ?></h2><a class="admin-logout" href="<?= $base ?>">+ New <?= $label ?></a></div>
        <?php if (!$entries): ?><p>No saved <?= $label ?>s yet.</p><?php endif; ?>
        <?php foreach ($entries as $item): ?>
          <a class="website-item" href="<?= $base ?>&amp;id=<?= (int) $item['id'] ?>">
            <strong><?= e($item['title']) ?></strong>
            <small><?= $item['published_at'] ? 'Published' : 'Draft' ?><?= $service ? ' · KES ' . number_format($item['price'], 2) : '' ?> · Edit</small>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </aside>
</div>
<script>
(() => {
  function bindPreview(file, img, remove, fallback) {
    if (!file) return;
    const original = img.getAttribute('src');
    let url;
    function update() {
      if (url) URL.revokeObjectURL(url);
      url = file.files[0] ? URL.createObjectURL(file.files[0]) : null;
      const src = url || (remove?.checked ? fallback : original);
      if (img.parentElement.id === 'photoPreview') img.parentElement.hidden = !src;
      if (src) img.src = src;
    }
    file.addEventListener('change', update);
    remove?.addEventListener('change', update);
  }
  bindPreview(document.getElementById('photo'), document.querySelector('#photoPreview img'),
    document.querySelector('[name="remove_image"]'), <?= $home ? json_encode(Website::HERO) : 'null' ?>);
  bindPreview(document.getElementById('logo'), document.getElementById('logoPreview'),
    document.querySelector('[name="restore_logo"]'), <?= json_encode(Website::LOGO) ?>);
})();
</script>
