<?php

namespace Database\Factories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\ProviderHealthStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompanyProvider>
 */
class CompanyProviderFactory extends Factory
{
    protected $model = CompanyProvider::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'provider_id' => Provider::factory(),
            'credentials' => [],
            'mode' => 'sandbox',
            'status' => 'active',
            'priority' => 1,
            'is_default' => false,
            'health_status' => ProviderHealthStatus::HEALTHY->value,
        ];
    }

    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => 'inactive']);
    }
}
