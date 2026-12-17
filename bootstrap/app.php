<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Vercel (and most PaaS/reverse proxies) terminate TLS at the edge and
        // forward X-Forwarded-* headers; trust them so generated URLs use HTTPS.
        $middleware->trustProxies(at: '*');

        $middleware->redirectUsersTo('/dashboard');
        $middleware->redirectGuestsTo('/login');

        // The Vercel Schedule calls this endpoint with a bearer CRON_SECRET.
        $middleware->validateCsrfTokens(except: ['cron/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
