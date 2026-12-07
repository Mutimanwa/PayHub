<?php

namespace Database\Seeders;

use App\Domain\Fraud\Models\FraudAlert;
use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Identity\Models\User;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\FraudRuleAction;
use App\Shared\Enums\FraudRuleConditionType;
use Illuminate\Database\Seeder;

class FraudSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('email', 'company@payhub.com')->first();
        if (! $company) {
            return;
        }

        // Règles de fraude
        $rules = [
            [
                'company_id' => $company->id,
                'name' => 'Montant élevé',
                'condition_type' => FraudRuleConditionType::AMOUNT_THRESHOLD->value,
                'condition_value' => ['threshold' => 100_000, 'currency' => 'EUR'],
                'action' => FraudRuleAction::FLAG->value,
                'priority' => 10,
                'is_active' => true,
            ],
            [
                'company_id' => $company->id,
                'name' => 'IP suspecte',
                'condition_type' => FraudRuleConditionType::IP_BLACKLIST->value,
                'condition_value' => ['values' => ['192.168.1.100', '10.0.0.50']],
                'action' => FraudRuleAction::BLOCK->value,
                'priority' => 20,
                'is_active' => true,
            ],
            [
                'company_id' => $company->id,
                'name' => 'Tentatives multiples',
                'condition_type' => FraudRuleConditionType::MULTIPLE_ATTEMPTS->value,
                'condition_value' => ['max_attempts' => 5],
                'action' => FraudRuleAction::FLAG->value,
                'priority' => 15,
                'is_active' => true,
            ],
            [
                'company_id' => $company->id,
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

        $paymentIds = Payment::where('company_id', $company->id)->pluck('id')->all();
        $ruleIds = FraudRule::where('company_id', $company->id)->pluck('id')->all();
        $reviewerIds = User::where('company_id', $company->id)->pluck('id')->all();

        if (! $paymentIds || ! $ruleIds) {
            return;
        }

        // Alertes de fraude
        for ($i = 1; $i <= 10; $i++) {
            FraudAlert::create([
                'payment_id' => $paymentIds[array_rand($paymentIds)],
                'rule_id' => $ruleIds[array_rand($ruleIds)],
                'score' => rand(30, 95) / 100,
                'status' => ['pending', 'reviewed', 'confirmed_fraud', 'false_positive'][array_rand([0, 1, 2, 3])],
                'reviewed_by' => $reviewerIds ? $reviewerIds[array_rand($reviewerIds)] : null,
                'reviewed_at' => rand(0, 1) ? now()->subHours(rand(1, 48)) : null,
                'created_at' => now()->subHours(rand(1, 72)),
            ]);
        }

        $this->command->info('Règles et alertes de fraude créées avec succès.');
    }
}
