<?php

/**
 * Resource pour les résumés journaliers
 */

namespace App\Application\Http\Resources;

use App\Domain\Reporting\Models\DailySummary;
use App\Shared\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DailySummary
 */
class DailySummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->date->toDateString(),
            'total_payments' => $this->total_payments,
            'currency' => $this->currency,
            'total_amount' => (int) $this->total_amount,
            'total_fees' => (int) $this->total_fees,
            'total_refunds' => $this->total_refunds,
            'refund_amount' => (int) $this->refund_amount,
            'success_rate' => (float) $this->success_rate,
            'success_rate_formatted' => $this->success_rate_formatted,
            'cumulative_total' => $this->cumulative_total,
            'total_amount_formatted' => Money::ofMinor((int) $this->total_amount, (string) $this->currency)->format(),
            'total_fees_formatted' => Money::ofMinor((int) $this->total_fees, (string) $this->currency)->format(),
            'refund_amount_formatted' => Money::ofMinor((int) $this->refund_amount, (string) $this->currency)->format(),
            'cumulative_total_formatted' => Money::ofMinor($this->cumulative_total, (string) $this->currency)->format(),
        ];
    }
}
