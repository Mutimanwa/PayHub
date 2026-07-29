<?php

namespace Tests\Unit;

use App\Domain\Developer\Services\DeveloperAppService;
use App\Domain\Fraud\Services\FraudService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvancedModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_fraud_service_can_create_a_check(): void
    {
        $service = new FraudService();

        $check = $service->createCheck([
            'company_id' => 1,
            'payment_id' => 2,
            'risk_score' => 0.87,
            'status' => 'review',
            'reason' => 'High velocity',
        ]);

        $this->assertNotNull($check->id);
        $this->assertSame('review', $check->status);
    }

    public function test_developer_app_service_can_create_an_app(): void
    {
        $service = new DeveloperAppService();

        $app = $service->createApp([
            'company_id' => 1,
            'name' => 'Sandbox app',
            'callback_url' => 'https://example.com/callback',
            'status' => 'active',
        ]);

        $this->assertNotNull($app->id);
        $this->assertSame('Sandbox app', $app->name);
    }
}
