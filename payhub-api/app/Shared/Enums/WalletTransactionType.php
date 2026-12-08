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
    case FREEZE = 'freeze';
    case UNFREEZE = 'unfreeze';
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
            self::FREEZE => 'Gel de fonds',
            self::UNFREEZE => 'Dégel de fonds',
            self::ADJUSTMENT => 'Ajustement',
        };
    }

    /**
     * Vérifie si le type est un crédit (augmentation du solde)
     */
    public function isCredit(): bool
    {
        return $this === self::CREDIT;
    }

    /**
     * Vérifie si le type est un débit (diminution du solde).
     * Un remboursement client (REFUND) débite le portefeuille du marchand.
     */
    public function isDebit(): bool
    {
        return in_array($this, [self::DEBIT, self::FEE, self::REFUND, self::PAYOUT], true);
    }

    /**
     * Vérifie si le type modifie le solde comptable (hors gel/dégel qui ne touchent que frozen_amount).
     */
    public function affectsBalance(): bool
    {
        return ! in_array($this, [self::FREEZE, self::UNFREEZE], true);
    }
}
