<?php

/**
 * Resource pour le fournisseur
 */

namespace App\Application\Http\Resources;

use App\Domain\Provider\Models\Provider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Provider
 */
class ProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'can_process_payments' => $this->canProcessPayments(),
            'supports_refund' => $this->supports_refund,
            'supports_webhook' => $this->supports_webhook,
            'supports_recurring' => $this->supports_recurring,
            'logo_url' => $this->logo_url,
            'docs_url' => $this->docs_url,
            'support_email' => $this->support_email,
            'priority' => $this->priority,
            'config_schema' => $this->config_schema,
            'methods' => $this->whenLoaded('methods', function () {
                return ProviderMethodResource::collection($this->methods);
            }),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
