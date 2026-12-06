<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Normalize SCRIPT_NAME when Apache DocumentRoot points to the project root and rewrites into /public/
if (
    isset($_SERVER['SCRIPT_NAME'])
    && str_ends_with($_SERVER['SCRIPT_NAME'], '/public/index.php')
    && ! str_starts_with($_SERVER['REQUEST_URI'] ?? '/', '/public/')
) {
    $prefix = substr($_SERVER['SCRIPT_NAME'], 0, -strlen('/public/index.php'));
    $_SERVER['SCRIPT_NAME'] = $prefix.'/index.php';
    $_SERVER['PHP_SELF'] = $prefix.'/index.php';
}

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
