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
            'uuid' => $this->uuid,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'is_credit' => $this->isCredit(),
            'is_debit' => $this->isDebit(),
            'currency' => $this->currency,
            'amount' => (int) $this->amount,
            'absolute_amount' => $this->absolute_amount,
            'balance_before' => (int) $this->balance_before,
            'balance_after' => (int) $this->balance_after,
            'frozen_before' => $this->frozen_before !== null ? (int) $this->frozen_before : null,
            'frozen_after' => $this->frozen_after !== null ? (int) $this->frozen_after : null,
            'amount_formatted' => $this->amountMoney()->format(),
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'description' => $this->description,
            'payment_id' => $this->payment_id,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
