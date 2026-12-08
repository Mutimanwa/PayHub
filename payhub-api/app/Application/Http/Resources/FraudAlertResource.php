<?php

/**
 * Resource pour les alertes de fraude
 */

namespace App\Application\Http\Resources;

use App\Domain\Fraud\Models\FraudAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FraudAlert
 */
class FraudAlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payment' => $this->whenLoaded('payment', function () {
                return [
                    'id' => $this->payment->id,
                    'reference' => $this->payment->reference,
                    'amount' => $this->payment->amount,
                    'currency' => $this->payment->currency,
                ];
            }),
            'rule' => $this->whenLoaded('rule', function () {
                return [
                    'id' => $this->rule->id,
                    'name' => $this->rule->name,
                    'action' => $this->rule->action_label,
                ];
            }),
            'score' => (float) $this->score,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_resolved' => $this->isResolved(),
            'reviewer' => $this->whenLoaded('reviewer', function () {
                return [
                    'id' => $this->reviewer->id,
                    'name' => $this->reviewer->full_name,
                    'email' => $this->reviewer->email,
                ];
            }),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
