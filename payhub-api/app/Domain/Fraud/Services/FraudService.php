<?php

namespace App\Domain\Fraud\Services;

use App\Domain\Fraud\Models\FraudCheck;

class FraudService
{
    public function createCheck(array $data): FraudCheck
    {
        return FraudCheck::create($data);
    }

    public function getChecks(int $companyId)
    {
        return FraudCheck::query()->where('company_id', $companyId)->get();
    }
}
