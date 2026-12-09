<?php

/**
 * Types de notifications
 */

namespace App\Shared\Enums;

enum NotificationType: string
{
    // Notifications de paiement
    case PAYMENT_CREATED = 'payment.created';
    case PAYMENT_SUCCEEDED = 'payment.succeeded';
    case PAYMENT_FAILED = 'payment.failed';
    case PAYMENT_REFUNDED = 'payment.refunded';

    // Notifications de remboursement
    case REFUND_CREATED = 'refund.created';
    case REFUND_SUCCEEDED = 'refund.succeeded';
    case REFUND_FAILED = 'refund.failed';

    // Notifications de wallet
    case WALLET_CREDITED = 'wallet.credited';
    case WALLET_DEBITED = 'wallet.debited';

    // Notifications de sécurité
    case LOGIN_ALERT = 'login.alert';
    case API_KEY_CREATED = 'api_key.created';
    case API_KEY_REVOKED = 'api_key.revoked';

    // Notifications système
    case SYSTEM_ALERT = 'system.alert';
    case COMPANY_SUSPENDED = 'company.suspended';
    case MAINTENANCE = 'system.maintenance';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::PAYMENT_CREATED => 'Paiement créé',
            self::PAYMENT_SUCCEEDED => 'Paiement réussi',
            self::PAYMENT_FAILED => 'Paiement échoué',
            self::PAYMENT_REFUNDED => 'Paiement remboursé',
            self::REFUND_CREATED => 'Remboursement créé',
            self::REFUND_SUCCEEDED => 'Remboursement réussi',
            self::REFUND_FAILED => 'Remboursement échoué',
            self::WALLET_CREDITED => 'Portefeuille crédité',
            self::WALLET_DEBITED => 'Portefeuille débité',
            self::LOGIN_ALERT => 'Alerte de connexion',
            self::API_KEY_CREATED => 'Clé API créée',
            self::API_KEY_REVOKED => 'Clé API révoquée',
            self::SYSTEM_ALERT => 'Alerte système',
            self::COMPANY_SUSPENDED => 'Compte marchand suspendu',
            self::MAINTENANCE => 'Maintenance système',
        };
    }

    /**
     * Retourne la catégorie de la notification
     */
    public function category(): string
    {
        return match ($this) {
            self::PAYMENT_CREATED, self::PAYMENT_SUCCEEDED,
            self::PAYMENT_FAILED, self::PAYMENT_REFUNDED => 'payment',

            self::REFUND_CREATED, self::REFUND_SUCCEEDED,
            self::REFUND_FAILED => 'refund',

            self::WALLET_CREDITED, self::WALLET_DEBITED => 'wallet',

            self::LOGIN_ALERT, self::API_KEY_CREATED,
            self::API_KEY_REVOKED => 'security',

            self::SYSTEM_ALERT, self::COMPANY_SUSPENDED, self::MAINTENANCE => 'system',
        };
    }

    /**
     * Vérifie si la notification est critique
     */
    public function isCritical(): bool
    {
        return in_array($this, [
            self::PAYMENT_FAILED,
            self::REFUND_FAILED,
            self::LOGIN_ALERT,
            self::SYSTEM_ALERT,
            self::COMPANY_SUSPENDED,
        ]);
    }
}
