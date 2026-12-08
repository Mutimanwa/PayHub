<?php

/**
 * Resource pour les paramètres d'entreprise
 */

namespace App\Application\Http\Resources;

use App\Domain\Merchant\Models\CompanySetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CompanySetting
 */
class CompanySettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'language' => $this->language,
            'webhook_url' => $this->webhook_url,
            'callback_url' => $this->callback_url,
            'default_provider' => $this->whenLoaded('defaultProvider', function () {
                return [
                    'id' => $this->defaultProvider->id,
                    'name' => $this->defaultProvider->name,
                ];
            }),
            'theme' => $this->theme,
            'notifications_enabled' => $this->notifications_enabled,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
