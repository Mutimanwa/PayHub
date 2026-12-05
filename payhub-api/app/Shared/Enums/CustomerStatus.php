<?php

/**
 * Statuts possibles pour un client
 */

namespace App\Shared\Enums;

enum CustomerStatus: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case BLOCKED = 'blocked';
    case SUSPENDED = 'suspended';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::INACTIVE => 'Inactif',
            self::BLOCKED => 'Bloqué',
            self::SUSPENDED => 'Suspendu',
        };
    }

    /**
     * Vérifie si le client peut effectuer des paiements
     */
    public function canPay(): bool
    {
        return $this === self::ACTIVE;
    }
}
