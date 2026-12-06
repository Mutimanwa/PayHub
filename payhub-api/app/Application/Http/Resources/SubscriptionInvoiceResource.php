<?php

/**
 * Resource pour les factures d'abonnement
 */

namespace App\Application\Http\Resources;

use App\Domain\Subscription\Models\SubscriptionInvoice;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SubscriptionInvoice
 */
class SubscriptionInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'amount' => (int) $this->amount,
            'currency' => $this->currency,
            'amount_formatted' => Money::ofMinor((int) $this->amount, (string) $this->currency)->format(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_paid' => $this->isPaid(),
            'can_be_paid' => $this->canBePaid(),
            'is_overdue' => $this->isOverdue(),
            'period_start' => $this->period_start?->toIso8601String(),
            'period_end' => $this->period_end?->toIso8601String(),
            'due_date' => $this->due_date?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'payment' => $this->whenLoaded('payment', function () {
                return [
                    'id' => $this->payment->id,
                    'reference' => $this->payment->reference,
                ];
            }),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
