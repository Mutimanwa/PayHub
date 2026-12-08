<?php

namespace Database\Factories;

use App\Domain\Merchant\Models\Company;
use App\Domain\Wallet\Models\Wallet;
use App\Shared\Enums\WalletStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    protected $model = Wallet::class;

    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'currency' => 'EUR',
            'balance' => 0,
            'ledger_balance' => 0,
            'frozen_amount' => 0,
            'status' => WalletStatus::ACTIVE->value,
        ];
    }
}
