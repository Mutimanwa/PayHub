<?php

namespace App\Domain\Provider\Services;

use App\Domain\Provider\Models\CompanyProvider;

class CompanyProviderService
{
    public function attachProvider(int $companyId, int $providerId, array $data = []): CompanyProvider
    {
        return CompanyProvider::create(array_merge($data, [
            'company_id' => $companyId,
            'provider_id' => $providerId,
        ]));
    }

    public function listForCompany(int $companyId)
    {
        return CompanyProvider::query()->where('company_id', $companyId)->get();
    }
}
