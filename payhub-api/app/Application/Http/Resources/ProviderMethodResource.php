<?php

/**
 * Resource pour les méthodes de fournisseur
 */

namespace App\Application\Http\Resources;

use App\Domain\Provider\Models\ProviderMethod;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProviderMethod
 */
class ProviderMethodResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'full_name' => $this->full_name,
        ];
    }
}
