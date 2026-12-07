<?php

/**
 * Statuts possibles pour une session de checkout
 */

namespace App\Shared\Enums;

enum CheckoutStatus: string
{
    case CREATED = 'created';
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case EXPIRED = 'expired';
    case CANCELLED = 'cancelled';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::CREATED => 'Créée',
            self::PENDING => 'En attente',
            self::PROCESSING => 'En traitement',
            self::COMPLETED => 'Terminée',
            self::EXPIRED => 'Expirée',
            self::CANCELLED => 'Annulée',
        };
    }

    /**
     * Vérifie si la session est terminée
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::COMPLETED, self::EXPIRED, self::CANCELLED]);
    }

    /**
     * Vérifie si la session peut être traitée
     */
    public function canBeProcessed(): bool
    {
        return in_array($this, [self::CREATED, self::PENDING]);
    }

    /**
     * Vérifie si la session peut être annulée
     */
    public function canBeCancelled(): bool
    {
        return in_array($this, [self::CREATED, self::PENDING]);
    }
}
