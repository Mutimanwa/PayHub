<?php

/**
 * Résout le vérificateur de signature associé au driver d'un fournisseur (PSP).
 * Les drivers M3 (MTN, Orange, Wave, PayDunya…) s'enregistrent ici par slug.
 */

namespace App\Domain\Webhook\Services\WebhookVerification;

use App\Domain\Provider\Models\Provider;
use App\Domain\Webhook\Contracts\ProviderWebhookVerifier;
use Illuminate\Http\Request;

class ProviderWebhookVerifierResolver
{
    public function forProvider(Provider $provider, Request $request): ProviderWebhookVerifier
    {
        $tolerance = max(30, (int) config('payhub.webhooks.incoming_tolerance_seconds', 300));

        if ($provider->slug === 'stripe' || ($request->headers->has('Stripe-Signature') && ! $request->headers->has('X-Webhook-Signature'))) {
            return new StripeWebhookVerifier($tolerance);
        }

        // Extensibilité M3 : un provider peut déclarer une classe de vérificateur dédiée.
        $custom = $provider->config_schema['webhook_verifier'] ?? null;
        if (is_string($custom) && is_subclass_of($custom, ProviderWebhookVerifier::class)) {
            return app($custom);
        }

        return new HmacSha256WebhookVerifier($tolerance);
    }
}
