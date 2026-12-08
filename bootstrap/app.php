<?php

use App\Http\Middleware\EnsureInstanceIsSetUp;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy (Traefik, Caddy, nginx) that terminates TLS.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            EnsureInstanceIsSetUp::class,
            HandleInertiaRequests::class,
        ]);

        // The first-run setup must win over "please log in" on a fresh instance.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureInstanceIsSetUp::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
