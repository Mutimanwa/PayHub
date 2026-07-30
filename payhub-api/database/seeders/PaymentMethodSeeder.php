<?php

namespace Database\Seeders;

use App\Domain\Payment\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $methods = [
            ['name' => 'Carte bancaire', 'code' => 'card', 'type' => 'card'],
            ['name' => 'Orange Money', 'code' => 'orange_money', 'type' => 'mobile_money'],
            ['name' => 'Lumicash', 'code' => 'lumicash', 'type' => 'mobile_money'],
            ['name' => 'PayPal', 'code' => 'paypal', 'type' => 'wallet'],
            ['name' => 'Virement bancaire', 'code' => 'bank_transfer', 'type' => 'bank'],
        ];

        foreach ($methods as $method) {
            PaymentMethod::firstOrCreate(
                ['code' => $method['code']],
                [
                    'company_id' => 1,
                    'name' => $method['name'],
                    'code' => $method['code'],
                    'type' => $method['type'],
                    'is_active' => true,
                ]
            );
        }

        $this->command->info('Méthodes de paiement créées avec succès.');
    }
}