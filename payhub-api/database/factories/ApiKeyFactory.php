<?php

namespace Database\Factories;

use App\Domain\Identity\Models\ApiKey;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\ApiKeyEnvironment;
use App\Shared\Enums\ApiKeyStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ApiKeyFactory extends Factory
{
    protected $model = ApiKey::class;

    /**
     * Secret en clair correspondant à secret_hash dans les tests (format réel sk_test_*).
     *
     * @extends Factory<ApiKey>
     */
    public const TEST_SECRET = 'sk_test_payhub-phpunit-fixture-only';

    public const TEST_LIVE_SECRET = 'sk_live_payhub-phpunit-fixture-only';

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Clé de test '.$this->faker->word(),
            'public_key' => 'pk_test_'.Str::random(32),
            'secret_hash' => Hash::make(self::TEST_SECRET),
            'secret_last_four' => substr(self::TEST_SECRET, -4),
            'environment' => ApiKeyEnvironment::SANDBOX->value,
            'status' => ApiKeyStatus::ACTIVE->value,
            'permissions' => ['*'],
            'rate_limit' => 100,
        ];
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['status' => ApiKeyStatus::REVOKED->value]);
    }

    public function production(): static
    {
        return $this->state(fn () => [
            'environment' => ApiKeyEnvironment::PRODUCTION->value,
            'public_key' => 'pk_live_'.Str::random(32),
            'secret_hash' => Hash::make(self::TEST_LIVE_SECRET),
            'secret_last_four' => substr(self::TEST_LIVE_SECRET, -4),
        ]);
    }
}
