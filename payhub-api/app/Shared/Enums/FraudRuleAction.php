<?php

/**
 * Actions possibles pour les règles de fraude
 */

namespace App\Shared\Enums;

enum FraudRuleAction: string
{
    case BLOCK = 'block';
    case FLAG = 'flag';
    case ALLOW = 'allow';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::BLOCK => 'Bloquer',
            self::FLAG => 'Marquer',
            self::ALLOW => 'Autoriser',
        };
    }

    /**
     * Vérifie si l'action est bloquante
     */
    public function isBlocking(): bool
    {
        return $this === self::BLOCK;
    }

    /**
     * Vérifie si l'action nécessite une revue
     */
    public function requiresReview(): bool
    {
        return $this === self::FLAG;
    }
}
