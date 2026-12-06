<?php

namespace Database\Seeders;

use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Domain\Provider\Models\Provider;
use App\Domain\Webhook\Models\MerchantWebhookDelivery;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Models\ProviderWebhook;
use App\Shared\Enums\WebhookStatus;
use Illuminate\Database\Seeder;

class WebhookSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();
        if (! $company) {
            return;
        }
        $paymentIds = Payment::where('company_id', $company->id)->pluck('id')->all();
        $providerIds = Provider::pluck('id')->all();

        // Endpoints webhook
        $endpoint = MerchantWebhookEndpoint::firstOrCreate(
            ['company_id' => $company->id, 'url' => 'https://webhook.site/test'],
            [
                'company_id' => $company->id,
                'url' => 'https://webhook.site/test',
                'secret' => 'webhook_secret_'.md5('test'),
                'environment' => 'sandbox',
                'events' => ['payment.succeeded', 'payment.failed', 'refund.succeeded'],
                'is_active' => true,
            ]
        );

        // Webhooks fournisseurs
        for ($i = 1; $i <= 20; $i++) {
            ProviderWebhook::create([
                'provider_id' => $providerIds ? $providerIds[array_rand($providerIds)] : null,
                'payment_id' => $paymentIds ? $paymentIds[array_rand($paymentIds)] : null,
                'event' => ['payment.succeeded', 'payment.failed', 'payment.refunded'][array_rand([0, 1, 2])],
                'payload' => [
                    'id' => 'evt_'.md5((string) $i),
                    'type' => 'payment.succeeded',
                    'data' => ['amount' => random_int(1_000, 50_000), 'currency' => 'EUR'],
                    'timestamp' => now()->toIso8601String(),
                ],
                'status' => ['received', 'processed', 'failed'][array_rand([0, 1, 2])],
                'received_at' => now()->subMinutes(rand(1, 60)),
                'created_at' => now()->subMinutes(rand(1, 60)),
            ]);
        }

        // Webhooks marchands
        for ($i = 1; $i <= 20; $i++) {
            MerchantWebhookDelivery::create([
                'company_id' => $company->id,
                'endpoint_id' => $endpoint->id,
                'payment_id' => $paymentIds ? $paymentIds[array_rand($paymentIds)] : null,
                'event' => ['payment.succeeded', 'payment.failed', 'refund.succeeded'][array_rand([0, 1, 2])],
                'payload' => ['id' => 'pay_'.md5((string) $i), 'status' => 'success'],
                'response_code' => [200, 200, 200, 404, 500][array_rand([0, 1, 2, 3, 4])],
                'response_body' => 'OK',
                'attempts' => rand(1, 3),
                'status' => WebhookStatus::DELIVERED->value,
                'delivered_at' => now()->subMinutes(rand(1, 30)),
                'created_at' => now()->subMinutes(rand(1, 30)),
            ]);
        }

        $this->command->info('Webhooks créés avec succès.');
    }
}
