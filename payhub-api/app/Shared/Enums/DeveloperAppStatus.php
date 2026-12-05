<?php

/**
 * Statuts possibles pour une application développeur
 */

namespace App\Shared\Enums;

enum DeveloperAppStatus: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case BLOCKED = 'blocked';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::INACTIVE => 'Inactive',
            self::BLOCKED => 'Bloquée',
        };
    }
}
