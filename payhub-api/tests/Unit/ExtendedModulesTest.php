<?php

namespace Tests\Unit;

use App\Domain\Notification\Services\NotificationService;
use App\Domain\Reporting\Services\ReportingService;
use App\Domain\Webhook\Services\WebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExtendedModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_service_can_persist_a_webhook(): void
    {
        $service = new WebhookService();

        $webhook = $service->createWebhook([
            'company_id' => 1,
            'provider' => 'stripe',
            'event_type' => 'payment.succeeded',
            'payload' => ['id' => 'evt_123'],
            'status' => 'received',
        ]);

        $this->assertNotNull($webhook->id);
        $this->assertSame('stripe', $webhook->provider);
    }

    public function test_notification_service_can_persist_a_notification(): void
    {
        $service = new NotificationService();

        $notification = $service->createNotification([
            'company_id' => 1,
            'type' => 'payment_succeeded',
            'message' => 'Payment succeeded',
            'payload' => ['payment_id' => 42],
            'status' => 'pending',
        ]);

        $this->assertNotNull($notification->id);
        $this->assertSame('pending', $notification->status);
    }

    public function test_reporting_service_can_build_a_summary(): void
    {
        $service = new ReportingService();

        $summary = $service->buildSummary(1);

        $this->assertSame(1, $summary['company_id']);
        $this->assertArrayHasKey('payments_count', $summary);
    }
}
