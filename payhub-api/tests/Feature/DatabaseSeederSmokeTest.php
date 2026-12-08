<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederSmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_full_database_seeding_succeeds_and_populates_core_tables(): void
    {
        $this->seed();

        foreach ([
            'roles', 'permissions', 'role_permissions', 'companies', 'users', 'company_users',
            'providers', 'company_providers', 'provider_credentials', 'payment_methods',
            'customers', 'payments', 'payment_items', 'refunds', 'payouts',
            'subscriptions', 'subscription_invoices', 'merchant_webhook_endpoints',
            'merchant_webhook_deliveries', 'provider_webhooks', 'notifications',
            'notification_templates', 'fraud_rules', 'fraud_alerts', 'audit_logs',
        ] as $table) {
            $this->assertTrue(
                DB::table($table)->count() > 0,
                "La table {$table} devrait être peuplée par DatabaseSeeder."
            );
        }

        // Le seeder est idempotent : une seconde exécution ne doit pas lever d'erreur d'unicité.
        $this->artisan('db:seed', ['--class' => 'RolePermissionSeeder'])->assertExitCode(0);
        $this->artisan('db:seed', ['--class' => 'ProviderSeeder'])->assertExitCode(0);
        $this->artisan('db:seed', ['--class' => 'PaymentMethodSeeder'])->assertExitCode(0);
    }

    public function test_all_api_v1_routes_can_be_listed_without_resolution_errors(): void
    {
        $this->artisan('route:list', ['--path' => 'api/v1', '--json' => true])
            ->assertExitCode(0);
    }
}
