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
    <h2><?= $home ? 'Homepage banner' : ((!empty($entry['id']) ? 'Edit ' : 'New ') . $label) ?></h2>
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
      <label for="photo"><?= $home ? 'Banner' : 'Cover' ?> image · JPEG, PNG or WebP, up to 5 MB</label>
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
    <?php if (!$home): ?>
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
  const preview = document.getElementById('photoPreview');
  const img = preview.querySelector('img');
  const original = img.getAttribute('src');
  const remove = document.querySelector('[name="remove_image"]');
  const file = document.getElementById('photo');
  let url;
  function update() {
    if (url) URL.revokeObjectURL(url);
    url = file.files[0] ? URL.createObjectURL(file.files[0]) : null;
    const src = url || (remove?.checked ? <?= $home ? json_encode(Website::HERO) : 'null' ?> : original);
    preview.hidden = !src;
    if (src) img.src = src;
  }
  file.addEventListener('change', update);
  remove?.addEventListener('change', update);
})();
</script>
