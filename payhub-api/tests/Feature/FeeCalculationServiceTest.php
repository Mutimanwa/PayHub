<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Fee\Models\FeeRule;
use App\Domain\Merchant\Models\Company;
use App\Domain\Payment\Services\FeeCalculationService;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\FeeType;
use App\Shared\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeCalculationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_bif_default_fee_uses_zero_decimals_and_no_fixed_cent_fee(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);

        $breakdown = app(FeeCalculationService::class)->calculateFee(10_000, $company, null, 'BIF');

        // 2,5 % de 10 000 BIF = 250 BIF, fixe BIF = 0 → net 9 750 BIF.
        $this->assertSame(250, $breakdown['percentage_fee']);
        $this->assertSame(0, $breakdown['fixed_fee']);
        $this->assertSame(250, $breakdown['total']);
        $this->assertSame(9_750, $breakdown['net_amount']);
        $this->assertSame('BIF', $breakdown['currency']);
        $this->assertSame($breakdown['total'] + $breakdown['net_amount'], 10_000);
    }

    public function test_bif_fractional_percentage_rounds_half_up_to_whole_franc(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);

        // 2,5 % de 99 BIF = 2,475 → 2 BIF ; 2,5 % de 100 BIF = 2,500 → 3 BIF (demi-supérieur).
        $this->assertSame(2, app(FeeCalculationService::class)->calculateFee(99, $company, null, 'BIF')['total']);
        $this->assertSame(3, app(FeeCalculationService::class)->calculateFee(100, $company, null, 'BIF')['total']);
        $this->assertSame(1, app(FeeCalculationService::class)->calculateFee(20, $company, null, 'BIF')['total']); // 0,5 → 1
        $this->assertSame(0, app(FeeCalculationService::class)->calculateFee(19, $company, null, 'BIF')['total']); // 0,475 → 0
    }

    public function test_usd_default_fee_handles_two_decimals_and_half_cent_edge_cases(): void
    {
        $company = Company::factory()->create(['default_currency' => 'USD']);

        // 100,00 USD : 250¢ (2,5 %) + 30¢ fixe = 280¢ → net 9 720¢.
        $standard = app(FeeCalculationService::class)->calculateFee(10_000, $company, null, 'USD');
        $this->assertSame(250, $standard['percentage_fee']);
        $this->assertSame(30, $standard['fixed_fee']);
        $this->assertSame(280, $standard['total']);
        $this->assertSame(9_720, $standard['net_amount']);

        // 0,20 USD (20¢) sans part fixe : 2,5 % de 20¢ = 0,5¢ = 0,005 USD → arrondi à 1¢.
        $halfCent = FeeRule::computeBreakdown(Money::ofMinor(20, 'USD'), '2.5', 0, null, null, null);
        $this->assertSame(1, $halfCent['total']);
        $this->assertSame(19, $halfCent['net_amount']);

        // 0,19 USD (19¢) : 2,5 % de 19¢ = 0,475¢ → 0¢.
        $belowHalf = FeeRule::computeBreakdown(Money::ofMinor(19, 'USD'), '2.5', 0, null, null, null);
        $this->assertSame(0, $belowHalf['total']);
        $this->assertSame(19, $belowHalf['net_amount']);
    }

    public function test_fee_min_cap_max_cap_and_never_exceeds_gross_amount(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);

        FeeRule::withoutTenancy()->create([
            'company_id' => $company->id,
            'provider_id' => null,
            'fee_type' => FeeType::TRANSACTION->value,
            'currency' => 'BIF',
            'percentage' => '10.00',
            'fixed_amount' => 50,
            'min_amount' => 200,
            'max_amount' => 500,
            'is_active' => true,
        ]);

        $service = app(FeeCalculationService::class);

        // Plafond : 10 % de 100 000 + 50 = 10 050 → plafonné à 500.
        $capped = $service->calculateFee(100_000, $company, null, 'BIF');
        $this->assertSame(500, $capped['total']);
        $this->assertSame(99_500, $capped['net_amount']);

        // Plancher : 10 % de 1 000 + 50 = 150 → remonté à 200.
        $floored = $service->calculateFee(1_000, $company, null, 'BIF');
        $this->assertSame(200, $floored['total']);
        $this->assertSame(800, $floored['net_amount']);

        // Micro-paiement : frais calculés (200) > brut (120) → plafonnés au brut, net jamais négatif.
        $micro = $service->calculateFee(120, $company, null, 'BIF');
        $this->assertSame(120, $micro['total']);
        $this->assertSame(0, $micro['net_amount']);
    }

    public function test_rule_precedence_is_scoped_by_currency_company_and_provider(): void
    {
        $company = Company::factory()->create(['default_currency' => 'BIF']);
        $otherCompany = Company::factory()->create(['default_currency' => 'BIF']);
        $provider = Provider::factory()->create();

        // Règle EUR chez ce marchand : ne doit JAMAIS s'appliquer à un paiement BIF.
        FeeRule::withoutTenancy()->create([
            'company_id' => $company->id, 'provider_id' => null, 'fee_type' => 'transaction',
            'currency' => 'EUR', 'percentage' => '99.00', 'fixed_amount' => 0, 'is_active' => true,
        ]);

        // Règle BIF d'une AUTRE entreprise : ne doit jamais fuiter.
        FeeRule::withoutTenancy()->create([
            'company_id' => $otherCompany->id, 'provider_id' => null, 'fee_type' => 'transaction',
            'currency' => 'BIF', 'percentage' => '99.00', 'fixed_amount' => 0, 'is_active' => true,
        ]);

        $global = FeeRule::withoutTenancy()->create([
            'company_id' => null, 'provider_id' => null, 'fee_type' => 'transaction',
            'currency' => 'BIF', 'percentage' => '5.00', 'fixed_amount' => 0, 'is_active' => true,
        ]);
        $globalPsp = FeeRule::withoutTenancy()->create([
            'company_id' => null, 'provider_id' => $provider->id, 'fee_type' => 'transaction',
            'currency' => 'BIF', 'percentage' => '4.00', 'fixed_amount' => 0, 'is_active' => true,
        ]);
        $merchant = FeeRule::withoutTenancy()->create([
            'company_id' => $company->id, 'provider_id' => null, 'fee_type' => 'transaction',
            'currency' => 'BIF', 'percentage' => '3.00', 'fixed_amount' => 0, 'is_active' => true,
        ]);
        $merchantPsp = FeeRule::withoutTenancy()->create([
            'company_id' => $company->id, 'provider_id' => $provider->id, 'fee_type' => 'transaction',
            'currency' => 'BIF', 'percentage' => '1.00', 'fixed_amount' => 10, 'is_active' => true,
        ]);

        $service = app(FeeCalculationService::class);

        // Sans règle spécifique PSP : company (3 %) l'emporte sur global+PSP et global.
        $this->assertSame($merchant->id, $service->calculateFee(10_000, $company, null, 'BIF')['rule_id']);
        $this->assertSame(300, $service->calculateFee(10_000, $company, null, 'BIF')['total']);

        // Avec PSP : company+PSP (1 % + 10 = 110) l'emporte sur company.
        $withPsp = $service->calculateFee(10_000, $company, $provider, 'BIF');
        $this->assertSame($merchantPsp->id, $withPsp['rule_id']);
        $this->assertSame(110, $withPsp['total']);

        // Désactivation de la règle company → global+PSP sélectionné avec PSP, global sans PSP.
        $merchant->update(['is_active' => false]);
        $merchantPsp->update(['is_active' => false]);

        $this->assertSame($globalPsp->id, $service->calculateFee(10_000, $company, $provider, 'BIF')['rule_id']);
        $this->assertSame($global->id, $service->calculateFee(10_000, $company, null, 'BIF')['rule_id']);

        // Devise EUR : seule la règle EUR du marchand s'applique.
        $this->assertSame(9_900, $service->calculateFee(10_000, $company, null, 'EUR')['total']);
    }
}
