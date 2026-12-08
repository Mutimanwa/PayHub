<?php

/**
 * Statuts possibles pour un utilisateur
 */

namespace App\Shared\Enums;

enum UserStatus: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case BLOCKED = 'blocked';

    /**
     * Retourne le libellé en français du statut
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::INACTIVE => 'Inactif',
            self::BLOCKED => 'Bloqué',
        };
    }

    /**
     * Vérifie si l'utilisateur peut se connecter
     */
    public function canLogin(): bool
    {
        return $this === self::ACTIVE;
    }
}
