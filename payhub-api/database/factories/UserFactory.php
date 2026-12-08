<?php

namespace Database\Factories;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Shared\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'first_name' => $this->faker->firstName(),
            'last_name' => $this->faker->lastName(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->numerify('+25779######'),
            'password' => Hash::make('password123'),
            'status' => UserStatus::ACTIVE->value,
            'role_id' => fn () => Role::query()->where('name', 'manager')->value('id')
                ?? Role::factory()->merchant()->create()->id,
            'company_id' => Company::factory(),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if ($user->company_id && $user->role_id) {
                CompanyUser::firstOrCreate(
                    ['company_id' => $user->company_id, 'user_id' => $user->id],
                    ['role_id' => $user->role_id, 'joined_at' => now()]
                );
            }
        });
    }

    public function superAdmin(): static
    {
        return $this->state(function () {
            $role = Role::firstOrCreate(['name' => 'super_admin'], ['description' => 'Super administrateur']);

            return [
                'role_id' => $role->id,
                'company_id' => null,
            ];
        });
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::INACTIVE->value,
        ]);
    }

    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::BLOCKED->value,
        ]);
    }
}
