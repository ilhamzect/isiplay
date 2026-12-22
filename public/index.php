<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Extracted straight into a web root, the root .htaccess
// sends /shop/x to /shop/public/x. Tell Laravel the app lives at /shop, so
// routes and URLs don't pick up "/public".
if (isset($_SERVER['SCRIPT_NAME'], $_SERVER['REQUEST_URI'])) {
    $publicDir = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    $path = strtok($_SERVER['REQUEST_URI'], '?');
    if (str_ends_with($publicDir, '/public') && $path !== $publicDir && ! str_starts_with($path, $publicDir.'/')) {
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = substr($publicDir, 0, -strlen('/public')).'/index.php';
    }
    unset($publicDir, $path);
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
