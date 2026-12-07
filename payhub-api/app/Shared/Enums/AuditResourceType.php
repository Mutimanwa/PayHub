<?php

/**
 * Types de ressources auditables
 */

namespace App\Shared\Enums;

enum AuditResourceType: string
{
    case USER = 'user';
    case COMPANY = 'company';
    case API_KEY = 'api_key';
    case PAYMENT = 'payment';
    case REFUND = 'refund';
    case PROVIDER = 'provider';
    case WALLET = 'wallet';
    case WEBHOOK = 'webhook';
    case NOTIFICATION = 'notification';
    case SYSTEM = 'system';
    case TRANSACTION = 'transaction';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::USER => 'Utilisateur',
            self::COMPANY => 'Entreprise',
            self::API_KEY => 'Clé API',
            self::PAYMENT => 'Paiement',
            self::REFUND => 'Remboursement',
            self::PROVIDER => 'Fournisseur',
            self::WALLET => 'Portefeuille',
            self::WEBHOOK => 'Webhook',
            self::NOTIFICATION => 'Notification',
            self::SYSTEM => 'Système',
            self::TRANSACTION => 'Transaction',
        };
    }
}
