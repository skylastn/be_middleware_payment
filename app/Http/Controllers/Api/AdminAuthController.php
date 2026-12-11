<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Model\Request\Auth\RequestOtpRequest;
use App\Model\Request\Auth\VerifyOtpRequest;
use App\Model\Response\Auth\UserResource;
use App\Services\System\AdminAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAuthController extends Controller
{
    private AdminAuthService $authService;

    public function __construct(AdminAuthService $authService)
    {
        $this->authService = $authService;
    }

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
}
