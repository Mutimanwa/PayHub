<?php

/**
 * Resource pour les transactions de portefeuille
 */

namespace App\Application\Http\Resources;

use App\Domain\Wallet\Models\WalletTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WalletTransaction
 */
class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'is_credit' => $this->isCredit(),
            'is_debit' => $this->isDebit(),
            'amount' => (float) $this->amount,
            'absolute_amount' => (float) $this->absolute_amount,
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,
            'description' => $this->description,
            'payment_id' => $this->payment_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
