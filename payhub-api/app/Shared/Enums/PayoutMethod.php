<?php

/**
 * Méthodes de retrait disponibles
 */

namespace App\Shared\Enums;

enum PayoutMethod: string
{
    case BANK = 'bank';
    case MOBILE_MONEY = 'mobile_money';
    case WALLET = 'wallet';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::BANK => 'Virement bancaire',
            self::MOBILE_MONEY => 'Mobile Money',
            self::WALLET => 'Portefeuille électronique',
        };
    }

    /**
     * Vérifie si la méthode nécessite des coordonnées bancaires
     */
    public function requiresBankDetails(): bool
    {
        return $this === self::BANK;
    }

    /**
     * Vérifie si la méthode nécessite un numéro de téléphone
     */
    public function requiresPhoneNumber(): bool
    {
        return $this === self::MOBILE_MONEY;
    }
}
