<?php

declare(strict_types=1);

/**
 * Moteur unique de calcul des frais en unités mineures (M2).
 *
 * Priorité de sélection d'une règle pour (devise, type) :
 *   1. règle entreprise + PSP + devise
 *   2. règle entreprise (tous PSP) + devise
 *   3. règle globale plateforme + devise
 *   4. configuration par défaut (pourcentage + fixe en unités mineures par devise)
 *
 * Garanties :
 *   - arrondi demi-supérieur selon l'exposant ISO 4217 (BIF = 0, USD/EUR = 2) via Money/bcmath ;
 *   - plancher min_amount / plafond max_amount appliqués aux frais (en unités mineures) ;
 *   - total des frais plafonné au montant brut (net_amount >= 0 toujours).
 */

namespace App\Domain\Fee\Calculators;

use App\Domain\Fee\Models\FeeRule;
use App\Domain\Fee\Repositories\FeeRepository;
use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\FeeType;
use App\Shared\Support\Money;
use InvalidArgumentException;

class FeeCalculator
{
    public function __construct(
        private readonly FeeRepository $feeRepository
    ) {}

    /**
     * @return array{percentage: string, percentage_rate: string, fixed_amount: int, percentage_fee: int, fixed_fee: int, total: int, net_amount: int, currency: string, rule_id: int|null, total_formatted: string, net_amount_formatted: string}
     */
    public function calculateTransactionFee(
        int|Money $amount,
        Company $company,
        ?Provider $provider = null,
        string $type = FeeType::TRANSACTION->value,
        ?string $currency = null,
        ?string $paymentMethod = null,
    ): array {
        $gross = $this->toMoney($amount, $currency ?? (string) ($company->default_currency ?? 'EUR'));

        if ($gross->isNegative()) {
            throw new InvalidArgumentException('Le montant de la transaction ne peut pas être négatif.');
        }

        $rule = $this->feeRepository->findApplicableRule(
            (int) $company->id,
            $provider !== null ? (int) $provider->id : null,
            $type,
            $gross->currency(),
            $paymentMethod,
        );

        if ($rule !== null) {
            return $rule->calculateFee($gross);
        }

        return $this->calculateDefault($gross);
    }

    /**
     * @return array{percentage: string, percentage_rate: string, fixed_amount: int, percentage_fee: int, fixed_fee: int, total: int, net_amount: int, currency: string, rule_id: int|null, total_formatted: string, net_amount_formatted: string}
     */
    private function calculateDefault(Money $gross): array
    {
        $percentage = (string) config('payhub.fees.default_percentage', '2.5');
        $fixedByCurrency = (array) config('payhub.fees.default_fixed_minor', ['default' => 30]);
        $fixedMinor = (int) ($fixedByCurrency[$gross->currency()] ?? $fixedByCurrency['default'] ?? 0);

        return FeeRule::computeBreakdown(
            gross: $gross,
            percentage: $percentage,
            fixedMinor: $fixedMinor,
            minMinor: null,
            maxMinor: null,
            ruleId: null,
        );
    }

    private function toMoney(int|Money $amount, string $fallbackCurrency): Money
    {
        if ($amount instanceof Money) {
            // Une instance Money explicite fait foi sur sa propre devise.
            return $amount;
        }

        return Money::ofMinor($amount, $fallbackCurrency);
    }
}
