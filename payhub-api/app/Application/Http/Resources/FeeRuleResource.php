<?php

/**
 * Resource pour les règles de frais
 */

namespace App\Application\Http\Resources;

use App\Domain\Fee\Models\FeeRule;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FeeRule
 */
class FeeRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fee_type' => $this->fee_type,
            'currency' => $this->currency,
            'percentage' => (float) $this->percentage,
            'fixed_amount' => (int) $this->fixed_amount,
            'min_amount' => $this->min_amount !== null ? (int) $this->min_amount : null,
            'max_amount' => $this->max_amount !== null ? (int) $this->max_amount : null,
            'fixed_amount_formatted' => Money::ofMinor((int) $this->fixed_amount, (string) $this->currency)->format(),
            'min_amount_formatted' => $this->min_amount !== null ? Money::ofMinor((int) $this->min_amount, (string) $this->currency)->format() : null,
            'max_amount_formatted' => $this->max_amount !== null ? Money::ofMinor((int) $this->max_amount, (string) $this->currency)->format() : null,
            'is_active' => $this->is_active,
            'company' => $this->whenLoaded('company', function () {
                return [
                    'id' => $this->company->id,
                    'name' => $this->company->name,
                ];
            }),
            'provider' => $this->whenLoaded('provider', function () {
                return [
                    'id' => $this->provider->id,
                    'name' => $this->provider->name,
                ];
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
