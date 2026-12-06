<?php

declare(strict_types=1);

/**
 * Façade de calcul des frais du moteur de paiement (délègue à FeeCalculator).
 * Tous les montants retournés sont des entiers en unités mineures.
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
        ?string $currency = null
    ): array {
        return $this->feeCalculator->calculateTransactionFee(
            $amount,
            $company,
            $provider,
            FeeType::TRANSACTION->value,
            $currency
        );
    }
}
