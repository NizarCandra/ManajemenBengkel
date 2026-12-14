<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Required when the app is published through an HTTPS reverse proxy
        // such as ngrok, so Laravel recognises the original HTTPS request.
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: ['payments/midtrans/notification']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
