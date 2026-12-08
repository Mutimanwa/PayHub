<?php

/**
 * Resource pour les notifications
 */

namespace App\Application\Http\Resources;

use App\Domain\Notification\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Notification
 */
class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'channel' => $this->channel,
            'channel_label' => $this->channel_label,
            'recipient' => $this->recipient,
            'subject' => $this->subject,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_sent' => $this->isSent(),
            'is_delivered' => $this->isDelivered(),
            'is_failed' => $this->isFailed(),
            'attempts' => $this->attempts,
            'max_attempts' => $this->max_attempts,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'next_retry_at' => $this->next_retry_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
