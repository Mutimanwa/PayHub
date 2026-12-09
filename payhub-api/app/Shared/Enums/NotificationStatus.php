<?php

/**
 * Statuts possibles pour une notification
 */

namespace App\Shared\Enums;

enum NotificationStatus: string
{
    case PENDING = 'pending';
    case SENT = 'sent';
    case DELIVERED = 'delivered';
    case FAILED = 'failed';
    case RETRY = 'retry';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::SENT => 'Envoyée',
            self::DELIVERED => 'Livrée',
            self::FAILED => 'Échouée',
            self::RETRY => 'Nouvelle tentative',
        };
    }

    /**
     * Vérifie si la notification est terminée
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::DELIVERED, self::FAILED]);
    }

    /**
     * Vérifie si la notification peut être relancée
     */
    public function canRetry(): bool
    {
        return in_array($this, [self::FAILED, self::RETRY]);
    }
}
