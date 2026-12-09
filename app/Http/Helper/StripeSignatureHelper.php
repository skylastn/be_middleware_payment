<?php

namespace App\Http\Helper;

class StripeSignatureHelper
{
    private const DEFAULT_TOLERANCE = 300;

    /**
     * Verify a Stripe-Signature header against the raw payload and return the decoded event.
     *
     * @return array<string, mixed>|null Null when the signature does not match.
     */
    public static function constructEvent(string $payload, string $signatureHeader, string $secret, int $tolerance = self::DEFAULT_TOLERANCE): ?array
    {
        if ($secret === '' || $signatureHeader === '') {
            return null;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }

            if ($pair[0] === 't') {
                $timestamp = (int) $pair[1];
            } elseif ($pair[0] === 'v1') {
                $signatures[] = $pair[1];
            }
        }

        if ($timestamp === null || $signatures === []) {
            return null;
        }

        if ($tolerance > 0 && abs(time() - $timestamp) > $tolerance) {
            return null;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        $valid = false;
        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                $valid = true;
                break;
            }
        }

        if (! $valid) {
            return null;
        }

        $event = json_decode($payload, true);

        return is_array($event) ? $event : null;
    }
}
