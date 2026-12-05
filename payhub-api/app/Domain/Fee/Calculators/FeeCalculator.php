<?php

/**
 * Calculateur de frais
 * Détermine la règle applicable et calcule les frais
 */

namespace App\Domain\Fee\Calculators;

use App\Domain\Fee\Models\FeeRule;
use App\Domain\Fee\Repositories\FeeRepository;
use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;
use App\Shared\Enums\FeeType;

class FeeCalculator
{
    public function __construct(
        private readonly FeeRepository $feeRepository
    ) {}

    /**
     * Calcule les frais pour une transaction
     */
    public function calculateTransactionFee(
        float $amount,
        Company $company,
        ?Provider $provider = null,
        string $type = FeeType::TRANSACTION->value
    ): array {
        // Chercher une règle spécifique (company + provider)
        if ($provider) {
            $rule = $this->feeRepository->getSpecificRule(
                $company->id,
                $provider->id,
                $type
            );

            if ($rule) {
                return $this->calculateWithRule($amount, $rule);
            }
        }

        // Chercher une règle spécifique à l'entreprise
        $rule = $this->feeRepository->getByCompanyId($company->id)
            ->firstWhere('fee_type', $type);

        if ($rule) {
            return $this->calculateWithRule($amount, $rule);
        }

        // Utiliser la règle par défaut
        $rule = $this->feeRepository->getDefaultRule($type);

        if ($rule) {
            return $this->calculateWithRule($amount, $rule);
        }

        // Aucune règle trouvée, frais par défaut
        return [
            'percentage_rate' => config('payhub.fees.default_percentage', 2.5),
            'fixed_amount' => config('payhub.fees.default_fixed', 0.30),
            'percentage_fee' => round($amount * (config('payhub.fees.default_percentage', 2.5) / 100), 2),
            'fixed_fee' => config('payhub.fees.default_fixed', 0.30),
            'total' => round(
                ($amount * (config('payhub.fees.default_percentage', 2.5) / 100)) + config('payhub.fees.default_fixed', 0.30),
                2
            ),
            'net_amount' => round(
                $amount - (($amount * (config('payhub.fees.default_percentage', 2.5) / 100)) + config('payhub.fees.default_fixed', 0.30)),
                2
            ),
        ];
    }

    /**
     * Calcule les frais avec une règle
     */
    private function calculateWithRule(float $amount, FeeRule $rule): array
    {
        return $rule->calculateFee($amount);
    }
}
