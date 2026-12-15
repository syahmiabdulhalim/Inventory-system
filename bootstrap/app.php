<?php

use App\Http\Middleware\AccountGate;
use App\Http\Middleware\RequireTwoFactor;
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
        // Shopify signs its webhooks instead of sending a CSRF token.
        $middleware->validateCsrfTokens(except: ['shopify/webhooks']);
        // Set by the browser to remember a collapsed nav bar; only ever "0" or "1".
        $middleware->encryptCookies(except: ['nav_mini']);
        // In order: turned off or temporary password first, then two-step sign-in.
        $middleware->web(append: [AccountGate::class, RequireTwoFactor::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            // The offline stock page sends with fetch() and shows the message it gets back.
            fn (Request $request) => $request->is('api/*', 'stock/offline/*'),
        );
    })->create();
