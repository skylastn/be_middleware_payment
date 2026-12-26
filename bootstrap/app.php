<?php

use App\Http\Middleware\AuthenticateClientPaymentToken;
use App\Http\Middleware\AuthenticateProjectToken;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureResourceAccess;
use App\Http\Middleware\LogViewerTokenAuth;
use App\Providers\TelescopeServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Trusted proxy IPs/CIDRs are configured via config/trustedproxy.php (TRUSTED_PROXIES).
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        // `log_viewer_token` is issued on `/api/login/verify-otp` (outside `EncryptCookies`),
        // so exempt it on web and log-viewer routes so download and logout can read it.
        $middleware->encryptCookies(except: ['log_viewer_token']);

        $middleware->alias([
            'admin' => EnsureAdminRole::class,
            'access' => EnsureResourceAccess::class,
            'project.auth' => AuthenticateProjectToken::class,
            'client.token.auth' => AuthenticateClientPaymentToken::class,
            'throttle' => ThrottleRequests::class,
            'log-viewer.auth' => LogViewerTokenAuth::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->withProviders([
        TelescopeServiceProvider::class,
    ])
    ->create();
