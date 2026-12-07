<?php

/**
 * Resource pour les abonnements
 */

namespace App\Application\Http\Resources;

use App\Domain\Subscription\Models\Subscription;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Subscription
 */
class SubscriptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'plan_id' => $this->plan_id,
            'plan_name' => $this->plan_name,
            'amount' => (int) $this->amount,
            'currency' => $this->currency,
            'amount_formatted' => Money::ofMinor((int) $this->amount, (string) $this->currency)->format(),
            'interval' => $this->interval,
            'interval_label' => $this->interval_label,
            'interval_count' => $this->interval_count,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'is_active' => $this->isActive(),
            'can_renew' => $this->canRenew(),
            'is_in_trial' => $this->isInTrial(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'trial_ends_at' => $this->trial_ends_at?->toIso8601String(),
            'next_billing_date' => $this->getNextBillingDate()?->toIso8601String(),
            'current_period_end' => $this->getCurrentPeriodEnd()?->toIso8601String(),
            'metadata' => $this->metadata,
            'initial_payment' => $this->whenLoaded('initialPayment', function () {
                return [
                    'id' => $this->initialPayment->id,
                    'reference' => $this->initialPayment->reference,
                ];
            }),
            'invoices_count' => $this->whenCounted('invoices'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
