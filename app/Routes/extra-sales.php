<?php
use App\Core\Database;
use App\Core\View;
use App\Policies\Frontdesk;
use App\Services\ExtraSale;

$extraSales = function ($request) use ($requireAdmin) {
    $requireAdmin();
    if (!in_array($_SESSION['admin_account_type'] ?? '', ['admin','superadmin','frontdesk'], true)) {
        http_response_code(403);
        exit('Forbidden');
    }
    $desk = Frontdesk::active();
    if ($desk !== ($request->path === '/admin/luggage')) {
        http_response_code(403);
        exit('Forbidden');
    }
    $db = Database::connection();
    $error = null;
    if ($request->isPost()) {
        if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
            http_response_code(419);
            exit('Session expired.');
        }
        try {
            ExtraSale::record($db, $_SESSION, $request->body);
            header('Location: '.$request->path.'?saved=1', true, 303);
            exit;
        } catch (DomainException $e) {
            $error = $e->getMessage();
        }
    }
    if (isset($request->query['print'])) {
        $receipt = $db->prepare('SELECT s.*, u.name, p.receipt_number FROM extra_sales s
            JOIN admin_users u ON u.id=s.seller_id LEFT JOIN trip_passengers p ON p.id=s.ticket_id
            WHERE s.receipt=?' . ($desk ? " AND s.seller_id=? AND s.category='luggage'" : ''));
        $args = [(string) $request->query['print']];
        if ($desk) $args[] = $_SESSION['admin_id'];
        $receipt->execute($args);
        $record = $receipt->fetch();
        if (!$record) {
            http_response_code(404);
            exit('Receipt unavailable.');
        }
        return View::render('admin/extra-receipt', ['record'=>$record], null);
    }
    $stmt = $db->prepare('SELECT s.*,u.name FROM extra_sales s JOIN admin_users u ON u.id=s.seller_id'
        . ($desk ? " WHERE seller_id=? AND category='luggage'" : '') . ' ORDER BY s.id DESC LIMIT 50');
    $stmt->execute($desk ? [$_SESSION['admin_id']] : []);
    return View::render('admin/extra-sales', [
        'pageTitle'=>$desk ? 'Luggage' : 'Extra sales','activeNav'=>$desk ? 'luggage' : 'extra','adminName'=>$_SESSION['admin_name'],
        'records'=>$stmt->fetchAll(), 'desk'=>$desk, 'error'=>$error, 'old'=>$request->body,
    ], $desk ? 'frontdesk' : 'admin');
};
$router->get('/admin/extra-sales', $extraSales);
$router->post('/admin/extra-sales', $extraSales);
$router->get('/admin/luggage', $extraSales);
$router->post('/admin/luggage', $extraSales);
