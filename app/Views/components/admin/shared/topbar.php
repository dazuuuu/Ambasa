<?php
/** @var string $crumb */
$crumb = $crumb ?? 'Dashboard';
?>
<div class="admin-topbar">
  <div class="admin-breadcrumb">
    <button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-label="Open menu">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <strong>Admin Panel</strong>
    <span>&rsaquo;</span>
    <span class="current"><?= e($crumb) ?></span>
  </div>
  <div class="admin-topbar-actions">
    <button type="button" class="admin-btn" id="adminInstallBtn" style="display:none; width:auto; padding:7px 14px; font-size:0.82rem;">
      Install App
    </button>
    <button type="button" class="admin-icon-btn" aria-label="Search">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/></svg>
    </button>
    <button type="button" class="admin-icon-btn" aria-label="Notifications">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
      <span class="badge">3</span>
    </button>
    <button type="button" class="admin-icon-btn" id="adminThemeToggle" aria-label="Switch layout: light, dark, or colored" title="Switch layout: light / dark / colored">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
    </button>
  </div>
</div>
