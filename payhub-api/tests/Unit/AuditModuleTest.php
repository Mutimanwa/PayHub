<?php

namespace Tests\Unit;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Services\AuditService;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AuditModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_audit_log_through_audit_service(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $company->id]);

        $service = app(AuditService::class);
        $log = $service->log(
            AuditAction::USER_UPDATED->value,
            AuditResourceType::USER->value,
            $user->id,
            $company->id,
            $user->id,
            ['field' => 'first_name']
        );

        $this->assertInstanceOf(AuditLog::class, $log);
        $this->assertSame(AuditAction::USER_UPDATED, $log->action);
        $this->assertSame(AuditResourceType::USER, $log->resource_type);
        $this->assertSame(['field' => 'first_name'], $log->payload);
        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'company_id' => $company->id,
            'user_id' => $user->id,
            'resource_type' => 'user',
        ]);
    }

    public function test_it_logs_login_with_request_context(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['company_id' => $company->id]);

        $request = Request::create('/api/v1/auth/login', 'POST', server: [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);

        $log = app(AuditService::class)->logLogin($user, $request);

        $this->assertSame(AuditAction::LOGIN, $log->action);
        $this->assertSame($company->id, $log->company_id);
        $this->assertSame('127.0.0.1', $log->ip_address);
    }
}
