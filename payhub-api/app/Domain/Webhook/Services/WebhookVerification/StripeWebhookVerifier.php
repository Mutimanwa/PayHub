<?php

/**
 * Vérificateur de signature Stripe : en-tête « Stripe-Signature: t=<unix>,v1=<hex> »
 * calculé en HMAC-SHA256 sur « {t}.{raw_body} », tolérance ±300 s par défaut.
 */

namespace App\Domain\Webhook\Services\WebhookVerification;

use App\Domain\Webhook\Contracts\ProviderWebhookVerifier;
use App\Domain\Webhook\Support\TimestampedHmacSignature;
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
        return TimestampedHmacSignature::verify(
            $rawPayload,
            $secret,
            $request->header('Stripe-Signature'),
            $this->toleranceSeconds,
        );
    }
}
