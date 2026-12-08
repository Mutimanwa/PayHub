<?php

/**
 * Types de frais
 */

namespace App\Shared\Enums;

enum FeeType: string
{
    case TRANSACTION = 'transaction';
    case SUBSCRIPTION = 'subscription';
    case PAYOUT = 'payout';
    case REFUND = 'refund';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::TRANSACTION => 'Frais de transaction',
            self::SUBSCRIPTION => 'Frais d\'abonnement',
            self::PAYOUT => 'Frais de retrait',
            self::REFUND => 'Frais de remboursement',
        };
    }
}
