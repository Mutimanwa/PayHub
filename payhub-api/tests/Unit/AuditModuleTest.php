<?php

namespace Tests\Unit;

use App\Domain\Audit\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_service_can_create_a_log(): void
    {
        $service = new AuditService();

        $log = $service->createLog([
            'company_id' => 1,
            'user_id' => 2,
            'action' => 'created_company',
            'target_type' => 'company',
            'target_id' => 1,
            'metadata' => ['source' => 'api'],
        ]);

        $this->assertNotNull($log->id);
        $this->assertSame('created_company', $log->action);
    }
}
