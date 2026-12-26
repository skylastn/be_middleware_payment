<?php

namespace App\Http\Middleware;

use App\Model\Entity\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class LogViewerTokenAuth
{
    public const COOKIE_NAME = 'log_viewer_token';

    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            return $next($request);
        }

        $bearerToken = $request->bearerToken();
        $cookieToken = $request->cookie(self::COOKIE_NAME);
        $token = $bearerToken ?? $cookieToken;

        if ($token) {
            $accessToken = PersonalAccessToken::findToken($token);

            // findToken does not filter expired tokens, so enforce the lifetime here.
            if ($accessToken && $accessToken->tokenable instanceof User && $accessToken->tokenable->isAdmin()
                && (! $accessToken->expires_at || ! $accessToken->expires_at->isPast())) {
                Auth::setUser($accessToken->tokenable);

                // Keep the cookie in sync when authenticating via Bearer token so
                // browser downloads (`window.open`) work without an Authorization header.
                if ($bearerToken !== null && $cookieToken !== $bearerToken) {
                    $minutes = $accessToken->expires_at
                        ? max(1, (int) ceil(now()->diffInSeconds($accessToken->expires_at, false) / 60))
                        : (int) config('backoffice.token_ttl_minutes', 2880);
                    cookie()->queue(cookie(
                        self::COOKIE_NAME,
                        $bearerToken,
                        $minutes,
                        '/',
                        null,
                        $request->secure(),
                        true,
                        false,
                        'lax',
                    ));
                }

                return $next($request);
            }
        }

        if ($request->expectsJson() || $request->is('log-viewer/api/*')) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        return redirect()->route('login');
    }
}
