<?php

/**
 * Statuts possibles pour une intention de paiement
 */

namespace App\Shared\Enums;

enum PaymentIntentStatus: string
{
    case CREATED = 'created';
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCEEDED = 'succeeded';
    case FAILED = 'failed';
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
            self::SUCCEEDED => 'Réussie',
            self::FAILED => 'Échouée',
            self::CANCELLED => 'Annulée',
        };
    }

    /**
     * Vérifie si l'intention est terminée
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::SUCCEEDED, self::FAILED, self::CANCELLED]);
    }

    /**
     * Vérifie si l'intention peut être confirmée
     */
    public function canBeConfirmed(): bool
    {
        return in_array($this, [self::CREATED, self::PENDING]);
    }

    /**
     * Vérifie si l'intention peut être annulée
     */
    public function canBeCancelled(): bool
    {
        return in_array($this, [self::CREATED, self::PENDING, self::PROCESSING]);
    }
}
