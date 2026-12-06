<?php

/**
 * Public site routes. Loaded by Application::loadRoutes() with $router
 * already in scope (see app/Core/Application.php).
 */

use App\Core\View;

/** @var \App\Core\Router $router */

$destinations = fn () => require BASE_PATH . '/app/Data/destinations.php';

$router->get('/', function () use ($destinations) {
    $all = $destinations();

    return View::render('public/home', [
        'pageTitle' => 'Ambasa Liner — Passenger Transport',
        'activePage' => 'home',
        'popularDestinations' => array_slice($all, 0, 3),
    ]);
});

$router->get('/destinations', function () use ($destinations) {
    return View::render('public/destinations/index', [
        'pageTitle' => 'Destinations — Ambasa Liner',
        'activePage' => 'destinations',
        'destinations' => $destinations(),
    ]);
});

$router->get('/destinations/{slug}', function ($request, $params) use ($destinations) {
    $match = null;

    foreach ($destinations() as $item) {
        if ($item['slug'] === $params['slug']) {
            $match = $item;
            break;
        }
    }

    if ($match === null) {
        http_response_code(404);

        return View::render('errors/404', [
            'pageTitle' => 'Route not found — Ambasa Liner',
            'activePage' => 'destinations',
        ]);
    }

    return View::render('public/destinations/show', [
        'pageTitle' => $match['from'] . ' to ' . $match['to'] . ' — Ambasa Liner',
        'activePage' => 'destinations',
        'destination' => $match,
    ]);
});

$router->get('/pricing', function () use ($destinations) {
    return View::render('public/pricing', [
        'pageTitle' => 'Pricing — Ambasa Liner',
        'activePage' => 'pricing',
        'destinations' => $destinations(),
    ]);
});

$router->get('/about', function () {
    return View::render('public/about', [
        'pageTitle' => 'About — Ambasa Liner',
        'activePage' => 'about',
    ]);
});

$router->get('/contact', function () {
    return View::render('public/contact', [
        'pageTitle' => 'Contact — Ambasa Liner',
        'activePage' => 'contact',
        'status' => null,
        'old' => [],
    ]);
});

$router->post('/contact', function ($request) {
    $values = [
        'name' => trim((string) $request->input('name')),
        'email' => trim((string) $request->input('email')),
        'subject' => trim((string) $request->input('subject')),
        'message' => trim((string) $request->input('message')),
    ];

    $isValid = $values['name'] !== ''
        && $values['message'] !== ''
        && filter_var($values['email'], FILTER_VALIDATE_EMAIL);

    // No mail/database wiring yet — this just confirms the form round-trips.
    return View::render('public/contact', [
        'pageTitle' => 'Contact — Ambasa Liner',
        'activePage' => 'contact',
        'status' => $isValid ? 'success' : 'error',
        'old' => $values,
    ]);
});
