<?php

namespace Database\Seeders;

use App\Domain\Payout\Models\Payout;
use App\Shared\Enums\PayoutStatus;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PayoutSeeder extends Seeder
{
    public function run(): void
    {
        $methods = ['bank', 'mobile_money'];

        $statuses = [
            PayoutStatus::COMPLETED->value,
            PayoutStatus::COMPLETED->value,
            PayoutStatus::PENDING->value,
            PayoutStatus::PROCESSING->value,
            PayoutStatus::FAILED->value,
        ];

        for ($i = 1; $i <= 20; $i++) {
            $method = $methods[array_rand($methods)];
            $amount = rand(50, 1000) + (rand(0, 99) / 100);

            $destination = $method === 'bank' ? [
                'bank_name' => 'Banque Test ' . $i,
                'account_number' => 'FR' . rand(100000000000, 999999999999),
                'account_holder' => 'Titulaire ' . $i,
                'iban' => 'FR' . rand(100000000000, 999999999999),
                'bic_swift' => 'BNPAFRPP' . str_pad(rand(1, 99), 2, '0', STR_PAD_LEFT),
            ] : [
                'phone_number' => '+123456789' . $i,
                'provider' => 'Orange Money',
            ];

            Payout::create([
                'uuid' => (string) Str::uuid(),
                'company_id' => 1,
                'amount' => $amount,
                'currency' => 'EUR',
                'payout_method' => $method,
                'destination_details' => $destination,
                'status' => $statuses[array_rand($statuses)],
                'reference' => 'payout_' . Str::upper(Str::random(8)) . '_' . time(),
                'processed_at' => in_array($status, [PayoutStatus::COMPLETED->value, PayoutStatus::FAILED->value]) 
                    ? now()->subDays(rand(1, 15)) 
                    : null,
                'created_at' => now()->subDays(rand(1, 30)),
            ]);
        }

        $this->command->info('Retraits créés avec succès.');
    }
}