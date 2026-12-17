<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

/**
 * Vercel serverless entrypoint for PostPilot (vercel-php runtime).
 *
 * The bundled application under /var/task is read-only, so Laravel's writable
 * storage directories are redirected to /tmp. Persistent state lives in the
 * external Postgres database (Neon); sessions are stored in encrypted cookies
 * and the queue uses the sync driver on Vercel.
 *
 * This file intentionally bootstraps Laravel itself instead of requiring
 * public/index.php. public/index.php is excluded from the Vercel upload (see
 * .vercelignore) so Vercel's static file layer cannot serve it as source code
 * at "/" or "/index.php".
 */

$storage = getenv('LARAVEL_STORAGE_PATH') ?: '/tmp/storage';

foreach ([
    $storage.'/app',
    $storage.'/framework/cache/data',
    $storage.'/framework/sessions',
    $storage.'/framework/views',
    $storage.'/logs',
] as $directory) {
    if (! is_dir($directory)) {
        @mkdir($directory, 0777, true);
    }
}

$_ENV['LARAVEL_STORAGE_PATH'] = $storage;
$_SERVER['LARAVEL_STORAGE_PATH'] = $storage;
putenv('LARAVEL_STORAGE_PATH='.$storage);

// Compiled Blade views must go to the writable /tmp directory as well.
if (! getenv('VIEW_COMPILED_PATH')) {
    $views = $storage.'/framework/views';
    $_ENV['VIEW_COMPILED_PATH'] = $views;
    $_SERVER['VIEW_COMPILED_PATH'] = $views;
    putenv('VIEW_COMPILED_PATH='.$views);
}

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $storage.'/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
