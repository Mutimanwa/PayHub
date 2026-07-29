<?php

namespace App\Domain\Reporting\Services;

use App\Domain\Payment\Models\Payment;

class ReportingService
{
    public function buildSummary(int $companyId): array
    {
        $paymentsCount = Payment::query()->where('company_id', $companyId)->count();

        return [
            'company_id' => $companyId,
            'payments_count' => $paymentsCount,
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
