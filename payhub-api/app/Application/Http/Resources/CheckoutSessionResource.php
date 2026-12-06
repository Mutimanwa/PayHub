<?php

/**
 * Resource pour les sessions de checkout
 */

namespace App\Application\Http\Resources;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CheckoutSession
 */
class CheckoutSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'token' => $this->token,
            'amount' => (int) $this->amount,
            'currency' => $this->currency,
            'amount_formatted' => Money::ofMinor((int) $this->amount, (string) $this->currency)->format(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_valid' => $this->isValid(),
            'is_expired' => $this->isExpired(),
            'customer' => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
                'phone' => $this->customer_phone,
            ],
            'checkout_url' => $this->getCheckoutUrl(),
            'payment' => $this->whenLoaded('payment', function () {
                return [
                    'id' => $this->payment->id,
                    'reference' => $this->payment->reference,
                ];
            }),
            'success_url' => $this->success_url,
            'cancel_url' => $this->cancel_url,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
