<?php

/**
 * Actions d'audit possibles dans le système
 */

namespace App\Shared\Enums;

enum AuditAction: string
{
    // Actions d'authentification
    case LOGIN = 'login';
    case LOGOUT = 'logout';
    case LOGIN_FAILED = 'login_failed';
    case PASSWORD_RESET = 'password_reset';
    case PASSWORD_CHANGED = 'password_changed';
    case TWO_FACTOR_ENABLED = 'two_factor_enabled';
    case TWO_FACTOR_DISABLED = 'two_factor_disabled';

    // Actions utilisateur
    case USER_CREATED = 'user_created';
    case USER_UPDATED = 'user_updated';
    case USER_DELETED = 'user_deleted';
    case USER_BLOCKED = 'user_blocked';
    case USER_UNBLOCKED = 'user_unblocked';

    // Actions entreprise
    case COMPANY_CREATED = 'company_created';
    case COMPANY_UPDATED = 'company_updated';
    case COMPANY_DELETED = 'company_deleted';
    case COMPANY_ACTIVATED = 'company_activated';
    case COMPANY_SUSPENDED = 'company_suspended';
    case COMPANY_REACTIVATED = 'company_reactivated';

    // Actions API Keys
    case API_KEY_CREATED = 'api_key_created';
    case API_KEY_REVOKED = 'api_key_revoked';
    case API_KEY_ROTATED = 'api_key_rotated';

    // Actions paiement
    case PAYMENT_CREATED = 'payment_created';
    case PAYMENT_PROCESSED = 'payment_processed';
    case PAYMENT_CONFIRMED = 'payment_confirmed';
    case PAYMENT_FAILED = 'payment_failed';
    case PAYMENT_CANCELLED = 'payment_cancelled';
    case PAYMENT_REFUNDED = 'payment_refunded';

    // Actions remboursement
    case REFUND_CREATED = 'refund_created';
    case REFUND_PROCESSED = 'refund_processed';
    case REFUND_FAILED = 'refund_failed';

    // Actions fournisseur
    case PROVIDER_CREATED = 'provider_created';
    case PROVIDER_UPDATED = 'provider_updated';
    case PROVIDER_CONFIGURED = 'provider_configured';
    case PROVIDER_DISABLED = 'provider_disabled';

    // Actions wallet
    case WALLET_CREATED = 'wallet_created';
    case WALLET_CREDITED = 'wallet_credited';
    case WALLET_DEBITED = 'wallet_debited';
    case WALLET_FROZEN = 'wallet_frozen';
    case WALLET_UNFROZEN = 'wallet_unfrozen';

    // Actions webhook
    case WEBHOOK_ENDPOINT_CREATED = 'webhook_endpoint_created';
    case WEBHOOK_ENDPOINT_UPDATED = 'webhook_endpoint_updated';
    case WEBHOOK_ENDPOINT_DELETED = 'webhook_endpoint_deleted';
    case WEBHOOK_DELIVERED = 'webhook_delivered';
    case WEBHOOK_FAILED = 'webhook_failed';

    // Actions notification
    case NOTIFICATION_SENT = 'notification_sent';
    case NOTIFICATION_FAILED = 'notification_failed';

    // Actions système
    case SYSTEM_CONFIGURED = 'system_configured';
    case SYSTEM_BACKUP = 'system_backup';
    case SYSTEM_RESTORE = 'system_restore';
    case SYSTEM_MAINTENANCE = 'system_maintenance';
    case API_ERROR = 'api_error';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            // Authentification
            self::LOGIN => 'Connexion',
            self::LOGOUT => 'Déconnexion',
            self::LOGIN_FAILED => 'Échec de connexion',
            self::PASSWORD_RESET => 'Réinitialisation du mot de passe',
            self::PASSWORD_CHANGED => 'Changement de mot de passe',
            self::TWO_FACTOR_ENABLED => 'Activation du 2FA',
            self::TWO_FACTOR_DISABLED => 'Désactivation du 2FA',

            // Utilisateur
            self::USER_CREATED => 'Création d\'utilisateur',
            self::USER_UPDATED => 'Modification d\'utilisateur',
            self::USER_DELETED => 'Suppression d\'utilisateur',
            self::USER_BLOCKED => 'Blocage d\'utilisateur',
            self::USER_UNBLOCKED => 'Déblocage d\'utilisateur',

            // Entreprise
            self::COMPANY_CREATED => 'Création d\'entreprise',
            self::COMPANY_UPDATED => 'Modification d\'entreprise',
            self::COMPANY_DELETED => 'Suppression d\'entreprise',
            self::COMPANY_ACTIVATED => 'Activation d\'entreprise',
            self::COMPANY_SUSPENDED => 'Suspension d\'entreprise',
            self::COMPANY_REACTIVATED => 'Réactivation d\'entreprise',

            // API Keys
            self::API_KEY_CREATED => 'Création de clé API',
            self::API_KEY_REVOKED => 'Révocation de clé API',
            self::API_KEY_ROTATED => 'Rotation de clé API',

