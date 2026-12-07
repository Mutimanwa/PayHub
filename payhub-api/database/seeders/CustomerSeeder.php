<?php

namespace Database\Seeders;

use App\Domain\Customer\Models\Customer;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\CustomerStatus;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();

        if (! $company) {
            return;
        }

        for ($i = 1; $i <= 20; $i++) {
            Customer::firstOrCreate(
                ['company_id' => $company->id, 'email' => "client{$i}@example.com"],
                [
                    'first_name' => 'Client',
                    'last_name' => (string) $i,
                    'phone' => '+2577900'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'country' => 'BI',
                    'city' => 'Bujumbura',
                    'status' => CustomerStatus::ACTIVE->value,
                    'metadata' => ['source' => 'seeder'],
                ]
            );
        }

        $this->command?->info('Clients de démonstration créés.');
    }
}
