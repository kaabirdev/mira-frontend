<?php

use App\Http\Middleware\AdminSessionTimeout;
use App\Http\Middleware\EnsureAdminHost;
use App\Http\Middleware\EnsureAdminIp;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'security.headers' => SecurityHeaders::class,
            'admin.host' => EnsureAdminHost::class,
            'public.host' => \App\Http\Middleware\EnsurePublicHost::class,
            'admin.ip' => EnsureAdminIp::class,
            'admin.timeout' => AdminSessionTimeout::class,
            'admin.super' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'api.key' => \App\Http\Middleware\AuthenticateApiKey::class,
        ]);

        $middleware->redirectGuestsTo(function ($request) {
            if (strtolower($request->getHost()) === strtolower((string) config('mira.admin_host'))) {
                return route('admin.login');
            }

            return route('login');
        });
        $middleware->redirectUsersTo(fn ($request) => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
