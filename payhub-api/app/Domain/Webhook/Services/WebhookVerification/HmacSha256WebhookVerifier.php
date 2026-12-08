<?php

/**
 * Vérificateur HMAC-SHA256 horodaté (format PayHub / PSP génériques).
 *
 * En-têtes requis :
 *   X-Webhook-Timestamp: <secondes Unix>
 *   X-Webhook-Signature: sha256=<hex>   (ou <hex>)
 * Signature calculée sur : "{timestamp}.{raw_body}"
 */

namespace App\Domain\Webhook\Services\WebhookVerification;

use App\Domain\Webhook\Contracts\ProviderWebhookVerifier;
use Illuminate\Http\Request;

class HmacSha256WebhookVerifier implements ProviderWebhookVerifier
{
    public function __construct(
        private readonly int $toleranceSeconds = 300
    ) {}

    public function hasSignature(Request $request): bool
    {
        return $request->headers->has('X-Webhook-Signature')
            && $request->headers->has('X-Webhook-Timestamp');
    }

    public function verify(Request $request, string $rawPayload, string $secret): bool
    {
        if ($secret === '' || ! $this->hasSignature($request)) {
            return false;
        }

        $timestampHeader = (string) $request->header('X-Webhook-Timestamp');
        if (! ctype_digit($timestampHeader)) {
            return false;
        }

        $timestamp = (int) $timestampHeader;
        if (abs(now()->getTimestamp() - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        $provided = (string) $request->header('X-Webhook-Signature');
        $provided = str_starts_with($provided, 'sha256=') ? substr($provided, 7) : $provided;

        if (! ctype_xdigit($provided) || strlen($provided) !== 64) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestampHeader.'.'.$rawPayload, $secret);

        return hash_equals($expected, strtolower($provided));
    }
}
