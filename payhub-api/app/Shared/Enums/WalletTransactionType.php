<?php

/**
 * Types de transactions de portefeuille
 */

namespace App\Shared\Enums;

enum WalletTransactionType: string
{
    case CREDIT = 'credit';
    case DEBIT = 'debit';
    case FEE = 'fee';
    case REFUND = 'refund';
    case PAYOUT = 'payout';
    case ADJUSTMENT = 'adjustment';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::CREDIT => 'Crédit',
            self::DEBIT => 'Débit',
            self::FEE => 'Frais',
            self::REFUND => 'Remboursement',
            self::PAYOUT => 'Retrait',
            self::ADJUSTMENT => 'Ajustement',
        };
    }

    /**
     * Vérifie si le type est un crédit (augmentation du solde)
     */
    public function isCredit(): bool
    {
        return in_array($this, [self::CREDIT, self::REFUND]);
    }

    /**
     * Vérifie si le type est un débit (diminution du solde)
     */
    public function isDebit(): bool
    {
        return in_array($this, [self::DEBIT, self::FEE, self::PAYOUT]);
    }

    /**
     * Vérifie si le type affecte le solde
     */
    public function affectsBalance(): bool
    {
        return true;
    }
}
