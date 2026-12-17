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
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — Ambasa Staff</title>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= asset_version('css/admin.css') ?>">
<link rel="stylesheet" href="/assets/css/seatbus.css?v=<?= asset_version('css/seatbus.css') ?>">
<script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
<style>
body.admin-body{overflow:auto;height:auto}
.desk{max-width:1250px;margin:auto;padding:18px}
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
<main class="desk">
<header><strong>Ambasa Liner · <?= $conductor ? 'Conductor' : 'Front Desk' ?></strong><span><?= e($_SESSION['admin_name'] ?? '') ?></span>
<?php if (!empty($_SESSION['preview_original'])): ?><a href="/admin/preview/exit">Exit preview</a><?php endif; ?>
<form action="/admin/logout" method="post"><?= csrf_field() ?><button class="admin-logout">Sign out</button></form></header>
<nav><a href="/admin/dashboard" class="admin-logout">Dashboard</a><?php foreach ($links as $key=>[$label,$path]): ?>
<a class="<?= $key===$activeNav?'admin-btn':'admin-logout' ?>" href="/admin/<?= $path ?>"><?= $label ?></a>
<?php endforeach; ?></nav>
<form action="/admin/find-code" method="post" class="desk-row no-print">
  <?= csrf_field() ?>
  <label>All offices · exact code
    <input name="code" maxlength="40" required autocomplete="off" placeholder="Ticket, PNR, receipt or parcel" style="padding:10px;width:min(260px,75vw)">
  </label>
  <button class="admin-btn">Find record</button>
</form>
<h1><?= e($pageTitle) ?></h1>
<?= $content ?>
</main></body></html>
