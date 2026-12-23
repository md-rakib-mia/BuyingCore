<?php

use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'permission' => EnsurePermission::class,
            'active' => EnsureAccountActive::class,
            'password.changed' => ForcePasswordChange::class,
            'two-factor' => RequireTwoFactor::class,
        ]);

        // Payment providers post here from outside our site: no CSRF token exists. The handler trusts nothing in the request (see OnlinePaymentService).
        $middleware->validateCsrfTokens(except: ['payments/*']);

        $middleware->appendToGroup('web', [
            // Ends other sessions of an account when its password changes (staff password reset).
            AuthenticateSession::class,
            SecurityHeaders::class,
        ]);

        // A signed-in user who opens /login or /register is sent to the right home for their role.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeUrl() ?? route('home'));

        // Trust the reverse proxy on VPS/cPanel only when explicitly configured.
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ?: null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Friendly 403/404/419/500 pages live in resources/views/errors.
    })
    ->create();
