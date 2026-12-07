<?php

/**
 * Resource pour la configuration fournisseur d'entreprise
 */

namespace App\Application\Http\Resources;

use App\Domain\Provider\Models\CompanyProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CompanyProvider
 */
class CompanyProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => new ProviderResource($this->whenLoaded('provider')),
            'mode' => $this->mode,
            'status' => $this->status,
            'is_default' => $this->is_default,
            'priority' => $this->priority,
            'health_status' => $this->health_status_label,
            'is_available' => $this->isAvailable(),
            'last_health_check' => $this->last_health_check?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
