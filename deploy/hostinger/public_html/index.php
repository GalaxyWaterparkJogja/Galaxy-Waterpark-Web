<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$appBasePath = dirname(__DIR__) . '/laravel-app';

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $appBasePath . '/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $appBasePath . '/vendor/autoload.php';

// Bootstrap Laravel and bind Hostinger's public_html as the public path...
/** @var Application $app */
$app = require_once $appBasePath . '/bootstrap/app.php';
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
