<?php

/**
 * Statuts possibles d'une clé API marchand
 */

namespace App\Shared\Enums;

enum ApiKeyStatus: string
{
    case ACTIVE = 'active';
    case REVOKED = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::REVOKED => 'Révoquée',
        };
    }

    public function isActive(): bool
    {
        return $this === self::ACTIVE;
    }
}
