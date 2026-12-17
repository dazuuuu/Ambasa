<?php
use App\Core\Database;
use App\Core\View;
use App\Services\PassengerProfiles;
use App\Services\StaffRecords;

$checkStaffSearch = static function ($request, string $kind, int $limit) use ($requireAdmin) {
    $requireAdmin();
    header('Cache-Control: private, no-store');
    if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
        http_response_code(419);
        exit('Session expired.');
    }
    $bucket = &$_SESSION['search_limits'][$kind];
    if (!$bucket || $bucket['until'] <= time()) $bucket = ['count'=>0,'until'=>time()+60];
    if (++$bucket['count'] > $limit) {
        http_response_code(429);
        exit('Please wait a minute before searching again.');
    }
};

$router->post('/admin/passenger-suggestions', function ($request) use ($checkStaffSearch) {
    $checkStaffSearch($request,'passenger',90);
    if (!in_array($_SESSION['admin_account_type'] ?? '', ['frontdesk','manager','admin','superadmin'],true)) {
        http_response_code(403);
        exit;
    }
    $db = Database::connection();
    $choices = &$_SESSION['profile_choices'][(int)$_SESSION['admin_id']];
    $choices ??= [];
    $data = isset($request->body['token'])
        ? PassengerProfiles::details($db,(string)$request->body['token'],$choices)
        : PassengerProfiles::suggest($db,(string)($request->body['name'] ?? ''),$choices);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
});

$router->post('/admin/find-code', function ($request) use ($checkStaffSearch) {
    $checkStaffSearch($request,'code',20);
    $code = trim((string)($request->body['code'] ?? ''));
    return View::render('frontdesk/lookup',[
        'activeNav'=>'lookup','pageTitle'=>'Find a ticket or parcel',
        'matches'=>StaffRecords::lookup(Database::connection(),$code),
    ],'admin');
});
