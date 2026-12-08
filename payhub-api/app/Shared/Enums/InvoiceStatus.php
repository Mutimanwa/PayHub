<?php

/**
 * Statuts possibles pour une facture d'abonnement
 */

namespace App\Shared\Enums;

enum InvoiceStatus: string
{
    case DRAFT = 'draft';
    case SENT = 'sent';
    case PAID = 'paid';
    case OVERDUE = 'overdue';
    case CANCELLED = 'cancelled';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::DRAFT => 'Brouillon',
            self::SENT => 'Envoyée',
            self::PAID => 'Payée',
            self::OVERDUE => 'En retard',
            self::CANCELLED => 'Annulée',
        };
    }

    /**
     * Vérifie si la facture est payée
     */
    public function isPaid(): bool
    {
        return $this === self::PAID;
    }

    /**
     * Vérifie si la facture peut être payée
     */
    public function canBePaid(): bool
    {
        return in_array($this, [self::SENT, self::OVERDUE]);
    }
}
