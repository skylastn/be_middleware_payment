<?php

namespace App\Services\System;

use App\Enums\OtpPurpose;
use App\Jobs\SendAdminOtpMail;
use App\Model\Entity\User;
use App\Repository\System\AdminOtpRepository;
use App\Repository\System\UserRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AdminAuthService
{
    private const OTP_LENGTH = 6;

    private UserRepository $userRepository;

    private AdminOtpRepository $otpRepository;

    public function __construct(UserRepository $userRepository, AdminOtpRepository $otpRepository)
    {
        $this->userRepository = $userRepository;
        $this->otpRepository = $otpRepository;
    }

    /**
     * Issue a one-time login code for a backoffice account and queue the email.
     *
     * Admins have full access; other users get the permissions of their
     * access sub-role (or nothing when no sub-role is assigned).
     */
    public function requestLoginOtp(string $email): array
    {
        $email = strtolower(trim($email));
        $purpose = OtpPurpose::ADMIN_LOGIN;

        $user = $this->userRepository->findByEmail($email);
        if (! $user || ! $user->canAccessBackoffice()) {
            throw ValidationException::withMessages([
                'email' => ['This email is not registered for backoffice access.'],
            ]);
        }

        $cooldownSeconds = max(0, (int) env('ADMIN_OTP_RESEND_COOLDOWN_SECONDS', 60));
        $remaining = $this->otpRepository->resendCooldownRemaining($email, $purpose, $cooldownSeconds);
        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'email' => ["Please wait {$remaining} seconds before requesting another code."],
            ]);
        }

        $ttlMinutes = max(1, (int) env('ADMIN_OTP_TTL_MINUTES', 10));
        $code = $this->generateCode();

        $this->otpRepository->put($email, $purpose, Hash::make($code), $ttlMinutes * 60);

        SendAdminOtpMail::dispatch($email, $code, $ttlMinutes)->afterCommit();

        $response = [
            'email' => $email,
            'expires_at' => now()->addMinutes($ttlMinutes)->toIso8601String(),
            'ttl_minutes' => $ttlMinutes,
        ];

        // Local/testing only: expose the code to ease development without a mail server.
        if (app()->environment(['local', 'testing']) && env('ADMIN_OTP_EXPOSE_CODE', false)) {
            $response['code'] = $code;
        }

        return $response;
    }

    /**
     * Validate the one-time code and issue a Sanctum token on success.
     *
     * @return array{user: User, token: string, expires_at: CarbonInterface, ttl_minutes: int}
     */
    public function verifyLoginOtp(string $email, string $code): array
    {
        $email = strtolower(trim($email));
        $purpose = OtpPurpose::ADMIN_LOGIN;

        $otp = $this->otpRepository->get($email, $purpose);

        if ($otp === null) {
            throw ValidationException::withMessages([
                'code' => ['The code is invalid or has expired. Request a new one.'],
            ]);
        }

        if ($otp['attempts'] >= $this->otpRepository->maxAttempts()) {
            $this->otpRepository->consume($email, $purpose);

            throw ValidationException::withMessages([
                'code' => ['Too many attempts. Request a new code.'],
            ]);
        }

        if (! Hash::check($code, $otp['code_hash'])) {
            $this->otpRepository->incrementAttempts($email, $purpose);

            throw ValidationException::withMessages([
                'code' => ['The code is invalid or has expired. Request a new one.'],
            ]);
        }

        $user = $this->userRepository->findByEmail($email);
        if (! $user || ! $user->canAccessBackoffice()) {
            $this->otpRepository->consume($email, $purpose);

            throw ValidationException::withMessages([
                'email' => ['This email is not registered for backoffice access.'],
            ]);
        }

        $this->otpRepository->consume($email, $purpose);

        return $this->issueToken($user);
    }

    /**
     * @return array{user: User, token: string, expires_at: CarbonInterface, ttl_minutes: int}
     */
    private function issueToken(User $user): array
    {
        // Revoke any prior backoffice token so a re-login (or a leaked old token)
        // cannot stay valid past the new session. Only one backoffice session
        // is active per user at a time.
        $user->tokens()->where('name', 'backoffice')->delete();

        // Hard session lifetime: after this the token stops authorizing and
        // Sanctum returns 401, so a stolen token is only useful for this window.
        $ttlMinutes = max(1, (int) env('BACKOFFICE_TOKEN_TTL_MINUTES', 2880));
        $expiration = now()->addMinutes($ttlMinutes);

        $token = $user->createToken('backoffice', ['*'], $expiration)->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
            'expires_at' => $expiration,
            'ttl_minutes' => $ttlMinutes,
        ];
    }

    /**
     * Revoke current access token for authenticated user.
     */
    public function logout(?User $user): void
    {
        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 10 ** self::OTP_LENGTH - 1), self::OTP_LENGTH, '0', STR_PAD_LEFT);
    }
}
