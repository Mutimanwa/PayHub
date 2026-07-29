<?php

namespace App\Domain\Merchant\Services;

use App\Domain\Merchant\Models\Company;
use Illuminate\Support\Str;

class CompanyService
{
    public function createCompany(array $data): Company
    {
        $data['uuid'] = (string) Str::uuid();

        return Company::create($data);
    }

    public function updateCompany(Company $company, array $data): Company
    {
        $company->fill($data);
        $company->save();

        return $company;
    }

    public function getCompany(int $id): Company
    {
        return Company::findOrFail($id);
    }
}
