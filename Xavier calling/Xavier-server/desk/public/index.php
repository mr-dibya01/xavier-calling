<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

// The desk server keeps PHP's 30s web limit. A slow first load then dies inside
// the class loader, and the error page itself cannot find BladeCompiler.
set_time_limit(120);

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
