<?php

/**
 * Intervalles de facturation pour les abonnements
 */

namespace App\Shared\Enums;

enum SubscriptionInterval: string
{
    case DAILY = 'daily';
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case YEARLY = 'yearly';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::DAILY => 'Journalier',
            self::WEEKLY => 'Hebdomadaire',
            self::MONTHLY => 'Mensuel',
            self::QUARTERLY => 'Trimestriel',
            self::YEARLY => 'Annuel',
        };
    }

    /**
     * Retourne le nombre de jours pour cet intervalle
     */
    public function days(): int
    {
        return match ($this) {
            self::DAILY => 1,
            self::WEEKLY => 7,
            self::MONTHLY => 30,
            self::QUARTERLY => 90,
            self::YEARLY => 365,
        };
    }

    /**
     * Retourne le nombre de mois pour cet intervalle
     */
    public function months(): int
    {
        return match ($this) {
            self::DAILY => 0,
            self::WEEKLY => 0,
            self::MONTHLY => 1,
            self::QUARTERLY => 3,
            self::YEARLY => 12,
        };
    }
}
