<?php

/**
 * Statuts possibles pour une entreprise
 */

namespace App\Shared\Enums;

enum CompanyStatus: string
{
    case PENDING = 'pending';
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case SUSPENDED = 'suspended';

    /**
     * Retourne le libellé en français du statut
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente de validation',
            self::ACTIVE => 'Active',
            self::INACTIVE => 'Inactive',
            self::SUSPENDED => 'Suspendue',
        };
    }

    /**
     * Vérifie si l'entreprise peut traiter des paiements
     */
    public function canProcessPayments(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Vérifie si l'entreprise est dans un état bloquant
     */
    public function isBlocking(): bool
    {
        return in_array($this, [self::INACTIVE, self::SUSPENDED]);
    }
}
