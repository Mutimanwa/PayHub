<?php

/**
 * Resource pour les applications développeur
 */

namespace App\Application\Http\Resources;

use App\Domain\Developer\Models\DeveloperApp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DeveloperApp
 */
class DeveloperAppResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'callback_url' => $this->callback_url,
            'webhook_url' => $this->webhook_url,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_active' => $this->isActive(),
            'api_version' => $this->api_version,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
