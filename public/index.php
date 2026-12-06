<?php

/**
 * Front controller. Every request is routed here by public/.htaccess;
 * all real logic lives in app/ (bootstrap -> Application -> Router -> View).
 */

$app = require __DIR__ . '/../bootstrap/app.php';
$app->run();
