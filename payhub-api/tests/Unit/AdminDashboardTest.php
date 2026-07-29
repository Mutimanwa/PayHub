<?php

namespace Tests\Unit;

use App\Domain\AdminDashboard\Services\AdminDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_summary_is_built(): void
    {
        $service = new AdminDashboardService();

        $summary = $service->getSummary();

        $this->assertArrayHasKey('users_count', $summary);
        $this->assertArrayHasKey('companies_count', $summary);
        $this->assertArrayHasKey('payments_count', $summary);
    }
}
