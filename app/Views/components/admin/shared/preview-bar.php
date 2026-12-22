<style>
.preview-bar {flex-wrap:wrap;gap:10px}
.preview-bar nav {display:flex;gap:4px;flex-wrap:wrap}
.preview-bar a {color:var(--admin-text);text-decoration:none;padding:8px 10px;border-radius:8px;font-size:.86rem}
.preview-bar a:hover {background:var(--admin-bg)}
.preview-bar a[aria-current] {color:white;background:#2158ba}
.preview-bar small {display:block;color:var(--admin-text-soft)}
.preview-bar form {display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.preview-bar select {padding:9px;max-width:72vw;border:1px solid var(--admin-border);border-radius:8px}
.preview-bar .admin-btn {width:auto;padding:10px 16px}
</style>
<header class="admin-topbar preview-bar">
  <?php if ($previewRole !== 'frontdesk'): ?>
  <button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open menu">☰</button>
  <?php endif; ?>
  <div><strong>Dashboard preview</strong><small><?= $previewRole === 'frontdesk' ? 'Choose an action to open a live staff account' : 'Read-only · Sample data' ?></small></div>
  <nav aria-label="Preview role">
    <?php foreach (App\Services\DashboardPreview::roles($_SESSION) as $key=>$label): ?>
      <a href="/admin/preview?role=<?= $key ?>" <?= $previewRole === $key ? 'aria-current="page"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if (!$operators): ?>
    <small>No active accounts available for this role.</small>
  <?php elseif ($previewRole === 'frontdesk'): ?>
    <button type="button" id="openLiveDesk" class="admin-btn">Open live frontdesk</button>
  <?php else: ?>
    <form method="post" action="/admin/preview/<?= e($previewRole) ?>">
      <?= csrf_field() ?>
      <select required name="operator" aria-label="Live account">
        <option value="">Choose a live account</option>
        <?php foreach ($operators as $operator): ?>
          <option value="<?= (int)$operator['id'] ?>"><?= e($operator['name'].' · '.($operator['office'] ?? 'No office')) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="admin-btn">Open live account</button>
      <small>Changes will be saved under this account.</small>
    </form>
  <?php endif; ?>
  <a href="/admin/dashboard">Exit preview &times;</a>
</header>
