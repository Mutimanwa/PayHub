<?php

namespace Database\Factories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\CompanyStatus;
use App\Shared\Enums\ProviderHealthStatus;
use App\Shared\Enums\ProviderStatus;
use App\Shared\Enums\ProviderType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => $this->faker->company(),
            'email' => $this->faker->unique()->companyEmail(),
            'phone' => $this->faker->numerify('+25779######'),
            'country' => 'BI',
            'website' => $this->faker->url(),
            'default_currency' => 'EUR',
            'timezone' => 'Africa/Bujumbura',
            'status' => CompanyStatus::ACTIVE->value,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function configure(): static
    {
        // Par défaut en test, une entreprise dispose d'un PSP sandbox actif par défaut.
        return $this->afterCreating(function (Company $company) {
            if ($company->companyProviders()->exists()) {
                return;
            }

            $provider = Provider::firstOrCreate(
                ['slug' => 'sandbox-fake'],
                [
                    'name' => 'Sandbox Fake PSP',
                    'type' => ProviderType::MOBILE_MONEY->value,
                    'supports_refund' => true,
                    'supports_webhook' => true,
                    'supports_recurring' => false,
                    'priority' => 99,
                    'status' => ProviderStatus::ACTIVE->value,
                ]
            );

            CompanyProvider::create([
                'company_id' => $company->id,
                'provider_id' => $provider->id,
                'credentials' => [],
                'mode' => 'sandbox',
                'status' => 'active',
                'priority' => 1,
                'is_default' => true,
                'health_status' => ProviderHealthStatus::HEALTHY->value,
            ]);
        });
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CompanyStatus::PENDING->value,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CompanyStatus::SUSPENDED->value,
        ]);
    }
}
