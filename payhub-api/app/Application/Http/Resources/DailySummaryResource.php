<?php

/**
 * Resource pour les résumés journaliers
 */

namespace App\Application\Http\Resources;

use App\Domain\Reporting\Models\DailySummary;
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
            'total_amount' => (float) $this->total_amount,
            'total_fees' => (float) $this->total_fees,
            'total_refunds' => $this->total_refunds,
            'refund_amount' => (float) $this->refund_amount,
            'success_rate' => (float) $this->success_rate,
            'success_rate_formatted' => $this->success_rate_formatted,
            'cumulative_total' => (float) $this->cumulative_total,
        ];
    }
}
