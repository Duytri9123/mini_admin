<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The admin host (https admin host consumed by the mobile client's
        // environment.ts) terminates TLS at a reverse proxy / load balancer.
        // Trust forwarded headers so the framework detects the original https
        // scheme for API + WebSocket (broadcasting auth) traffic (req 16.4).
        // Configure TRUSTED_PROXIES per environment (e.g. the LB IP/CIDR);
        // defaults to trusting all proxies when unset.
        $middleware->trustProxies(
            at: ($proxies = env('TRUSTED_PROXIES', '*')) === '*'
                ? '*'
                : explode(',', $proxies),
        );

        // API-only app: there is no "login" page to redirect guests to. Returning
        // null from the redirect callback makes the Authenticate middleware throw
        // an AuthenticationException, which is rendered as a 401 JSON response
        // (instead of crashing with "Route [login] not defined").
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
