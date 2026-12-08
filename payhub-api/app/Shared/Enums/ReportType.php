<?php

/**
 * Types de rapports disponibles
 */

namespace App\Shared\Enums;

enum ReportType: string
{
    case PAYMENTS_SUMMARY = 'payments_summary';
    case PAYMENTS_DETAILED = 'payments_detailed';
    case REVENUE = 'revenue';
    case PROVIDER_ANALYTICS = 'provider_analytics';
    case REFUNDS = 'refunds';
    case PAYOUTS = 'payouts';
    case CUSTOMER_ANALYTICS = 'customer_analytics';
    case FRAUD_ANALYTICS = 'fraud_analytics';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::PAYMENTS_SUMMARY => 'Résumé des paiements',
            self::PAYMENTS_DETAILED => 'Paiements détaillés',
            self::REVENUE => 'Chiffre d\'affaires',
            self::PROVIDER_ANALYTICS => 'Analyse par fournisseur',
            self::REFUNDS => 'Remboursements',
            self::PAYOUTS => 'Retraits',
            self::CUSTOMER_ANALYTICS => 'Analyse clients',
            self::FRAUD_ANALYTICS => 'Analyse fraude',
        };
    }

    /**
     * Vérifie si le rapport nécessite une période
     */
    public function requiresPeriod(): bool
    {
        return true;
    }
}
