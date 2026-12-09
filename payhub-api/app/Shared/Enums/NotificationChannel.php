<?php

/**
 * Canaux de notification disponibles
 */

namespace App\Shared\Enums;

enum NotificationChannel: string
{
    case EMAIL = 'email';
    case SMS = 'sms';
    case WEBHOOK = 'webhook';
    case PUSH = 'push';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::EMAIL => 'Email',
            self::SMS => 'SMS',
            self::WEBHOOK => 'Webhook',
            self::PUSH => 'Notification push',
        };
    }

    /**
     * Vérifie si le canal est asynchrone
     */
    public function isAsync(): bool
    {
        return in_array($this, [self::EMAIL, self::SMS]);
    }

    /**
     * Vérifie si le canal nécessite une configuration
     */
    public function requiresConfig(): bool
    {
        return in_array($this, [self::EMAIL, self::SMS]);
    }
}
