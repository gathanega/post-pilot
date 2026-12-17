<?php

/**
 * Vercel serverless entrypoint for PostPilot (vercel-php runtime).
 *
 * The bundled application under /var/task is read-only, so Laravel's writable
 * storage directories are redirected to /tmp. Persistent state lives in the
 * external Postgres database (Neon); sessions are stored in encrypted cookies
 * and the cache/queue use the array/sync drivers on Vercel.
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

require __DIR__.'/../public/index.php';
