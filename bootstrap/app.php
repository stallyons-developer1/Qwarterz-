<?php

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
            'paid-edition' => \App\Http\Middleware\PaidEditionOnly::class,
            'feature' => \App\Http\Middleware\EnsureFeature::class,
            'admin' => \App\Http\Middleware\EnsureAdmin::class,
        ]);

        $middleware->web(append: [\App\Http\Middleware\LogoutBanned::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
