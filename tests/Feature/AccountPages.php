<?php
// Standalone view checks. No database or SMS gateway required.
use App\Core\View;
use App\Services\DashboardPreview;

$_SERVER['REQUEST_URI'] = '/admin/preview';
require __DIR__.'/../../bootstrap/app.php';
$_SESSION = ['admin_id'=>42, 'admin_role'=>'superadmin', 'admin_account_type'=>'superadmin',
    'admin_name'=>'Current operator', '_csrf'=>'test'];

function checkAccountPage(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

$original = $_SESSION;
foreach (['frontdesk'=>'href="/admin/bookings"', 'conductor'=>'Assigned trips',
          'manager'=>'Showing activity for your office only', 'admin'=>'Website'] as $type=>$expected) {
    $html = DashboardPreview::render($type, [['id'=>7,'name'=>'Desk operator','office'=>'Moyale']]);
    checkAccountPage(str_contains($html, $expected), "Wrong dashboard for $type");
    checkAccountPage(str_contains($html, 'action="/admin/preview/'.$type.'"'), "No live account switch for $type");
    if ($type === 'frontdesk') {
        checkAccountPage(!str_contains($html, ' inert') && str_contains($html, 'Desk operator')
            && str_contains($html, 'action="/admin/preview/frontdesk"'), 'Missing live account selector');
    } else {
        checkAccountPage(str_contains($html, 'Sample data') && str_contains($html, 'inert'), "Missing preview controls for $type");
    }
    checkAccountPage(!str_contains($html, 'Current operator') && !str_contains($html, 'All Accounts'), "Operator data in $type preview");
    checkAccountPage($_SESSION === $original, "Session changed during $type preview");
}

foreach (['https://example.com','//example.com','/admin/users','/admin/preview/exit','/admin/reports?tab[]=x'] as $url) {
    checkAccountPage(DashboardPreview::destination($url) === null, 'Unsafe preview destination');
}
foreach (['/admin/bookings','/admin/travel-list?date=2026-12-20','/admin/reports?tab=passengers'] as $url) {
    checkAccountPage(DashboardPreview::destination($url) === $url, 'Lost frontdesk destination');
}

foreach (['frontdesk','conductor','manager','admin','superadmin'] as $type) {
    $form = View::render('admin/users/create-'.$type, [
        'old'=>[], 'errors'=>[], 'offices'=>[], 'buses'=>[], 'towns'=>[],
    ], null);
    checkAccountPage(str_contains($form, 'action="/admin/users/create/'.$type.'"'), "Wrong form action for $type");
    $required = ['name','phone','id_number','id_document','passport'];
    if (in_array($type, ['frontdesk','conductor'], true)) {
        checkAccountPage(!str_contains($form, 'name="email"'), "Unexpected email for $type");
    } else {
        $required[] = 'email';
    }
    foreach ($required as $field) {
        checkAccountPage((bool)preg_match('/<input[^>]*name="'.$field.'"[^>]*\brequired\b/', $form), "Missing required $field for $type");
    }
    checkAccountPage(str_contains($form,'name="bus_id"') === ($type === 'conductor'), "Wrong bus options for $type");
}
echo "Dashboard previews and account forms passed.\n";
