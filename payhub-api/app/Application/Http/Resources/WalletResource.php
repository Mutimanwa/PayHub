<?php

/**
 * Resource pour le portefeuille
 */

namespace App\Application\Http\Resources;

use App\Domain\Wallet\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Wallet
 */
class WalletResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'currency' => $this->currency,
            'balance' => (float) $this->balance,
            'available_balance' => (float) $this->getAvailableBalance(),
            'frozen_amount' => (float) $this->frozen_amount,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_active' => $this->isActive(),
            'last_transaction_at' => $this->last_transaction_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
