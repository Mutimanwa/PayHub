<?php

/**
 * Service de calcul des frais
 * Calcule les frais de transaction selon les règles configurées
 */
namespace App\Domain\Payment\Services;

use App\Domain\Merchant\Models\Company;
use App\Domain\Provider\Models\Provider;

class FeeCalculationService
{
    /**
     * Calcule les frais pour un montant donné
     */
    public function calculateFee(float $amount, Company $company, ?Provider $provider = null): array
    {
        // Récupérer la règle de frais
        $feeRule = $this->getFeeRule($company, $provider);

        // Calculer les frais
        $percentageFee = $amount * ($feeRule['percentage'] / 100);
        $fixedFee = $feeRule['fixed_amount'];
        $totalFee = $percentageFee + $fixedFee;

        // Arrondir à 2 décimales
        $totalFee = round($totalFee, 2);

        return [
            'percentage' => $feeRule['percentage'],
            'fixed_amount' => $feeRule['fixed_amount'],
            'percentage_fee' => round($percentageFee, 2),
            'fixed_fee' => round($fixedFee, 2),
            'total' => $totalFee,
            'net_amount' => round($amount - $totalFee, 2),
        ];
    }

    /**
     * Récupère la règle de frais applicable
     */
    private function getFeeRule(Company $company, ?Provider $provider = null): array
    {
        // Chercher une règle spécifique (company + provider)
        if ($provider) {
            $rule = \App\Domain\Fee\Models\FeeRule::where('company_id', $company->id)
                ->where('provider_id', $provider->id)
                ->first();

            if ($rule) {
                return [
                    'percentage' => $rule->percentage,
                    'fixed_amount' => $rule->fixed_amount,
                ];
            }
        }

        // Chercher une règle spécifique à l'entreprise
        $rule = \App\Domain\Fee\Models\FeeRule::where('company_id', $company->id)
            ->whereNull('provider_id')
            ->first();

        if ($rule) {
            return [
                'percentage' => $rule->percentage,
                'fixed_amount' => $rule->fixed_amount,
            ];
        }

        // Règle par défaut (configuration globale)
        return [
            'percentage' => config('payhub.fees.default_percentage', 2.5),
            'fixed_amount' => config('payhub.fees.default_fixed', 0.30),
        ];
    }
}