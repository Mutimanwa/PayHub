<?php

/**
 * Statuts possibles pour un remboursement
 */

namespace App\Shared\Enums;

enum RefundStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCESS = 'success';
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
            self::SUCCESS => 'Réussi',
            self::FAILED => 'Échoué',
            self::CANCELLED => 'Annulé',
        };
    }

    /**
     * Vérifie si le remboursement est terminé
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::SUCCESS, self::FAILED, self::CANCELLED]);
    }

    /**
     * Vérifie si le remboursement peut être annulé
     */
    public function canBeCancelled(): bool
    {
        return in_array($this, [self::PENDING]);
    }

    /**
     * Vérifie si le remboursement est en cours de traitement
     */
    public function isProcessing(): bool
    {
        return in_array($this, [self::PENDING, self::PROCESSING]);
    }
}
