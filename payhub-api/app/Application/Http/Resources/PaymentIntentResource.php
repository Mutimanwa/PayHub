<?php

/**
 * Resource pour les intentions de paiement
 */

namespace App\Application\Http\Resources;

use App\Domain\PaymentIntent\Models\PaymentIntent;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PaymentIntent
 */
class PaymentIntentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'amount' => (int) $this->amount,
            'currency' => $this->currency,
            'amount_formatted' => Money::ofMinor((int) $this->amount, (string) $this->currency)->format(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_valid' => $this->isValid(),
            'is_expired' => $this->isExpired(),
            'can_be_confirmed' => $this->canBeConfirmed(),
            'can_be_cancelled' => $this->canBeCancelled(),
            'payment_method_types' => $this->payment_method_types,
            'provider' => $this->whenLoaded('provider', function () {
                return [
                    'id' => $this->provider->id,
                    'name' => $this->provider->name,
                ];
            }),
            'payment' => $this->whenLoaded('payment', function () {
                return [
                    'id' => $this->payment->id,
                    'reference' => $this->payment->reference,
                ];
            }),
            'client_secret' => $this->client_secret,
            'metadata' => $this->metadata,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
