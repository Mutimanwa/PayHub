<?php

namespace App\Domain\AdminDashboard\Services;

use App\Domain\Company\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\User\Models\User;

class AdminDashboardService
{
    public function getSummary(): array
    {
        return [
            'users_count' => User::query()->count(),
            'companies_count' => Company::query()->count(),
            'payments_count' => Payment::query()->count(),
            'generated_at' => now()->toIso8601String(),
        ];
    }
}
