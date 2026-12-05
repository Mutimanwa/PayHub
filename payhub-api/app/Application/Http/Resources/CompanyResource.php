<?php

/**
 * Resource pour l'entreprise
 */

namespace App\Application\Http\Resources;

use App\Domain\Merchant\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Company
 */
class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'country' => $this->country,
            'website' => $this->website,
            'logo' => $this->logo,
            'default_currency' => $this->default_currency,
            'timezone' => $this->timezone,
            'tax_number' => $this->tax_number,
            'address' => $this->address,
            'city' => $this->city,
            'postal_code' => $this->postal_code,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'can_process_payments' => $this->canProcessPayments(),
            'is_blocking' => $this->isBlocking(),
            'settings' => $this->whenLoaded('settings', function () {
                return [
                    'timezone' => $this->settings->timezone,
                    'currency' => $this->settings->currency,
                    'language' => $this->settings->language,
                    'webhook_url' => $this->settings->webhook_url,
                    'callback_url' => $this->settings->callback_url,
                    'theme' => $this->settings->theme,
                    'notifications_enabled' => $this->settings->notifications_enabled,
                ];
            }),
            'stats' => $this->whenLoaded('stats', fn () => $this->resource->getAttribute('stats')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
