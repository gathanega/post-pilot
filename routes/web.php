<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\PostController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

// On Vercel all requests are rewritten to the PHP function, so the stylesheet
// is served through Laravel as well (php artisan serve serves the static file).
Route::get('/css/app.css', function () {
    $stylesheet = public_path('css/app.css');

    abort_unless(is_file($stylesheet), 404);

    return response()->file($stylesheet, [
        'Content-Type' => 'text/css; charset=UTF-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('assets.css');

// Scheduler endpoint for the Vercel Schedule (CRON_SECRET in the bearer token).
Route::post('/cron/tick', CronController::class)->name('cron.tick');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::resource('posts', PostController::class);
    Route::post('/posts/{post}/pause', [PostController::class, 'pause'])->name('posts.pause');
    Route::post('/posts/{post}/resume', [PostController::class, 'resume'])->name('posts.resume');
    Route::post('/posts/{post}/run-now', [PostController::class, 'runNow'])->name('posts.run-now');

    Route::get('/connections', [ConnectionController::class, 'index'])->name('connections.index');
    Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
    Route::post('/connections/{connection}/toggle', [ConnectionController::class, 'toggle'])->name('connections.toggle');
    Route::delete('/connections/{connection}', [ConnectionController::class, 'destroy'])->name('connections.destroy');

    Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
});
