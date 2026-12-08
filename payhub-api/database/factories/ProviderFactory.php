<?php

namespace Database\Factories;

use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\ProviderStatus;
use App\Shared\Enums\ProviderType;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Provider>
 */
class ProviderFactory extends Factory
{
    protected $model = Provider::class;

    public function definition(): array
    {
        $name = 'PSP '.$this->faker->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'type' => ProviderType::MOBILE_MONEY->value,
            'supports_refund' => true,
            'supports_webhook' => true,
            'supports_recurring' => false,
            'priority' => 10,
            'status' => ProviderStatus::ACTIVE->value,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => ProviderStatus::INACTIVE->value]);
    }
}
