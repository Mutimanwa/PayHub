<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Merchant\Models\CompanyUser;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentEngineService;
use App\Domain\Provider\Models\Provider;
use App\Domain\Provider\Repositories\ProviderRepository;
use App\Domain\Refund\Models\Refund;
use App\Domain\Reporting\Models\DailySummary;
use App\Domain\Reporting\Models\ReportCache;
use App\Domain\Reporting\Services\ReportingService;
use App\Shared\Enums\ReportType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

class SchemaIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_domain_model_maps_to_an_existing_database_table(): void
    {
        $missing = [];

        foreach (Finder::create()->in(app_path('Domain'))->files()->name('*.php') as $file) {
            $relative = str_replace([app_path().'/', '/'], ['', '\\'], $file->getPathname());
            $class = 'App\\'.substr($relative, 0, -4);

            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }

            $model = new $class;
            if (! Schema::hasTable($model->getTable())) {
                $missing[$class] = $model->getTable();
            }
        }

        $this->assertSame([], $missing, 'Chaque modèle Eloquent doit pointer vers une migration existante.');
    }

    public function test_report_cache_persists_on_singular_table_without_timestamps(): void
    {
        $company = Company::factory()->create();

        $cache = ReportCache::create([
            'company_id' => $company->id,
            'report_type' => ReportType::PAYMENTS_SUMMARY->value,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'data' => ['total' => 42],
            'generated_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        $fresh = ReportCache::query()->forPeriod('2026-12-01', '2026-12-31')->firstOrFail();

        $this->assertSame('report_cache', $fresh->getTable());
        $this->assertSame($cache->id, $fresh->id);
        $this->assertSame(['total' => 42], $fresh->data);
        $this->assertTrue($fresh->isValid());
    }

    public function test_provider_repository_supporting_refund_does_not_collide_with_instance_method(): void
    {
        Provider::factory()->create(['supports_refund' => true, 'status' => 'active']);

        $providers = app(ProviderRepository::class)->getProvidersSupportingRefund();

        $this->assertInstanceOf(Collection::class, $providers);
        $this->assertCount(1, $providers);
    }

    public function test_payment_engine_exposes_company_stats_without_leaking_private_repository(): void
    {
        $company = Company::factory()->create();
        Payment::factory()->count(2)->create([
            'company_id' => $company->id,
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $stats = app(PaymentEngineService::class)->getStatsForCompany($company->id);

        $this->assertIsArray($stats);
    }

    public function test_company_user_priority_is_false_when_role_is_unknown(): void
    {
        $company = Company::factory()->create();
        $customRole = Role::factory()->create(['name' => 'custom_non_enum_role']);

        $membership = CompanyUser::create([
            'company_id' => $company->id,
            'user_id' => User::factory()->create()->id,
            'role_id' => $customRole->id,
            'joined_at' => now(),
        ]);

        $this->assertFalse($membership->hasPriority(0));
    }

    public function test_date_scopes_include_the_entire_end_day_and_normalize_sql_dates(): void
    {
        $company = Company::factory()->create();
        $payment = Payment::factory()->create([
            'company_id' => $company->id,
            'status' => 'success',
            'paid_at' => now(),
        ]);

        $from = now()->subDays(4)->toDateString();
        $to = now()->toDateString();
        $evening = now()->startOfDay()->setTime(18, 45, 12);

        $refund = Refund::create([
            'uuid' => (string) Str::uuid(),
            'payment_id' => $payment->id,
            'amount' => 10,
            'reason' => 'Test fin de journée',
            'status' => 'pending',
            'reference' => 'ref_eod_test',
        ]);
        // created_at n'est pas mass-assignable sur Refund : on le fixe explicitement en fin de journée.
        $refund->forceFill(['created_at' => $evening])->save();

        DailySummary::create([
            'company_id' => $company->id,
            'date' => $to,
            'total_payments' => 1,
            'total_amount' => 100,
        ]);

        $this->assertSame(1, Refund::query()->betweenDates($from, $to)->count());
        $this->assertSame(1, DailySummary::query()->betweenDates($from, $to)->count());
    }

    public function test_provider_analytics_report_uses_portable_bindings_and_hits_cache_on_second_call(): void
    {
        $company = Company::factory()->create();
        $provider = Provider::query()->first()
            ?? Provider::factory()->create();

        Payment::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'status' => 'success',
            'amount' => 100,
            'fee' => 3,
            'created_at' => '2026-12-10 10:00:00',
        ]);
        Payment::factory()->create([
            'company_id' => $company->id,
            'provider_id' => $provider->id,
            'status' => 'failed',
            'amount' => 50,
            'fee' => 0,
            'created_at' => '2026-12-11 10:00:00',
        ]);

        $service = app(ReportingService::class);
        $first = $service->generateReport($company, ReportType::PROVIDER_ANALYTICS->value, '2026-12-01', '2026-12-31');
        $second = $service->generateReport($company, ReportType::PROVIDER_ANALYTICS->value, '2026-12-01', '2026-12-31');

        $this->assertEquals($first, $second);
        $this->assertSame(1, ReportCache::query()->count());
        $this->assertSame(2, $first['providers'][0]['total_payments']);
        $this->assertSame(1, $first['providers'][0]['successful']);
        $this->assertSame(1, $first['providers'][0]['failed']);
        $this->assertEquals(50.0, $first['providers'][0]['success_rate']);
    }
}
