<?php

/**
 * Statuts des fournisseurs
 */

namespace App\Shared\Enums;

enum ProviderStatus: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case MAINTENANCE = 'maintenance';
    case DEPRECATED = 'deprecated';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::INACTIVE => 'Inactif',
            self::MAINTENANCE => 'En maintenance',
            self::DEPRECATED => 'Déprécié',
        };
    }

    /**
     * Vérifie si le fournisseur peut traiter des paiements
     */
    public function canProcessPayments(): bool
    {
        return $this === self::ACTIVE;
    }
}
