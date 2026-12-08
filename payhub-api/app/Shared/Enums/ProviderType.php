<?php

/**
 * Types de fournisseurs de paiement
 */

namespace App\Shared\Enums;

enum ProviderType: string
{
    case MOBILE_MONEY = 'mobile_money';
    case CARD = 'card';
    case BANK = 'bank';
    case WALLET = 'wallet';
    case CRYPTO = 'crypto';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::MOBILE_MONEY => 'Mobile Money',
            self::CARD => 'Carte bancaire',
            self::BANK => 'Virement bancaire',
            self::WALLET => 'Portefeuille électronique',
            self::CRYPTO => 'Cryptomonnaie',
        };
    }

    /**
     * Vérifie si le type supporte les remboursements
     */
    public function supportsRefund(): bool
    {
        return match ($this) {
            self::MOBILE_MONEY, self::CARD, self::BANK => true,
            default => false,
        };
    }

    /**
     * Vérifie si le type supporte les paiements récurrents
     */
    public function supportsRecurring(): bool
    {
        return match ($this) {
            self::CARD, self::WALLET => true,
            default => false,
        };
    }
}
