<?php

namespace Database\Factories;

use App\Domain\Customer\Models\Customer;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\CustomerStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->numerify('+25779######'),
            'country' => 'BI',
            'city' => 'Bujumbura',
            'status' => CustomerStatus::ACTIVE->value,
        ];
    }
}
