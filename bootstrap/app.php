<?php

use App\Http\Middleware\EnsureUserCanAccessAdmin;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\LogoutDeactivatedUser;
use App\Http\Middleware\MaintenanceMode;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackVisit;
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
        // Host header allow-list: set TRUSTED_HOSTS=makerade-destockage.com,www.makerade-destockage.com in production
        if ($hosts = array_filter(array_map('trim', explode(',', (string) env('TRUSTED_HOSTS', ''))))) {
            $middleware->trustHosts(at: $hosts, subdomains: false);
        }

        $middleware->alias([
            'admin' => EnsureUserCanAccessAdmin::class,
            'password.fresh' => ForcePasswordChange::class,
        ]);

        $middleware->web(append: [MaintenanceMode::class, SecurityHeaders::class, LogoutDeactivatedUser::class, TrackVisit::class]);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin*') ? route('admin.login') : route('account'));
        $middleware->redirectUsersTo(fn () => route('account'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
