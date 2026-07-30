<?php

namespace Database\Factories;

use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\CompanyStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CompanyFactory extends Factory
{
    protected $model = Company::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => $this->faker->company(),
            'email' => $this->faker->unique()->companyEmail(),
            'phone' => $this->faker->phoneNumber(),
            'country' => $this->faker->countryCode(),
            'website' => $this->faker->url(),
            'default_currency' => 'EUR',
            'timezone' => 'Europe/Paris',
            'status' => CompanyStatus::ACTIVE->value,
            'created_at' => now(),
            'updated_at' => now(),
        ];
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