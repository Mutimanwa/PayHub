<?php

namespace Tests\Unit;

use App\Domain\Developer\Models\DeveloperApp;
use App\Domain\Developer\Services\DeveloperService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Notification\Models\Notification;
use App\Domain\Notification\Services\NotificationService;
use App\Domain\Payment\Models\Payment;
use App\Domain\Reporting\Services\ReportingService;
use App\Domain\Webhook\Models\MerchantWebhookEndpoint;
use App\Domain\Webhook\Services\WebhookService;
use App\Shared\Enums\NotificationStatus;
use App\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ExtendedModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_developer_app(): void
    {
        $company = Company::factory()->create();

        $appModel = app(DeveloperService::class)->createApp($company, [
            'name' => 'Boutique Mobile',
            'callback_url' => 'https://shop.example.com/callback',
        ]);

        $this->assertInstanceOf(DeveloperApp::class, $appModel);
        $this->assertTrue($appModel->isActive());
        $this->assertSame($company->id, $appModel->company_id);
    }

    public function test_it_processes_an_incoming_provider_webhook(): void
    {
        $company = Company::factory()->create();
        $payment = Payment::factory()->create([
            'company_id' => $company->id,
            'status' => PaymentStatus::PENDING->value,
        ]);
        $providerId = $payment->provider_id;

        $webhook = app(WebhookService::class)->processProviderWebhook([
            'provider_id' => $providerId,
            'payment_id' => $payment->id,
            'event' => 'payment.succeeded',
            'payload' => ['transaction_id' => 'txn_psp_123'],
        ]);

        $this->assertSame('processed', $webhook->status);
        $this->assertSame(PaymentStatus::SUCCESS, $payment->fresh()->status);
        $this->assertSame('txn_psp_123', $payment->fresh()->provider_transaction_id);
    }

    public function test_it_dispatches_outgoing_merchant_webhook_to_each_matching_endpoint(): void
    {
        Http::fake(['https://webhook.example.test/*' => Http::response('ok', 200)]);

        $company = Company::factory()->create();
        MerchantWebhookEndpoint::create([
            'company_id' => $company->id,
            'url' => 'https://webhook.example.test/payments',
            'secret' => 'whsec_test_secret',
            'environment' => 'sandbox',
            'events' => ['payment.succeeded'],
            'is_active' => true,
        ]);

        app(WebhookService::class)->dispatchEvent($company, 'payment.succeeded', ['reference' => 'pay_test']);

        Http::assertSentCount(1);
        $this->assertDatabaseHas('merchant_webhook_deliveries', [
            'company_id' => $company->id,
            'event' => 'payment.succeeded',
            'status' => 'delivered',
        ]);
    }

    public function test_it_sends_an_email_notification(): void
    {
        Mail::fake();
        $company = Company::factory()->create();

        $notification = app(NotificationService::class)->send(
            $company,
            'payment.succeeded',
            'email',
            'client@example.com',
            ['amount' => 25, 'currency' => 'EUR', 'reference' => 'pay_123']
        );

        $this->assertInstanceOf(Notification::class, $notification);
        $this->assertSame(NotificationStatus::DELIVERED, $notification->status);
        $this->assertDatabaseHas('notifications', [
            'id' => $notification->id,
            'recipient' => 'client@example.com',
            'status' => NotificationStatus::DELIVERED->value,
        ]);
    }

    public function test_it_builds_a_reporting_dashboard_summary(): void
    {
        $company = Company::factory()->create();
        Payment::factory()->success()->create(['company_id' => $company->id, 'amount' => 100]);

        $summary = app(ReportingService::class)->getDashboardSummary($company);

        $this->assertArrayHasKey('today', $summary);
        $this->assertArrayHasKey('week', $summary);
        $this->assertArrayHasKey('month', $summary);
        $this->assertGreaterThanOrEqual(1, $summary['today']['payments']);
    }
}