            // Paiement
            self::PAYMENT_CREATED => 'Création de paiement',
            self::PAYMENT_PROCESSED => 'Traitement de paiement',
            self::PAYMENT_CONFIRMED => 'Confirmation de paiement',
            self::PAYMENT_FAILED => 'Échec de paiement',
            self::PAYMENT_CANCELLED => 'Annulation de paiement',
            self::PAYMENT_REFUNDED => 'Remboursement de paiement',

            // Remboursement
            self::REFUND_CREATED => 'Création de remboursement',
            self::REFUND_PROCESSED => 'Traitement de remboursement',
            self::REFUND_FAILED => 'Échec de remboursement',

            // Fournisseur
            self::PROVIDER_CREATED => 'Création de fournisseur',
            self::PROVIDER_UPDATED => 'Modification de fournisseur',
            self::PROVIDER_CONFIGURED => 'Configuration de fournisseur',
            self::PROVIDER_DISABLED => 'Désactivation de fournisseur',

            // Wallet
            self::WALLET_CREATED => 'Création de portefeuille',
            self::WALLET_CREDITED => 'Crédit de portefeuille',
            self::WALLET_DEBITED => 'Débit de portefeuille',
            self::WALLET_FROZEN => 'Gel de portefeuille',
            self::WALLET_UNFROZEN => 'Dégel de portefeuille',

            // Webhook
            self::WEBHOOK_ENDPOINT_CREATED => 'Création d\'endpoint webhook',
            self::WEBHOOK_ENDPOINT_UPDATED => 'Modification d\'endpoint webhook',
            self::WEBHOOK_ENDPOINT_DELETED => 'Suppression d\'endpoint webhook',
            self::WEBHOOK_DELIVERED => 'Livraison webhook',
            self::WEBHOOK_FAILED => 'Échec de webhook',

            // Notification
            self::NOTIFICATION_SENT => 'Envoi de notification',
            self::NOTIFICATION_FAILED => 'Échec de notification',

            // Système
            self::SYSTEM_CONFIGURED => 'Configuration système',
            self::SYSTEM_BACKUP => 'Sauvegarde système',
            self::SYSTEM_RESTORE => 'Restauration système',
            self::SYSTEM_MAINTENANCE => 'Maintenance système',
            self::API_ERROR => 'Erreur d\'appel API',
        };
    }

    /**
     * Retourne la catégorie de l'action
     */
    public function category(): string
    {
        return match ($this) {
            self::LOGIN, self::LOGOUT, self::LOGIN_FAILED,
            self::PASSWORD_RESET, self::PASSWORD_CHANGED,
            self::TWO_FACTOR_ENABLED, self::TWO_FACTOR_DISABLED => 'authentication',

            self::USER_CREATED, self::USER_UPDATED, self::USER_DELETED,
            self::USER_BLOCKED, self::USER_UNBLOCKED => 'user',

            self::COMPANY_CREATED, self::COMPANY_UPDATED, self::COMPANY_DELETED,
            self::COMPANY_ACTIVATED, self::COMPANY_SUSPENDED,
            self::COMPANY_REACTIVATED => 'company',

            self::API_KEY_CREATED, self::API_KEY_REVOKED,
            self::API_KEY_ROTATED => 'api_key',

            self::PAYMENT_CREATED, self::PAYMENT_PROCESSED,
            self::PAYMENT_CONFIRMED, self::PAYMENT_FAILED,
            self::PAYMENT_CANCELLED, self::PAYMENT_REFUNDED => 'payment',

            self::REFUND_CREATED, self::REFUND_PROCESSED,
            self::REFUND_FAILED => 'refund',

            self::PROVIDER_CREATED, self::PROVIDER_UPDATED,
            self::PROVIDER_CONFIGURED, self::PROVIDER_DISABLED => 'provider',

            self::WALLET_CREATED, self::WALLET_CREDITED,
            self::WALLET_DEBITED, self::WALLET_FROZEN,
            self::WALLET_UNFROZEN => 'wallet',

            self::WEBHOOK_ENDPOINT_CREATED, self::WEBHOOK_ENDPOINT_UPDATED,
            self::WEBHOOK_ENDPOINT_DELETED, self::WEBHOOK_DELIVERED,
            self::WEBHOOK_FAILED => 'webhook',

            self::NOTIFICATION_SENT, self::NOTIFICATION_FAILED => 'notification',

            self::SYSTEM_CONFIGURED, self::SYSTEM_BACKUP,
            self::SYSTEM_RESTORE, self::SYSTEM_MAINTENANCE, self::API_ERROR => 'system',
        };
    }

    /**
     * Vérifie si l'action est critique
     */
    public function isCritical(): bool
    {
        return in_array($this, [
            self::API_ERROR,
            self::LOGIN_FAILED,
            self::USER_BLOCKED,
            self::COMPANY_SUSPENDED,
            self::API_KEY_REVOKED,
            self::PAYMENT_FAILED,
            self::PAYMENT_REFUNDED,
            self::REFUND_FAILED,
            self::PROVIDER_DISABLED,
            self::WALLET_FROZEN,
            self::WEBHOOK_FAILED,
            self::SYSTEM_CONFIGURED,
            self::SYSTEM_BACKUP,
            self::SYSTEM_RESTORE,
        ]);
    }
}
