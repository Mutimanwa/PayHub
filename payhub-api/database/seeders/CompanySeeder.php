<?php

namespace Database\Seeders;

use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanySetting;
use App\Shared\Enums\CompanyStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        // Entreprise principale
        $company = Company::firstOrCreate(
            ['email' => 'company@payhub.com'],
            [
                'uuid' => (string) Str::uuid(),
                'name' => 'PayHub Demo Company',
                'email' => 'company@payhub.com',
                'phone' => '+1234567890',
                'country' => 'FR',
                'website' => 'https://payhub.com',
                'default_currency' => 'EUR',
                'timezone' => 'Europe/Paris',
                'tax_number' => 'FR123456789',
                'address' => '123 Rue de Paris',
                'city' => 'Paris',
                'postal_code' => '75001',
                'status' => CompanyStatus::ACTIVE->value,
            ]
        );

        // Paramètres de l'entreprise
        CompanySetting::firstOrCreate(
            ['company_id' => $company->id],
            [
                'company_id' => $company->id,
                'timezone' => 'Europe/Paris',
                'currency' => 'EUR',
                'language' => 'fr',
                'webhook_url' => 'https://webhook.payhub.com',
                'callback_url' => 'https://callback.payhub.com',
                'theme' => 'light',
                'notifications_enabled' => true,
            ]
        );

        // Entreprises supplémentaires pour test
        $companies = [
            ['name' => 'Tech Store', 'email' => 'tech@store.com', 'country' => 'FR'],
            ['name' => 'E-Shop Online', 'email' => 'shop@online.com', 'country' => 'BE'],
            ['name' => 'Digital Services', 'email' => 'digital@services.com', 'country' => 'CH'],
            ['name' => 'Mobile Solutions', 'email' => 'mobile@solutions.com', 'country' => 'FR'],
            ['name' => 'Cloud Payments', 'email' => 'cloud@payments.com', 'country' => 'LU'],
        ];

        foreach ($companies as $index => $data) {
            $company = Company::firstOrCreate(
                ['email' => $data['email']],
                [
                    'uuid' => (string) Str::uuid(),
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => "+123456789" . ($index + 1),
                    'country' => $data['country'],
                    'website' => "https://" . Str::slug($data['name']) . ".com",
                    'default_currency' => 'EUR',
                    'timezone' => 'Europe/Paris',
                    'status' => CompanyStatus::ACTIVE->value,
                ]
            );

            CompanySetting::firstOrCreate(
                ['company_id' => $company->id],
                [
                    'company_id' => $company->id,
                    'timezone' => 'Europe/Paris',
                    'currency' => 'EUR',
                    'language' => 'fr',
                    'notifications_enabled' => true,
                ]
            );
        }

        $this->command->info('Entreprises créées avec succès.');
    }
}