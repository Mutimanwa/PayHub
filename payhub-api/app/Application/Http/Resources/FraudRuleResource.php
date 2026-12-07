<?php

/**
 * Resource pour les règles de fraude
 */

namespace App\Application\Http\Resources;

use App\Domain\Fraud\Models\FraudRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FraudRule
 */
class FraudRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'condition_type' => $this->condition_type,
            'condition_type_label' => $this->condition_type_label,
            'condition_value' => $this->condition_value,
            'action' => $this->action,
            'action_label' => $this->action_label,
            'is_blocking' => $this->isBlocking(),
            'requires_review' => $this->requiresReview(),
            'priority' => $this->priority,
            'is_active' => $this->is_active,
            'alerts_count' => $this->whenCounted('alerts'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
