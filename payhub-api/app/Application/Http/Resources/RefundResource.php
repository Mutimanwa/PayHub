<?php

/**
 * Resource pour les remboursements
 */

namespace App\Application\Http\Resources;

use App\Domain\Refund\Models\Refund;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
class RefundResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'amount' => (int) $this->amount,
            'currency' => $this->effectiveCurrency(),
            'amount_formatted' => Money::ofMinor((int) $this->amount, $this->effectiveCurrency())->format(),
            'reason' => $this->reason,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_final' => $this->isFinal(),
            'can_be_cancelled' => $this->canBeCancelled(),
            'is_processing' => $this->isProcessing(),
            'payment' => $this->whenLoaded('payment', function () {
                return [
                    'id' => $this->payment->id,
                    'reference' => $this->payment->reference,
                    'amount' => (int) $this->payment->amount,
                    'currency' => $this->payment->currency,
                ];
            }),
            'provider_refund_id' => $this->provider_refund_id,
            'failure_reason' => $this->failure_reason,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
