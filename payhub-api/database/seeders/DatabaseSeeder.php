<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([

            /*
            |--------------------------------------------------------------------------
            | Identity & Security
            |--------------------------------------------------------------------------
            */

            // Rôles et permissions
            RolePermissionSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Merchant Core
            |--------------------------------------------------------------------------
            */

            // Entreprises
            CompanySeeder::class,

            // Utilisateurs liés aux entreprises
            UserSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Payment Providers
            |--------------------------------------------------------------------------
            */

            // Fournisseurs externes
            ProviderSeeder::class,

            // Moyens de paiement disponibles
            PaymentMethodSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Customer Management
            |--------------------------------------------------------------------------
            */

            CustomerSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Payment Engine
            |--------------------------------------------------------------------------
            */

            PaymentSeeder::class,

            RefundSeeder::class,

            PayoutSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Subscription System
            |--------------------------------------------------------------------------
            */

            SubscriptionSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Communication Layer
            |--------------------------------------------------------------------------
            */

            WebhookSeeder::class,

            NotificationSeeder::class,


            /*
            |--------------------------------------------------------------------------
            | Security & Monitoring
            |--------------------------------------------------------------------------
            */

            FraudSeeder::class,

            AuditSeeder::class,

        ]);
    }
}