<?php

/**
 * Resource pour les clients
 */

namespace App\Application\Http\Resources;

use App\Domain\Customer\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'country' => $this->country,
            'city' => $this->city,
            'address' => $this->address,
            'postal_code' => $this->postal_code,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'can_pay' => $this->canPay(),
            'notes' => $this->notes,
            'stats' => $this->whenLoaded('stats', function () {
                return [
                    'total_payments' => $this->total_payments,
                    'total_spent' => $this->total_spent,
                    'total_spent_by_currency' => $this->total_spent_by_currency,
                    'last_payment' => $this->last_payment,
                ];
            }),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
