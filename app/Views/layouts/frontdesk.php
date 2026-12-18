<?php
$conductor = ($_SESSION['admin_account_type'] ?? '') === 'conductor';
$links = $conductor ? [
    'sales'=>['My sales','reports'], 'parcels'=>['My parcels','parcels'],
    'send'=>['Send parcel','parcels/send'], 'conductor'=>['Assigned trips','conductor/trips'],
] : [
    'sales'=>['My sales','reports'], 'tickets'=>['My tickets','travel-list'],
    'bookings'=>['Sell tickets','bookings'], 'extra'=>['Extra sales','extra-sales'],
    'expenses'=>['My expenses','my-expenses'],
    'parcels'=>['My parcels','parcels'], 'send'=>['Send parcel','parcels/send'],
];
if (!empty($_SESSION['admin_office_id'])) {
    $links['parcels-receive']=['Receive parcels','parcels/receive'];
    $links['parcels-waiting']=['Release parcels','parcels/waiting'];
}
$links['notifications']=['Notifications','notifications'];
$links['profile']=['My profile','profile'];
$panel = $conductor ? 'Conductor' : 'Front Desk';
$activeNav = $activeNav ?? '';
if (in_array(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),['/admin/dashboard','/admin/conductor'],true)) $activeNav='dashboard';
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — Ambasa Staff</title>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= asset_version('css/admin.css') ?>">
<link rel="stylesheet" href="/assets/css/seatbus.css?v=<?= asset_version('css/seatbus.css') ?>">
<script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#0c0e1a">
<script>try{document.documentElement.dataset.theme=localStorage.getItem('admin-theme')||'light'}catch{}</script>
<style>
.desk{display:block;min-width:0}
.desk>.desk-wrap{max-width:1250px;margin:auto}
.desk nav,.desk header,.desk-row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
.desk header{justify-content:space-between}
.desk nav{margin:18px 0}
.desk :is(.admin-btn,.admin-logout){width:auto;text-decoration:none;display:inline-block;padding:10px 14px}
.desk .admin-card{margin:14px 0;overflow-x:auto}
.desk h1{font-size:1.35rem}
.desk .desk-values{display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:18px}
.desk-values strong{display:block;margin-top:6px;font-size:1.15rem}
.desk small{color:var(--admin-text-soft)}
@media print{.desk nav,.desk header,.desk .no-print{display:none}}
</style></head>
<body class="admin-body">
<div class="admin-shell">
<div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>
<aside class="admin-sidebar" id="adminSidebar">
  <div class="admin-brand"><img src="/assets/img/logo-ambasa-liner.png" alt="Ambasa Liner"><span><?= $panel ?></span></div>
  <nav class="admin-nav" aria-label="Staff navigation">
    <?php foreach (['dashboard'=>['Dashboard','dashboard']]+$links as $key=>[$label,$path]): ?>
      <?php if (in_array($key,['dashboard','parcels','notifications'],true)): ?>
        <div class="admin-nav-group-title"><?= ['dashboard'=>'Workspace','parcels'=>'Parcels','notifications'=>'Account'][$key] ?></div>
      <?php endif; ?>
      <a <?= $key===$activeNav?'class="active" aria-current="page"':'' ?> href="/admin/<?= $path ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="admin-sidebar-footer">
    <a class="admin-user" href="/admin/profile"><div class="meta"><strong><?= e($_SESSION['admin_name'] ?? '') ?></strong><span><?= $panel ?></span></div></a>
    <form action="/admin/logout" method="post"><?= csrf_field() ?><button class="admin-logout">Sign out</button></form>
  </div>
</aside>
<div class="admin-main">
<?= component('admin/shared/topbar',['panel'=>$panel,'crumb'=>$pageTitle]) ?>
<main class="admin-content desk"><div class="desk-wrap">
<?php if (!empty($_SESSION['preview_original'])): ?><a href="/admin/preview/exit">Exit preview</a><?php endif; ?>
<?php if (!in_array($activeNav,['profile','notifications'],true)): ?>
<form action="/admin/find-code" method="post" class="desk-row no-print">
  <?= csrf_field() ?>
  <label>All offices · exact code
    <input name="code" maxlength="40" required autocomplete="off" placeholder="Ticket, PNR, receipt or parcel" style="padding:10px;width:min(260px,75vw)">
  </label>
  <button class="admin-btn">Find record</button>
</form>
<?php endif; ?>
<h1><?= e($pageTitle) ?></h1>
<?= $content ?>
</div></main></div></div>
<script src="/assets/js/admin/shell.js?v=<?= asset_version('js/admin/shell.js') ?>"></script>
</body></html>
