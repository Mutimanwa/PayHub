<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * - Données de référence : toujours exécutées (idempotentes).
     * - Données de démonstration : uniquement en local/testing ou si PAYHUB_SEED_DEMO=true.
     */
    public function run(): void
    {
        // 1. Référentiels obligatoires (sûrs en production)
        $this->call([
            RolePermissionSeeder::class,
            SuperAdminSeeder::class,
            ProviderSeeder::class,
            PaymentMethodSeeder::class,
        ]);

        // 2. Jeu de démonstration (jamais par défaut en production)
        if (app()->environment(['local', 'testing']) || (bool) config('payhub.seeders.seed_demo', false)) {
            $this->call([
                CompanySeeder::class,
                UserSeeder::class,
                DemoCompanyProviderSeeder::class,
                CustomerSeeder::class,
                PaymentSeeder::class,
                RefundSeeder::class,
                PayoutSeeder::class,
                SubscriptionSeeder::class,
                WebhookSeeder::class,
                NotificationSeeder::class,
                FraudSeeder::class,
                AuditSeeder::class,
            ]);
        }
    }
}
