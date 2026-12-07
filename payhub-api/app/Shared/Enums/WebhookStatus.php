<?php

/**
 * Statuts possibles pour les webhooks
 */

namespace App\Shared\Enums;

enum WebhookStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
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
            self::PROCESSING => 'En traitement',
            self::DELIVERED => 'Livré',
            self::FAILED => 'Échoué',
            self::RETRY => 'Nouvelle tentative',
        };
    }

    /**
     * Vérifie si le webhook est terminé
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::DELIVERED, self::FAILED]);
    }

    /**
     * Vérifie si le webhook peut être relancé
     */
    public function canRetry(): bool
    {
        return in_array($this, [self::FAILED, self::RETRY]);
    }
}
