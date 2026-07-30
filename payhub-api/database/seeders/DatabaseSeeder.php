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
            // Rôles et permissions
            RolePermissionSeeder::class,
            
            // Utilisateurs
            UserSeeder::class,
            
            // Entreprises
            CompanySeeder::class,
            
            // Fournisseurs
            ProviderSeeder::class,
            
            // Méthodes de paiement
            PaymentMethodSeeder::class,
            
            // Clients
            CustomerSeeder::class,
            
            // Paiements
            PaymentSeeder::class,
            
            // Remboursements
            RefundSeeder::class,
            
            // Retraits
            PayoutSeeder::class,
            
            // Abonnements
            SubscriptionSeeder::class,
            
            // Webhooks
            WebhookSeeder::class,
            
            // Notifications
            NotificationSeeder::class,
            
            // Fraude
            FraudSeeder::class,
            
            // Audit
            AuditSeeder::class,
        ]);
    }
}