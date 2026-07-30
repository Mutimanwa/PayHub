<?php

namespace Database\Seeders;

use App\Domain\Fraud\Models\FraudAlert;
use App\Domain\Fraud\Models\FraudRule;
use App\Shared\Enums\FraudRuleAction;
use App\Shared\Enums\FraudRuleConditionType;
use Illuminate\Database\Seeder;

class FraudSeeder extends Seeder
{
    public function run(): void
    {
        // Règles de fraude
        $rules = [
            [
                'company_id' => 1,
                'name' => 'Montant élevé',
                'condition_type' => FraudRuleConditionType::AMOUNT_THRESHOLD->value,
                'condition_value' => ['threshold' => 1000],
                'action' => FraudRuleAction::FLAG->value,
                'priority' => 10,
                'is_active' => true,
            ],
            [
                'company_id' => 1,
                'name' => 'IP suspecte',
                'condition_type' => FraudRuleConditionType::IP_BLACKLIST->value,
                'condition_value' => ['values' => ['192.168.1.100', '10.0.0.50']],
                'action' => FraudRuleAction::BLOCK->value,
                'priority' => 20,
                'is_active' => true,
            ],
            [
                'company_id' => 1,
                'name' => 'Tentatives multiples',
                'condition_type' => FraudRuleConditionType::MULTIPLE_ATTEMPTS->value,
                'condition_value' => ['max_attempts' => 5],
                'action' => FraudRuleAction::FLAG->value,
                'priority' => 15,
                'is_active' => true,
            ],
            [
                'company_id' => 1,
                'name' => 'Anomalie géographique',
                'condition_type' => FraudRuleConditionType::GEOGRAPHIC_ANOMALY->value,
                'condition_value' => ['allowed_countries' => ['FR', 'BE', 'CH']],
                'action' => FraudRuleAction::FLAG->value,
                'priority' => 5,
                'is_active' => true,
            ],
        ];

        foreach ($rules as $rule) {
            FraudRule::firstOrCreate(
                [
                    'company_id' => $rule['company_id'],
                    'name' => $rule['name'],
                ],
                $rule
            );
        }

        // Alertes de fraude
        for ($i = 1; $i <= 10; $i++) {
            FraudAlert::create([
                'payment_id' => rand(1, 50),
                'rule_id' => rand(1, 4),
                'score' => rand(30, 95) / 100,
                'status' => ['pending', 'reviewed', 'confirmed_fraud', 'false_positive'][array_rand([0, 1, 2, 3])],
                'reviewed_by' => rand(1, 5),
                'reviewed_at' => rand(0, 1) ? now()->subHours(rand(1, 48)) : null,
                'created_at' => now()->subHours(rand(1, 72)),
            ]);
        }

        $this->command->info('Règles et alertes de fraude créées avec succès.');
    }
}