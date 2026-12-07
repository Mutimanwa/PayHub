<?php

/**
 * Statuts possibles pour un portefeuille
 */

namespace App\Shared\Enums;

enum WalletStatus: string
{
    case ACTIVE = 'active';
    case FROZEN = 'frozen';
    case CLOSED = 'closed';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::FROZEN => 'Gelé',
            self::CLOSED => 'Fermé',
        };
    }

    /**
     * Vérifie si le portefeuille peut effectuer des transactions
     */
    public function canTransact(): bool
    {
        return $this === self::ACTIVE;
    }
}
