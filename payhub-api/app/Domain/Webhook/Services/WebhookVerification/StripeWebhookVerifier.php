<?php

/**
 * Vérificateur de signature Stripe : en-tête « Stripe-Signature: t=<unix>,v1=<hex> »
 * calculé en HMAC-SHA256 sur « {t}.{raw_body} », tolérance ±300 s par défaut.
 */

namespace App\Domain\Webhook\Services\WebhookVerification;

use App\Domain\Webhook\Contracts\ProviderWebhookVerifier;
use Illuminate\Http\Request;

class StripeWebhookVerifier implements ProviderWebhookVerifier
{
    public function __construct(
        private readonly int $toleranceSeconds = 300
    ) {}

    public function hasSignature(Request $request): bool
    {
        return $request->headers->has('Stripe-Signature');
    }

    public function verify(Request $request, string $rawPayload, string $secret): bool
    {
        if ($secret === '') {
            return false;
        }

        $header = (string) $request->header('Stripe-Signature');
        if ($header === '') {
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
            } elseif ($kv[0] === 'v1' && ctype_xdigit($kv[1]) && strlen($kv[1]) === 64) {
                $signatures[] = strtolower($kv[1]);
            }
        }

        if ($timestamp === null || $signatures === []) {
            return false;
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawPayload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }
}
