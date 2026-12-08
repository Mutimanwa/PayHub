<?php

/**
 * Statuts possibles pour un abonnement
 */

namespace App\Shared\Enums;

enum SubscriptionStatus: string
{
    case ACTIVE = 'active';
    case PAST_DUE = 'past_due';
    case CANCELLED = 'cancelled';
    case EXPIRED = 'expired';
    case TRIAL = 'trial';
    case PENDING = 'pending';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Actif',
            self::PAST_DUE => 'En retard',
            self::CANCELLED => 'Annulé',
            self::EXPIRED => 'Expiré',
            self::TRIAL => 'Période d\'essai',
            self::PENDING => 'En attente',
        };
    }

    /**
     * Vérifie si l'abonnement est actif
     */
    public function isActive(): bool
    {
        return in_array($this, [self::ACTIVE, self::TRIAL]);
    }

    /**
     * Vérifie si l'abonnement peut être renouvelé
     */
    public function canRenew(): bool
    {
        return in_array($this, [self::ACTIVE, self::PAST_DUE]);
    }

    /**
     * Vérifie si l'abonnement est terminé
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::CANCELLED, self::EXPIRED]);
    }
}
