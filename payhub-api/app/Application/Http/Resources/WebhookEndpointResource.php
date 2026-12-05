<?php

/**
 * Resource pour les endpoints webhook
 */

namespace App\Application\Http\Resources;

use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MerchantWebhookEndpoint
 */
class WebhookEndpointResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'environment' => $this->environment,
            'events' => $this->events,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
