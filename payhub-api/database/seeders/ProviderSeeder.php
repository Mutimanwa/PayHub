<?php

namespace Database\Seeders;

use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Models\ProviderMethod;
use App\Shared\Enums\ProviderStatus;
use App\Shared\Enums\ProviderType;
use Illuminate\Database\Seeder;

class ProviderSeeder extends Seeder
{
    /**
     * Catalogue global des PSP (aucune donnée d'entreprise ni credential factice).
     */
    public function run(): void
    {
        $providers = [
            [
                'name' => 'Orange Money',
                'slug' => 'orange-money',
                'type' => ProviderType::MOBILE_MONEY->value,
                'supports_refund' => true,
                'supports_webhook' => true,
                'supports_recurring' => false,
                'priority' => 1,
                'status' => ProviderStatus::ACTIVE->value,
                'methods' => [
                    ['name' => 'Orange Money', 'code' => 'orange_money'],
                ],
            ],
            [
                'name' => 'Lumicash',
                'slug' => 'lumicash',
                'type' => ProviderType::MOBILE_MONEY->value,
                'supports_refund' => true,
                'supports_webhook' => true,
                'supports_recurring' => false,
                'priority' => 2,
                'status' => ProviderStatus::ACTIVE->value,
                'methods' => [
                    ['name' => 'Lumicash BI', 'code' => 'lumicash_bi'],
                ],
            ],
            [
                'name' => 'Stripe',
                'slug' => 'stripe',
                'type' => ProviderType::CARD->value,
                'supports_refund' => true,
                'supports_webhook' => true,
                'supports_recurring' => true,
                'priority' => 3,
                'status' => ProviderStatus::ACTIVE->value,
                'methods' => [
                    ['name' => 'Carte Visa', 'code' => 'visa'],
                    ['name' => 'Carte Mastercard', 'code' => 'mastercard'],
                    ['name' => 'Carte American Express', 'code' => 'amex'],
                ],
            ],
            [
                'name' => 'PayPal',
                'slug' => 'paypal',
                'type' => ProviderType::WALLET->value,
                'supports_refund' => true,
                'supports_webhook' => true,
                'supports_recurring' => true,
                'priority' => 4,
                'status' => ProviderStatus::ACTIVE->value,
                'methods' => [
                    ['name' => 'PayPal Wallet', 'code' => 'paypal_wallet'],
                ],
            ],
            [
                'name' => 'Virement bancaire',
                'slug' => 'bank-transfer',
                'type' => ProviderType::BANK->value,
                'supports_refund' => false,
                'supports_webhook' => false,
                'supports_recurring' => false,
                'priority' => 5,
                'status' => ProviderStatus::ACTIVE->value,
                'methods' => [],
            ],
            [
                'name' => 'PayHub Fake PSP (sandbox E2E)',
                'slug' => 'fake',
                'type' => ProviderType::MOBILE_MONEY->value,
                'supports_refund' => true,
                'supports_webhook' => true,
                'supports_recurring' => false,
                'priority' => 100,
                'status' => app()->environment(['local', 'testing']) || config('payhub.providers.fake.allow_in_production') === true
                    ? ProviderStatus::ACTIVE->value
                    : ProviderStatus::INACTIVE->value,
                'methods' => [
                    ['name' => 'Simulation Checkout / USSD', 'code' => 'fake_checkout'],
                ],
            ],
            [
                'name' => 'Sandbox Fake PSP',
                'slug' => 'sandbox-fake',
                'type' => ProviderType::MOBILE_MONEY->value,
                'supports_refund' => true,
                'supports_webhook' => true,
                'supports_recurring' => false,
                'priority' => 99,
                'status' => app()->environment(['local', 'testing'])
                    ? ProviderStatus::ACTIVE->value
                    : ProviderStatus::INACTIVE->value,
                'methods' => [
                    ['name' => 'Simulation Mobile Money', 'code' => 'fake_mobile_money'],
                ],
            ],
        ];

        foreach ($providers as $data) {
            $methods = $data['methods'];
            unset($data['methods']);

            $provider = Provider::updateOrCreate(['slug' => $data['slug']], $data);

            foreach ($methods as $method) {
                ProviderMethod::firstOrCreate(
                    ['provider_id' => $provider->id, 'code' => $method['code']],
                    ['name' => $method['name']]
                );
            }
        }

        $this->command?->info('Catalogue des fournisseurs synchronisé.');
    }
}
