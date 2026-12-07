<?php

namespace Database\Seeders;

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Shared\Enums\AuditAction;
use App\Shared\Enums\AuditResourceType;
use Illuminate\Database\Seeder;

class AuditSeeder extends Seeder
{
    public function run(): void
    {
        $actions = [
            AuditAction::LOGIN->value,
            AuditAction::LOGOUT->value,
            AuditAction::PAYMENT_CREATED->value,
            AuditAction::PAYMENT_CONFIRMED->value,
            AuditAction::PAYMENT_FAILED->value,
            AuditAction::API_KEY_CREATED->value,
            AuditAction::API_KEY_REVOKED->value,
            AuditAction::USER_CREATED->value,
            AuditAction::USER_UPDATED->value,
            AuditAction::COMPANY_CREATED->value,
            AuditAction::COMPANY_UPDATED->value,
        ];

        $resourceTypes = [
            AuditResourceType::USER->value,
            AuditResourceType::COMPANY->value,
            AuditResourceType::API_KEY->value,
            AuditResourceType::PAYMENT->value,
            AuditResourceType::REFUND->value,
            AuditResourceType::PROVIDER->value,
        ];

        $companyIds = Company::pluck('id')->all();
        $userIds = User::pluck('id')->all();

        for ($i = 1; $i <= 50; $i++) {
            AuditLog::create([
                'company_id' => $companyIds ? $companyIds[array_rand($companyIds)] : null,
                'user_id' => $userIds ? $userIds[array_rand($userIds)] : null,
                'action' => $actions[array_rand($actions)],
                'resource_type' => $resourceTypes[array_rand($resourceTypes)],
                'resource_id' => rand(1, 50),
                'ip_address' => '192.168.1.'.rand(1, 255),
                'user_agent' => 'Seeder Agent '.rand(1, 10),
                'payload' => ['key' => 'value', 'timestamp' => now()->toIso8601String()],
                'created_at' => now()->subHours(rand(1, 168)),
            ]);
        }

        $this->command->info('Journaux d\'audit créés avec succès.');
    }
}
