<?php

/**
 * Resource pour la clé API
 */

namespace App\Application\Http\Resources;

use App\Domain\Identity\Models\ApiKey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ApiKey
 */
class ApiKeyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'public_key' => $this->public_key,
            'environment' => $this->environment,
            'environment_label' => $this->environment_label,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'last_rotated_at' => $this->last_rotated_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'ip_whitelist' => $this->ip_whitelist,
            'permissions' => $this->permissions,
            'rate_limit' => $this->rate_limit,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
