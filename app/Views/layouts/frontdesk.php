<?php
use App\Core\Database;
use App\Services\Inbox;

if (($previewRole ?? $_SESSION['admin_account_type'] ?? '') === 'conductor') {
    require __DIR__.'/conductor.php';
    return;
}
$preview = isset($previewRole);
$operators = $operators ?? [];
$adminName = $adminName ?? $_SESSION['admin_name'] ?? 'Front Desk';
$activeNav = $activeNav ?? '';
$home = $activeNav === 'dashboard';
$section = match ($activeNav) {
    'dashboard'=>'dashboard', 'reports','expenses'=>'reports',
    'profile','credentials','notifications'=>'settings',
    'parcels','parcels-send','send','parcels-receive','parcels-waiting','parcels-item-prices','luggage'=>'parcel',
    'online-approvals'=>'approve',
    default=>'ticketing',
};
$parcelLinks = [
    'Add Parcel'=>'/admin/parcels/send', 'Parcel List'=>'/admin/parcels', 'Item Prices'=>'/admin/parcels/item-prices',
    'Loading Sheet'=>'/admin/reports?tab=loading', 'Dispatch Parcel'=>'/admin/parcels/waiting',
    'Dispatch'=>'/admin/parcels/dispatch',
    'Receive Parcel'=>'/admin/parcels/receive', 'Luggage'=>'/admin/luggage',
];
$reportPermissions = (string) ($_SESSION['admin_report_permissions'] ?? '');
$reportLinks = [];
foreach (\App\Services\FrontdeskReport::TILES as $slug => [$label, $url]) {
    if (!$url || !\App\Services\FrontdeskReport::allowed($reportPermissions, $slug)) continue;
    $reportLinks[$label] = $url;
}
$menus = [
    'dashboard'=>['Dashboard','home',[]],
    'ticketing'=>['Ticketing','tag',['Bookings'=>'/admin/booking-list','Staff Seats'=>'/admin/staff-seats',
        'Travel List'=>'/admin/travel-list','Passenger Manifest'=>'/admin/reports/manifest-trips']],
    'approve'=>['Approve','check',[]],
    'parcel'=>['Parcel','bag',$parcelLinks],
    'reports'=>['Reports','chart',$reportLinks],
    'settings'=>['Settings','settings',['My Profile'=>'/admin/profile','Password & PIN'=>'/admin/credentials','Notifications'=>'/admin/notifications']],
];
if ($preview || !empty($_SESSION['preview_original'])) unset($menus['settings'][2]['Password & PIN']);
$hasPhoto = false;
$pendingApprovals = 0;
if (!$preview) {
    $id = (int)$_SESSION['admin_id'];
    $db = Database::connection();
    $alerts = Inbox::poll($db,$id,-1);
    $photo = $db->prepare('SELECT photo_path FROM admin_users WHERE id=?');
    $photo->execute([$id]);
    $hasPhoto = (bool)$photo->fetchColumn();
    $officeId = $_SESSION['admin_office_id'] ?? null;
    $approvalsSql = "SELECT COUNT(DISTINCT tp.group_token) FROM trip_passengers tp JOIN trips t ON t.id = tp.trip_id
        WHERE tp.channel = 'online' AND tp.payment_method = 'manual' AND tp.payment_status = 'pending'"
        . ($officeId ? ' AND t.office_id = :office' : '');
    $approvalsStmt = $db->prepare($approvalsSql);
    $approvalsStmt->execute($officeId ? ['office' => $officeId] : []);
    $pendingApprovals = (int) $approvalsStmt->fetchColumn();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e($pageTitle) ?> — Ambasa Liner</title>
  <meta name="theme-color" content="#121c30">
  <link rel="manifest" href="/manifest.json">
  <?php foreach (['admin','seatbus','frontdesk'] as $css): ?>
    <link rel="stylesheet" href="/assets/css/<?= $css ?>.css?v=<?= asset_version('css/'.$css.'.css') ?>">
  <?php endforeach; ?>
  <script defer src="/assets/js/app.js?v=<?= asset_version('js/app.js') ?>"></script>
</head>
<body class="admin-body fd">
<?php if ($preview): ?>
  <?= component('admin/shared/preview-bar', compact('previewRole','operators')) ?>
  <?= component('frontdesk/open-account', compact('operators')) ?>
<?php endif; ?>
<div id="frontdeskWorkspace">
<header class="fd-bar no-print">
  <div class="fd-width">
    <a class="fd-logo" href="/admin/dashboard"><img src="/assets/img/logo-ambasa-liner.png?v=<?= asset_version('img/logo-ambasa-liner.png') ?>" alt="Ambasa Liner"></a>
    <nav aria-label="Front desk">
      <?php foreach ($menus as $key=>[$title,$icon,$links]): ?>
        <?php if (!$links): ?>
          <a class="fd-tab" href="<?= $key === 'approve' ? '/admin/online-approvals' : '/admin/dashboard' ?>" <?= $section === $key ? 'aria-current="page"' : '' ?>>
            <i><?= component('frontdesk/icon',['name'=>$icon]) ?></i><?= e($title) ?>
            <?php if ($key === 'approve' && $pendingApprovals > 0): ?>
              <span class="badge"><?= $pendingApprovals ?></span>
            <?php endif; ?>
          </a>
        <?php else: ?>
          <details class="fd-menu fd-<?= $key ?>">
            <summary class="fd-tab" <?= $section === $key ? 'aria-current="true"' : '' ?>>
              <i><?= component('frontdesk/icon',['name'=>$icon]) ?></i><?= e($title) ?>
            </summary>
            <div class="fd-options">
              <?php foreach ($links as $label=>$href): ?>
                <a href="<?= e($href) ?>"><?= e($label) ?></a>
              <?php endforeach; ?>
              <?php if ($key === 'settings'): ?>
                <form action="/admin/logout" method="post"><?= csrf_field() ?><button>Sign out</button></form>
              <?php endif; ?>
            </div>
          </details>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </div>
</header>
<div class="fd-banner no-print">
  <div class="fd-width">
    <div class="fd-heading">
      <h1><?= e($pageTitle) ?></h1>
      <a class="fd-avatar" href="/admin/notifications" aria-label="Notifications"
          <?php if (!$preview): ?>id="inboxBell" data-account="<?= $id ?>" data-latest="<?= (int)$alerts['latest'] ?>"<?php endif; ?>>
        <?php if ($hasPhoto): ?><img src="/admin/profile/photo" alt="">
        <?php else: ?><?= e(mb_strtoupper(mb_substr($adminName,0,1))) ?><?php endif; ?>
        <span class="badge" <?= empty($alerts['unread']) ? 'hidden' : '' ?>><?= (int)($alerts['unread'] ?? 0) ?></span>
      </a>
    </div>
    <a class="fd-home" href="/admin/dashboard"><?= component('frontdesk/icon',['name'=>'home']) ?> Home</a>
    <?php if ($activeNav==='bookings'): ?>
      <nav class="fd-booking-crumb" aria-label="Booking navigation">
        <a href="/admin/booking-list">Booking list</a> › <a href="/admin/bookings">New booking</a>
        <?php if (isset($trip)): ?> · <a href="/admin/travel-list?date=<?= e($trip['travel_date']) ?>&amp;trip_id=<?= (int)$trip['id'] ?>">Travel List</a><?php endif; ?>
      </nav>
    <?php endif; ?>
    <?php if (!empty($_SESSION['preview_original'])): ?><strong>Live frontdesk · <?= e($adminName) ?></strong> · <a href="/admin/preview/exit">Exit preview</a><?php endif; ?>
    <?php if ($home): ?>
      <div class="fd-welcome">
        <div>
          <?php $hour = (int)(new DateTimeImmutable('now',new DateTimeZone('Africa/Nairobi')))->format('G'); ?>
          <h2>Good <?= $hour < 12 ? 'morning' : ($hour < 18 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ',trim($adminName))[0]) ?>.</h2>
          <p>Welcome back.</p>
        </div>
        <form action="/admin/dashboard" method="get" class="fd-filter">
          <select aria-label="Currency"><option>Kenyan Shilling</option></select>
          <input aria-label="From date" required type="date" name="from" value="<?= e($from) ?>">
          <input aria-label="To date" required type="date" name="to" value="<?= e($to) ?>">
          <button>Filter</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>
<main class="fd-width admin-content <?= $home ? 'fd-dashboard' : ($activeNav === 'bookings' ? 'booking-content' : 'desk') ?>">
  <?php if (in_array($activeNav,['tickets','parcels','lookup'],true)): ?>
    <form action="/admin/find-code" method="post" class="admin-card desk-row no-print">
      <?= csrf_field() ?>
      <input name="code" required maxlength="40" autocomplete="off" placeholder="Ticket, PNR, receipt or parcel" aria-label="Record code">
      <button class="admin-btn">Find record</button>
    </form>
  <?php endif; ?>
  <?= $content ?>
</main>
</div>
<div id="receiptModalOverlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9999;" onclick="if(event.target===this)closeReceiptModal()">
  <div style="background:#fff;max-width:95vw;width:480px;max-height:92vh;margin:3vh auto;border-radius:8px;overflow:hidden;position:relative;">
    <button type="button" onclick="closeReceiptModal()" style="position:absolute;top:6px;right:8px;z-index:2;background:none;border:none;font-size:1.4rem;line-height:1;cursor:pointer;color:#333;">&times;</button>
    <iframe id="receiptModalFrame" src="about:blank" style="width:100%;height:92vh;border:0;"></iframe>
  </div>
</div>
<script>
function openReceiptModal(url) {
  document.getElementById('receiptModalFrame').src = url;
  document.getElementById('receiptModalOverlay').style.display = 'block';
  return false;
}
function closeReceiptModal() {
  document.getElementById('receiptModalOverlay').style.display = 'none';
  document.getElementById('receiptModalFrame').src = 'about:blank';
}
</script>
<script>
const frontdeskMenus = document.querySelectorAll('.fd-menu');
document.addEventListener('click', event => {
  for (const menu of frontdeskMenus) if (!menu.contains(event.target)) menu.open = false;
});
document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  for (const menu of frontdeskMenus) if (menu.open) {
    menu.open = false;
    menu.querySelector('summary').focus();
  }
});
</script>
<script src="/assets/js/shared/form-loading.js?v=<?= asset_version('js/shared/form-loading.js') ?>"></script>
<script src="/assets/js/admin/shell.js?v=<?= asset_version('js/admin/shell.js') ?>"></script>
<?php if (!isset($previewRole)): ?><?= component('ai/assistant-widget') ?><?php endif; ?>
</body>
</html>
