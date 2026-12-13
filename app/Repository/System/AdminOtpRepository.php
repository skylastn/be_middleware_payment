<?php

namespace App\Repository\System;

use App\Enums\OtpPurpose;
use App\Interface\RedisServiceInterface;

class AdminOtpRepository
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private RedisServiceInterface $redis) {}

    /**
     * Store a new OTP for the email/purpose pair, replacing any previous one.
     */
    public function put(string $email, OtpPurpose $purpose, string $codeHash, int $ttlSeconds): void
    {
        $this->redis->set($this->key($email, $purpose), [
            'code_hash' => $codeHash,
            'attempts' => 0,
        ], $ttlSeconds);
    }

    /**
     * @return array{code_hash: string, attempts: int}|null
     */
    public function get(string $email, OtpPurpose $purpose): ?array
    {
        $data = $this->redis->get($this->key($email, $purpose));

        if (! is_array($data) || empty($data['code_hash'])) {
            return null;
        }

        return [
            'code_hash' => (string) $data['code_hash'],
            'attempts' => (int) ($data['attempts'] ?? 0),
        ];
    }

    public function incrementAttempts(string $email, OtpPurpose $purpose): int
    {
        $data = $this->get($email, $purpose);
        if ($data === null) {
            return 0;
        }

        $attempts = $data['attempts'] + 1;
        $ttl = $this->redis->ttl($this->key($email, $purpose));

        $this->redis->set($this->key($email, $purpose), [
            'code_hash' => $data['code_hash'],
            'attempts' => $attempts,
        ], $ttl > 0 ? $ttl : 1);

        return $attempts;
    }

    public function consume(string $email, OtpPurpose $purpose): void
    {
        $this->redis->del($this->key($email, $purpose));
    }

    /**
     * Seconds left before another OTP may be requested, 0 when allowed.
     */
    public function resendCooldownRemaining(string $email, OtpPurpose $purpose, int $cooldownSeconds): int
    {
        if ($cooldownSeconds <= 0) {
            return 0;
        }

        $ttl = $this->redis->ttl($this->key($email, $purpose));

        return $ttl > 0 ? max(0, min($ttl, $cooldownSeconds)) : 0;
    }

    /**
     * How many codes were issued for this email today.
     */
    public function dailySendCount(string $email): int
    {
        return (int) ($this->redis->get($this->dailyKey($email)) ?? 0);
    }

    /**
     * Record one issued code. The counter expires at the end of the day, so the
     * quota resets at midnight instead of on a rolling window.
     */
    public function incrementDailySendCount(string $email): int
    {
        $key = $this->dailyKey($email);

        if ($this->redis->has($key)) {
            return $this->redis->increment($key);
        }

        $this->redis->setex($key, $this->secondsUntilTomorrow(), 1);

        return 1;
    }

    /**
     * Seconds until the daily quota resets, for the error message.
     */
    public function secondsUntilDailyReset(string $email): int
    {
        $ttl = $this->redis->ttl($this->dailyKey($email));

        return $ttl > 0 ? $ttl : $this->secondsUntilTomorrow();
    }

    public function maxAttempts(): int
    {
        return self::MAX_ATTEMPTS;
    }

    private function dailyKey(string $email): string
    {
        return 'admin_otp:daily:'.strtolower(trim($email)).':'.now()->format('Ymd');
    }

    private function secondsUntilTomorrow(): int
    {
        return max(1, (int) round(now()->diffInSeconds(now()->endOfDay(), false)));
    }

    private function key(string $email, OtpPurpose $purpose): string
    {
        return 'admin_otp:'.$purpose->value.':'.strtolower(trim($email));
    }
}
