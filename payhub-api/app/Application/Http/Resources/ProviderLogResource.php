<?php

/**
 * Resource pour les logs des fournisseurs
 */

namespace App\Application\Http\Resources;

use App\Domain\Provider\Models\ProviderLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProviderLog
 */
class ProviderLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->whenLoaded('provider', function () {
                return [
                    'id' => $this->provider->id,
                    'name' => $this->provider->name,
                ];
            }),
            'payment_id' => $this->payment_id,
            'http_code' => $this->http_code,
            'is_success' => $this->isSuccess(),
            'duration_ms' => $this->duration_ms,
            'duration_seconds' => $this->duration_in_seconds,
            'request' => $this->request,
            'response' => $this->response,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
