<?php

namespace App\Domain\Merchant\Repositories;

use App\Domain\Merchant\Models\Company;

class CompanyRepository
{
    public function create(array $data): Company
    {
        return Company::create($data);
    }

    public function findById(int $id): ?Company
    {
        return Company::find($id);
    }

    public function paginate(int $perPage = 15)
    {
        return Company::query()->paginate($perPage);
    }
}
