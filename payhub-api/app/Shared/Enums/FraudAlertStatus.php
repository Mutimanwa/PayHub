<?php

/**
 * Statuts des alertes de fraude
 */

namespace App\Shared\Enums;

enum FraudAlertStatus: string
{
    case PENDING = 'pending';
    case REVIEWED = 'reviewed';
    case CONFIRMED = 'confirmed_fraud';
    case FALSE_POSITIVE = 'false_positive';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente de revue',
            self::REVIEWED => 'Revue effectuée',
            self::CONFIRMED => 'Fraude confirmée',
            self::FALSE_POSITIVE => 'Faux positif',
        };
    }

    /**
     * Vérifie si l'alerte est résolue
     */
    public function isResolved(): bool
    {
        return in_array($this, [self::REVIEWED, self::CONFIRMED, self::FALSE_POSITIVE]);
    }
}
