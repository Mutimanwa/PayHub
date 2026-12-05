<?php

namespace Tests\Unit;

use App\Domain\AdminDashboard\Services\AdminDashboardService;
use App\Domain\Fee\Calculators\FeeCalculator;
use App\Domain\Fee\Models\FeeRule;
use App\Domain\Fraud\Models\FraudRule;
use App\Domain\Fraud\Services\FraudDetectionService;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\FeeType;
use App\Shared\Enums\FraudRuleAction;
use App\Shared\Enums\FraudRuleConditionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvancedModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_summary_contains_platform_metrics(): void
    {
        Company::factory()->count(2)->create();

        $summary = app(AdminDashboardService::class)->getSummary();

        $this->assertSame(2, $summary['companies_count']);
        $this->assertArrayHasKey('metrics', $summary);
        $this->assertArrayHasKey('system_status', $summary);
    }

    public function test_fraud_detection_flags_payment_above_threshold(): void
    {
        $company = Company::factory()->create();
        FraudRule::create([
            'company_id' => $company->id,
            'name' => 'Montant élevé',
            'condition_type' => FraudRuleConditionType::AMOUNT_THRESHOLD->value,
            'condition_value' => ['threshold' => 1000],
            'action' => FraudRuleAction::FLAG->value,
            'priority' => 10,
            'is_active' => true,
        ]);

        $payment = Payment::factory()->create(['company_id' => $company->id, 'amount' => 2500]);

        $result = app(FraudDetectionService::class)->evaluatePayment($payment, ['ip' => '127.0.0.1']);

        $this->assertTrue($result['detected']);
        $this->assertCount(1, $result['alerts']);
        $this->assertDatabaseHas('fraud_alerts', ['payment_id' => $payment->id]);
    }

    public function test_fee_calculator_applies_company_rule(): void
    {
        $company = Company::factory()->create();
        FeeRule::create([
            'company_id' => $company->id,
            'provider_id' => null,
            'fee_type' => FeeType::TRANSACTION->value,
            'percentage' => 2.00,
            'fixed_amount' => 0.50,
            'is_active' => true,
        ]);

        $fee = app(FeeCalculator::class)->calculateTransactionFee(100.0, $company);

        $this->assertSame(2.50, (float) $fee['total']);
        $this->assertSame(97.50, (float) $fee['net_amount']);
    }
}
