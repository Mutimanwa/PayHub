<?php

declare(strict_types=1);

namespace App\Domain\Webhook\Support;

/**
 * Format de signature horodatée `t=<unix>,v1=<hmac_sha256("{t}.{raw_body}")>`
 * partagé par `Stripe-Signature` (entrant) et `X-PayHub-Signature` (sortant marchand).
 */
final class TimestampedHmacSignature
{
    public static function sign(string $rawBody, string $secret, ?int $timestamp = null): string
    {
        $ts = $timestamp ?? now()->getTimestamp();
        $mac = hash_hmac('sha256', $ts.'.'.$rawBody, $secret);

        return "t={$ts},v1={$mac}";
    }

    public static function verify(
        string $rawBody,
        string $secret,
        ?string $header,
        int $toleranceSeconds = 300,
        ?int $now = null,
    ): bool {
        if ($secret === '' || $header === null || trim($header) === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            $kv = explode('=', trim($part), 2);
            if (count($kv) !== 2) {
                continue;
            }

            if ($kv[0] === 't' && ctype_digit($kv[1])) {
                $timestamp = $kv[1];
            } elseif ($kv[0] === 'v1' && strlen($kv[1]) === 64 && ctype_xdigit($kv[1])) {
                $signatures[] = strtolower($kv[1]);
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        $reference = $now ?? now()->getTimestamp();
        if (abs($reference - (int) $timestamp) > max(0, $toleranceSeconds)) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
