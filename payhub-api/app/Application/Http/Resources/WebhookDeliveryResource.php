<?php

/**
 * Resource pour les livraisons de webhook
 */

namespace App\Application\Http\Resources;

use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MerchantWebhookDelivery
 */
class WebhookDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'payment_id' => $this->payment_id,
            'endpoint_id' => $this->endpoint_id,
            'event' => $this->event,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_delivered' => $this->isDelivered(),
            'is_failed' => $this->isFailed(),
            'attempts' => $this->attempts,
            'response_code' => $this->response_code,
            'next_retry_at' => $this->next_retry_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
