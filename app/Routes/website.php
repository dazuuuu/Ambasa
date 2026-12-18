<?php

use App\Core\Response;
use App\Core\View;
use App\Services\Website;

$websiteEditor = function ($request) use ($requireAdminTier) {
    $requireAdminTier();
    $kind = (string) $request->input('section', 'home');
    if (!isset(Website::SECTIONS[$kind])) {
        (new Response())->notFound();
        return;
    }
    $id = $kind === 'home' ? 1 : (int) $request->input('id', 0);
    $entry = $id ? Website::find($kind, $id, false) : null;
    if ($id && !$entry) {
        (new Response())->notFound();
        return;
    }
    $error = null;
    if ($request->isPost()) {
        if (empty($_SESSION['_csrf']) || !csrf_verify($request->body['_token'] ?? null)) {
            (new Response())->send('Session expired or upload too large. Go back and try again.', 419);
            return;
        }
        try {
            if ($kind === 'home' && $request->input('action') === 'logo') {
                Website::saveLogo($_FILES['logo'] ?? null, isset($request->body['restore_logo']));
                $_SESSION['flash_success'] = 'Website logo updated.';
            } elseif ($request->input('action') === 'delete') {
                if (!$entry) throw new DomainException('Select a saved item.');
                Website::delete($entry);
                $_SESSION['flash_success'] = 'Item deleted.';
            } else {
                Website::save($kind, $entry, $request->body, $_FILES['image'] ?? null);
                $_SESSION['flash_success'] = $kind === 'home' || isset($request->body['published'])
                    ? 'Changes published.' : 'Draft saved. Only admins can see it.';
            }
            (new Response())->redirect('/admin/website?section=' . $kind, 303);
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
            $entry = array_merge($entry ?? [], array_intersect_key($request->body, array_flip(['title','price','body'])));
            $entry['published_at'] = isset($request->body['published']) ? true : null;
        }
    }
    return View::render('admin/website', [
        'pageTitle' => 'Website — Ambasa Liner Admin', 'activeNav' => 'website',
        'adminName' => $_SESSION['admin_name'] ?? 'Admin',
        'kind' => $kind, 'entry' => $entry, 'error' => $error,
        'entries' => $kind === 'home' ? [] : Website::entries($kind, false),
    ], 'admin');
};
$router->get('/admin/website', $websiteEditor);
$router->post('/admin/website', $websiteEditor);

foreach (['services', 'blog'] as $kind) {
    $router->get('/' . $kind, function () use ($kind) {
        return View::render('public/website', [
            'pageTitle' => Website::SECTIONS[$kind] . ' — Ambasa Liner',
            'activePage' => $kind, 'entries' => Website::entries($kind),
        ]);
    });
}

$router->get('/blog/{id}', function ($request, $params) {
    $post = ctype_digit($params['id']) ? Website::find('blog', (int) $params['id']) : null;
    if (!$post) {
        (new Response())->notFound();
        return;
    }
    return View::render('public/article', [
        'pageTitle' => $post['title'] . ' — Ambasa Liner', 'activePage' => 'blog',
        'metaDescription' => mb_substr($post['body'], 0, 155), 'post' => $post,
    ]);
});
