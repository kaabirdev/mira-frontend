<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Zero-terminal bootstrap: creates .env/APP_KEY, copies the bundled SQLite
// database and creates storage folders on first request. No-op afterwards.
require __DIR__.'/../bootstrap/installer.php';

if (function_exists('mira_bootstrap_install')) {
    mira_bootstrap_install();
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
