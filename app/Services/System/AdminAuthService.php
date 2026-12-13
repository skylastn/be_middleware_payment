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
                'email' => ['Unable to start a login for this email address.'],
            ]);
        }

        $cooldownSeconds = max(0, (int) config('backoffice.otp.resend_cooldown_seconds'));
        $remaining = $this->otpRepository->resendCooldownRemaining($email, $purpose, $cooldownSeconds);
        if ($remaining > 0) {
            throw ValidationException::withMessages([
                'email' => ["Please wait {$remaining} seconds before requesting another code."],
            ]);
        }

        $maxPerDay = max(0, (int) config('backoffice.otp.max_per_day'));
        if ($maxPerDay > 0 && $this->otpRepository->dailySendCount($email) >= $maxPerDay) {
            $minutes = (int) ceil($this->otpRepository->secondsUntilDailyReset($email) / 60);

            throw ValidationException::withMessages([
                'email' => ["You have reached the limit of {$maxPerDay} login codes per day. Try again in {$minutes} minutes."],
            ]);
        }

        $ttlMinutes = max(1, (int) config('backoffice.otp.ttl_minutes'));
        $code = $this->generateCode();

        // Counted only for codes that are really issued, so a rejected request
        // (unknown email, cooldown) never burns the daily quota.
        $this->otpRepository->incrementDailySendCount($email);
        $this->otpRepository->put($email, $purpose, Hash::make($code), $ttlMinutes * 60);

        SendAdminOtpMail::dispatch($email, $code, $ttlMinutes)->afterCommit();

        $response = [
            'email' => $email,
            'expires_at' => now()->addMinutes($ttlMinutes)->toIso8601String(),
            'ttl_minutes' => $ttlMinutes,
        ];

        // Local/testing only: expose the code to ease development without a mail server.
        if (app()->environment(['local', 'testing']) && config('backoffice.otp.expose_code')) {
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
                'email' => ['Unable to complete a login for this email address.'],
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
        $ttlMinutes = max(1, (int) config('backoffice.token.ttl_minutes'));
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
