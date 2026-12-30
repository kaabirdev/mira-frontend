<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Zero-terminal bootstrap: creates runtime folders on first request. No-op
// afterwards. Fresh uploads are sent to the guided web installer.
require __DIR__.'/../bootstrap/installer.php';

if (function_exists('mira_bootstrap_install')) {
    mira_bootstrap_install();
}

if (function_exists('mira_cleanup_installer_files')) {
    mira_cleanup_installer_files();
}

// Redirect a fresh upload to the installer before Laravel boots (no APP_KEY
// or database is available yet).
if (function_exists('mira_redirect_to_installer')) {
    mira_redirect_to_installer();
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
