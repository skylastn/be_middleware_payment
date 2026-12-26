<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Model\Request\Auth\RequestOtpRequest;
use App\Model\Request\Auth\VerifyOtpRequest;
use App\Model\Response\Auth\UserResource;
use App\Services\System\AdminAuthService;
use App\Services\System\GoogleAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class AdminAuthController extends Controller
{
    public function __construct(
        private readonly AdminAuthService $authService,
        private readonly GoogleAuthService $googleAuthService,
    ) {}

    public function requestOtp(RequestOtpRequest $request): JsonResponse
    {
        $otpData = $this->authService->requestLoginOtp($request->validated()['email']);

        return response()->json([
            'message' => 'A login code has been sent to your email.',
            'email' => $otpData['email'],
            'expires_at' => $otpData['expires_at'],
            'ttl_minutes' => $otpData['ttl_minutes'],
            ...(isset($otpData['code']) ? ['code' => $otpData['code']] : []),
        ]);
    }

    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $authData = $this->authService->verifyLoginOtp($credentials['email'], $credentials['code']);

        return response()->json([
            'token' => $authData['token'],
            'user' => new UserResource($authData['user']),
            'expires_at' => $authData['expires_at']->toIso8601String(),
        ])->withCookie(cookie(
            'log_viewer_token',
            $authData['token'],
            $authData['ttl_minutes'],
            '/',
            null,
            $request->secure(),
            true,
        ));
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $user->loadMissing('accessRole.permissions.targets');
        }

        return response()->json([
            'user' => $user ? new UserResource($user) : null,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'message' => 'Logged out.',
        ]);
    }

    public function googleConfig(): JsonResponse
    {
        return response()->json([
            'enabled' => $this->googleAuthService->isEnabled(),
        ]);
    }

    public function googleRedirect(): RedirectResponse
    {
        try {
            return redirect()->away($this->googleAuthService->beginLogin());
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->to(GoogleAuthService::loginErrorRedirect($e->getMessage()));
        }
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            $message = $request->query('error') === 'access_denied'
                ? 'Google sign-in was cancelled.'
                : 'Google sign-in failed. Please try again.';

            return redirect()->to(GoogleAuthService::loginErrorRedirect($message));
        }

        try {
            $exchangeCode = $this->googleAuthService->handleCallback(
                (string) $request->query('code', ''),
                (string) $request->query('state', '')
            );

            return redirect()->to('/login?'.http_build_query(['google_code' => $exchangeCode]));
        } catch (InvalidArgumentException|RuntimeException $e) {
            return redirect()->to(GoogleAuthService::loginErrorRedirect($e->getMessage()));
        }
    }

    public function googleExchange(Request $request): JsonResponse
    {
        $code = (string) $request->input('code', '');

        try {
            $authData = $this->googleAuthService->exchangeLoginCode($code);

            return response()->json([
                'token' => $authData['token'],
                'user' => new UserResource($authData['user']),
                'expires_at' => $authData['expires_at']->toIso8601String(),
            ])->withCookie(cookie(
                'log_viewer_token',
                $authData['token'],
                $authData['ttl_minutes'],
                '/',
                null,
                $request->secure(),
                true,
            ));
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => false,
                'code' => $e->getCode() === 403 ? 403 : 422,
                'message' => $e->getMessage(),
                'data' => $e->getMessage(),
            ], $e->getCode() === 403 ? 403 : 422);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'code' => 422,
                'message' => $e->getMessage(),
                'data' => $e->getMessage(),
            ], 422);
        }
    }
}
