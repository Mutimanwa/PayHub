<?php

/**
 * Resource pour les retraits
 */

namespace App\Application\Http\Resources;

use App\Domain\Payout\Models\Payout;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payout
 */
class PayoutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'reference' => $this->reference,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'payout_method' => $this->payout_method,
            'payout_method_label' => $this->payout_method_label,
            'destination_details' => $this->destination_details,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_final' => $this->isFinal(),
            'can_be_cancelled' => $this->canBeCancelled(),
            'is_processing' => $this->isProcessing(),
            'provider_payout_id' => $this->provider_payout_id,
            'failure_reason' => $this->failure_reason,
            'processed_at' => $this->processed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
