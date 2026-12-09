<?php

declare(strict_types=1);

/**
 * Service public unique de calcul des frais (M3 — point d'entrée unifié).
 *
 * Moteur de paiement, PaymentIntents, Checkout, Abonnements et API `/fees/calculate`
 * passent tous par ce service, qui délègue l'arithmétique exacte (bcmath / Money)
 * à `FeeCalculator`. Règles respectées : `is_active`, spécificité (entreprise → PSP →
 * méthode → priorité), devise stricte ISO 4217, plancher/plafond min/max, net >= 0.
 */

namespace App\Domain\Payment\Services;

use App\Domain\Fee\Calculators\FeeCalculator;
use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\FeeType;
use App\Shared\Support\Money;

class FeeCalculationService
{
    public function __construct(
        private readonly FeeCalculator $feeCalculator
    ) {}

    /**
     * @return array{percentage: string, percentage_rate: string, fixed_amount: int, percentage_fee: int, fixed_fee: int, total: int, net_amount: int, currency: string, rule_id: int|null, total_formatted: string, net_amount_formatted: string}
     */
    public function calculateFee(
        int|Money $amount,
        Company $company,
        ?Provider $provider = null,
        ?string $currency = null,
        ?string $paymentMethod = null,
        string $type = FeeType::TRANSACTION->value,
    ): array {
        return $this->feeCalculator->calculateTransactionFee(
            $amount,
            $company,
            $provider,
            $type,
            $currency,
            $paymentMethod,
        );
    }

    /**
     * Alias explicite pour les appelants orientés transaction.
     *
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
        return $this->calculateFee($amount, $company, $provider, $currency, $paymentMethod, $type);
    }
}
