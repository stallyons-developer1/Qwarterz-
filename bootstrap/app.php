<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\LogoutBanned;
use App\Http\Middleware\PaidEditionOnly;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Stripe posts webhooks without a CSRF token (Cashier checks the Stripe signature instead).
        $middleware->validateCsrfTokens(except: ['stripe/*']);

        $middleware->alias([
            'paid-edition' => PaidEditionOnly::class,
            'feature' => EnsureFeature::class,
            'admin' => EnsureAdmin::class,
        ]);

        $middleware->web(append: [LogoutBanned::class]);

        // Behind Cloudflare / a load balancer: read the visitor's IP and https from X-Forwarded-*.
        // TODO (M14): limit to the real proxy IP ranges on the production server.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
