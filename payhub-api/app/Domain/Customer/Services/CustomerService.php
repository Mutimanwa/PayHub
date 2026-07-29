<?php

namespace App\Domain\Customer\Services;

use App\Domain\Customer\Models\Customer;

class CustomerService
{
    public function createCustomer(array $data): Customer
    {
        return Customer::create($data);
    }

    public function listCustomers(int $companyId)
    {
        return Customer::query()->where('company_id', $companyId)->get();
    }
}
