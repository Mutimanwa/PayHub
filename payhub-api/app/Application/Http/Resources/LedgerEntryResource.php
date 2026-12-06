<?php

/**
 * Resource pour les écritures comptables en partie double
 */

namespace App\Application\Http\Resources;

use App\Domain\Ledger\Models\LedgerEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LedgerEntry
 */
class LedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'transaction_uuid' => $this->transaction_uuid,
            'type' => $this->type,
            'direction' => $this->isDebit() ? 'debit' : 'credit',
            'amount' => $this->minorAmount(),
            'debit_minor' => (int) $this->debit_minor,
            'credit_minor' => (int) $this->credit_minor,
            'currency' => $this->currency,
            'amount_formatted' => $this->amountMoney()->format(),
            'description' => $this->description,
            'reference' => $this->reference,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'status' => $this->status,
            'is_posted' => $this->isPosted(),
            'account' => $this->whenLoaded('account', function () {
                return [
                    'id' => $this->account->id,
                    'code' => $this->account->code,
                    'name' => $this->account->name,
                    'type' => $this->account->type,
                    'normal_balance' => $this->account->normal_balance,
                ];
            }),
            'wallet' => $this->whenLoaded('wallet', function () {
                return [
                    'id' => $this->wallet->id,
                    'currency' => $this->wallet->currency,
                ];
            }),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
