<?php

namespace Database\Seeders;

use App\Domain\Provider\Models\CompanyProvider;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Models\ProviderMethod;
use App\Domain\Provider\Models\ProviderCredential;
use App\Shared\Enums\ProviderStatus;
use App\Shared\Enums\ProviderType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProviderSeeder extends Seeder
{
    public function run(): void
    {
        // =====================================================
        // 1. Fournisseurs
        // =====================================================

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
            ],
            [
                'name' => 'Bank Transfer',
                'slug' => 'bank-transfer',
                'type' => ProviderType::BANK->value,
                'supports_refund' => false,
                'supports_webhook' => false,
                'supports_recurring' => false,
                'priority' => 5,
                'status' => ProviderStatus::ACTIVE->value,
            ],
        ];

        foreach ($providers as $data) {
            $provider = Provider::firstOrCreate(
                ['slug' => $data['slug']],
                $data
            );

            // =====================================================
            // 2. Méthodes de paiement
            // =====================================================

            $methods = match($data['slug']) {
                'orange-money' => [
                    ['name' => 'Orange Money CI', 'code' => 'orange_ci'],
                    ['name' => 'Orange Money SN', 'code' => 'orange_sn'],
                    ['name' => 'Orange Money BF', 'code' => 'orange_bf'],
                ],
                'lumicash' => [
                    ['name' => 'Lumicash CI', 'code' => 'lumicash_ci'],
                    ['name' => 'Lumicash SN', 'code' => 'lumicash_sn'],
                ],
                'stripe' => [
                    ['name' => 'Carte Visa', 'code' => 'visa'],
                    ['name' => 'Carte Mastercard', 'code' => 'mastercard'],
                    ['name' => 'Carte American Express', 'code' => 'amex'],
                ],
                'paypal' => [
                    ['name' => 'PayPal Wallet', 'code' => 'paypal_wallet'],
                ],
                default => [],
            };

            foreach ($methods as $method) {
                ProviderMethod::firstOrCreate(
                    [
                        'provider_id' => $provider->id,
                        'code' => $method['code'],
                    ],
                    [
                        'provider_id' => $provider->id,
                        'name' => $method['name'],
                        'code' => $method['code'],
                    ]
                );
            }

            // =====================================================
            // 3. Configuration pour l'entreprise principale
            // =====================================================

            $companyProvider = CompanyProvider::firstOrCreate(
                [
                    'company_id' => 1,
                    'provider_id' => $provider->id,
                ],
                [
                    'company_id' => 1,
                    'provider_id' => $provider->id,
                    'mode' => 'sandbox',
                    'status' => 'active',
                    'priority' => $data['priority'],
                    'is_default' => $data['priority'] === 1,
                    'health_status' => 'healthy',
                ]
            );

            // Credentials pour le fournisseur
            ProviderCredential::firstOrCreate(
                ['company_provider_id' => $companyProvider->id],
                [
                    'company_provider_id' => $companyProvider->id,
                    'client_id' => 'test_client_id_' . Str::random(8),
                    'client_secret' => 'test_secret_' . Str::random(16),
                    'api_key' => 'test_api_key_' . Str::random(16),
                    'api_secret' => 'test_api_secret_' . Str::random(16),
                    'webhook_secret' => 'test_webhook_secret_' . Str::random(16),
                    'merchant_id' => 'test_merchant_' . Str::random(8),
                ]
            );
        }

        $this->command->info('Fournisseurs créés avec succès.');
    }
}