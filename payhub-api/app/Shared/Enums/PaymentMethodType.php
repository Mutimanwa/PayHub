<?php

/**
 * Types de méthodes de paiement
 */

namespace App\Shared\Enums;

enum PaymentMethodType: string
{
    case CARD = 'card';
    case MOBILE_MONEY = 'mobile_money';
    case BANK = 'bank';
    case WALLET = 'wallet';
    case CRYPTO = 'crypto';

    public function label(): string
    {
        return match ($this) {
            self::CARD => 'Carte bancaire',
            self::MOBILE_MONEY => 'Mobile Money',
            self::BANK => 'Virement bancaire',
            self::WALLET => 'Portefeuille électronique',
            self::CRYPTO => 'Cryptomonnaie',
        };
    }

    public function requiresRedirect(): bool
    {
        return match ($this) {
            self::CARD, self::BANK, self::MOBILE_MONEY => true,
            default => false,
        };
    }
}
