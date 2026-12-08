<?php

/**
 * Resource pour le paiement
 */

namespace App\Application\Http\Resources;

use App\Domain\Payment\Models\Payment;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $rawMetadata = is_array($this->metadata) ? $this->metadata : [];
        $publicMetadata = array_filter(
            $rawMetadata,
            static fn (string|int $key): bool => ! (is_string($key) && str_starts_with($key, '_')),
            ARRAY_FILTER_USE_KEY,
        );
        $action = isset($rawMetadata['_gateway_action']) && is_array($rawMetadata['_gateway_action'])
            ? $rawMetadata['_gateway_action']
            : null;

        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'external_reference' => $this->external_reference,
            'amount' => (int) $this->amount,
            'fee' => (int) $this->fee,
            'net_amount' => (int) $this->net_amount,
            'currency' => $this->currency,
            'amount_formatted' => Money::ofMinor((int) $this->amount, (string) $this->currency)->format(),
            'fee_formatted' => Money::ofMinor((int) $this->fee, (string) $this->currency)->format(),
            'net_amount_formatted' => Money::ofMinor((int) $this->net_amount, (string) $this->currency)->format(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_final' => $this->isFinal(),
            'can_be_refunded' => $this->canBeRefunded(),
            'can_be_cancelled' => $this->canBeCancelled(),
            'environment' => $this->environment,
            'environment_label' => $this->environment_label,
            'customer' => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
                'phone' => $this->customer_phone,
            ],
            'provider' => $this->whenLoaded('provider', function () {
                return [
                    'id' => $this->provider->id,
                    'name' => $this->provider->name,
                    'type' => $this->provider->type,
                ];
            }),
            'payment_method' => $this->whenLoaded('paymentMethod', function () {
                return [
                    'id' => $this->paymentMethod->id,
                    'name' => $this->paymentMethod->name,
                    'type' => $this->paymentMethod->type_label,
                ];
            }),
            'items' => $this->whenLoaded('items', function () {
                $this->items->each->setRelation('payment', $this->resource);

                return PaymentItemResource::collection($this->items);
            }),
            'metadata' => $publicMetadata === [] ? null : $publicMetadata,
            'provider_transaction_id' => $this->provider_transaction_id,
            'payment_url' => is_array($action) ? ($action['payment_url'] ?? null) : null,
            'payment_action' => $action,
            'redirect_url' => $this->redirect_url,
            'callback_url' => $this->callback_url,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
