<?php
/** @var string $crumb */
$crumb = $crumb ?? 'Dashboard';
$id = (int)$_SESSION['admin_id'];
$db = \App\Core\Database::connection();
$alerts = \App\Services\Inbox::poll($db,$id,-1);
$photo = $db->prepare('SELECT photo_path FROM admin_users WHERE id=?');
$photo->execute([$id]);
$hasPhoto = $photo->fetchColumn();
?>
<div class="admin-topbar">
  <div class="admin-breadcrumb">
    <button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-controls="adminSidebar" aria-expanded="false" aria-label="Open menu">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <strong><?= e($panel ?? 'Admin Panel') ?></strong>
    <span>&rsaquo;</span>
    <span class="current"><?= e($crumb) ?></span>
  </div>
  <div class="admin-topbar-actions">
    <button type="button" class="admin-icon-btn page-search" id="pageSearch" aria-label="Find a page" aria-haspopup="dialog" title="Find a page (Ctrl or Command + K)">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
      <span>Find a page</span><kbd>Ctrl K</kbd>
    </button>
    <button type="button" class="admin-btn" id="adminInstallBtn" style="display:none; width:auto; padding:7px 14px; font-size:0.82rem;">
      Install App
    </button>
    <a href="/admin/notifications" class="admin-icon-btn" id="inboxBell" aria-label="Notifications"
       data-latest="<?= $alerts['latest'] ?>" data-account="<?= $id ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
      <span class="badge" aria-live="polite" <?= !$alerts['unread']?'hidden':'' ?>><?= $alerts['unread'] ?></span>
    </a>
    <button type="button" class="admin-icon-btn" id="adminThemeToggle" aria-label="Switch layout: light, dark, or colored" title="Switch layout: light / dark / colored">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
    </button>
    <a href="/admin/layout-preference?set=classic&amp;back=<?= urlencode($_SERVER['REQUEST_URI'] ?? '/admin/dashboard') ?>" class="admin-btn" style="width:auto; padding:7px 14px; font-size:0.78rem;" title="Switch to the old top-nav layout">
      Old layout
    </a>
    <a class="profile-link" href="/admin/profile" title="My profile" aria-label="My profile">
      <?php if ($hasPhoto): ?><img src="/admin/profile/photo" alt="">
      <?php else: ?><?= e(mb_strtoupper(mb_substr($_SESSION['admin_name'] ?? 'A',0,1))) ?><?php endif; ?>
    </a>
  </div>
</div>
<dialog class="page-finder" id="pageFinder" aria-labelledby="findTitle">
  <div class="finder-heading">
    <label for="findQuery" id="findTitle">Where do you want to go?</label>
    <button type="button" aria-label="Close search" id="findClose">×</button>
  </div>
  <input type="search" id="findQuery" autocomplete="off" autofocus placeholder="Try “send a parcel” or “my sales”"
         role="combobox" aria-autocomplete="list" aria-controls="findResults" aria-expanded="true">
  <div id="findResults" role="listbox" aria-label="Matching pages"></div>
  <p id="findEmpty" role="status" hidden>No matching page. Try a shorter phrase.</p>
  <small>↑ ↓ Select &nbsp; · &nbsp; Enter Open &nbsp; · &nbsp; Esc Close</small>
</dialog>
