<?php

/**
 * Statuts possibles pour un retrait (payout)
 */

namespace App\Shared\Enums;

enum PayoutStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::PROCESSING => 'En traitement',
            self::COMPLETED => 'Terminé',
            self::FAILED => 'Échoué',
            self::CANCELLED => 'Annulé',
        };
    }

    /**
     * Vérifie si le retrait est terminé
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::COMPLETED, self::FAILED, self::CANCELLED]);
    }

    /**
     * Vérifie si le retrait peut être annulé
     */
    public function canBeCancelled(): bool
    {
        return in_array($this, [self::PENDING]);
    }

    /**
     * Vérifie si le retrait est en cours de traitement
     */
    public function isProcessing(): bool
    {
        return in_array($this, [self::PENDING, self::PROCESSING]);
    }
}
