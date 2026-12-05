<?php

namespace Database\Factories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\PaymentEnvironment;
use App\Shared\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        $amount = $this->faker->randomFloat(2, 5, 500);
        $fee = round($amount * 0.025 + 0.30, 2);

        return [
            'uuid' => (string) Str::uuid(),
            'company_id' => Company::factory(),
            'provider_id' => function (array $attributes) {
                if (is_numeric($attributes['company_id'] ?? null)) {
                    $providerId = CompanyProvider::where('company_id', $attributes['company_id'])
                        ->orderByDesc('is_default')
                        ->orderBy('priority')
                        ->value('provider_id');

                    if ($providerId) {
                        return $providerId;
                    }
                }

                return Provider::factory();
            },
            'reference' => 'pay_'.Str::upper(Str::random(10)).'_'.Str::random(6),
            'external_reference' => 'order_'.Str::random(10),
            'amount' => $amount,
            'fee' => $fee,
            'net_amount' => round($amount - $fee, 2),
            'currency' => 'EUR',
            'environment' => PaymentEnvironment::SANDBOX->value,
            'status' => PaymentStatus::CREATED->value,
            'customer_name' => $this->faker->name(),
            'customer_email' => $this->faker->safeEmail(),
            'customer_phone' => $this->faker->numerify('+25779######'),
            'expires_at' => now()->addMinutes(30),
        ];
    }

    public function success(): static
    {
        return $this->state(fn () => [
            'status' => PaymentStatus::SUCCESS->value,
            'paid_at' => now(),
            'provider_transaction_id' => 'txn_'.Str::random(16),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => ['status' => PaymentStatus::FAILED->value]);
    }
}
