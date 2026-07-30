<?php

/**
 * Types d'événements de webhook
 */
namespace App\Shared\Enums;

enum WebhookEventType: string
{
    // Événements de paiement
    case PAYMENT_CREATED = 'payment.created';
    case PAYMENT_PENDING = 'payment.pending';
    case PAYMENT_PROCESSING = 'payment.processing';
    case PAYMENT_SUCCEEDED = 'payment.succeeded';
    case PAYMENT_FAILED = 'payment.failed';
    case PAYMENT_CANCELLED = 'payment.cancelled';
    case PAYMENT_REFUNDED = 'payment.refunded';
    case PAYMENT_EXPIRED = 'payment.expired';

    // Événements de remboursement
    case REFUND_CREATED = 'refund.created';
    case REFUND_SUCCEEDED = 'refund.succeeded';
    case REFUND_FAILED = 'refund.failed';

    // Événements de payout
    case PAYOUT_CREATED = 'payout.created';
    case PAYOUT_PROCESSING = 'payout.processing';
    case PAYOUT_COMPLETED = 'payout.completed';
    case PAYOUT_FAILED = 'payout.failed';

    // Événements de wallet
    case WALLET_CREDITED = 'wallet.credited';
    case WALLET_DEBITED = 'wallet.debited';

    // Événements d'abonnement
    case SUBSCRIPTION_CREATED = 'subscription.created';
    case SUBSCRIPTION_RENEWED = 'subscription.renewed';
    case SUBSCRIPTION_CANCELLED = 'subscription.cancelled';
    case SUBSCRIPTION_EXPIRED = 'subscription.expired';

    // Événements de fraude
    case FRAUD_DETECTED = 'fraud.detected';
    case FRAUD_REVIEWED = 'fraud.reviewed';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match($this) {
            self::PAYMENT_CREATED => 'Paiement créé',
            self::PAYMENT_PENDING => 'Paiement en attente',
            self::PAYMENT_PROCESSING => 'Paiement en traitement',
            self::PAYMENT_SUCCEEDED => 'Paiement réussi',
            self::PAYMENT_FAILED => 'Paiement échoué',
            self::PAYMENT_CANCELLED => 'Paiement annulé',
            self::PAYMENT_REFUNDED => 'Paiement remboursé',
            self::PAYMENT_EXPIRED => 'Paiement expiré',
            self::REFUND_CREATED => 'Remboursement créé',
            self::REFUND_SUCCEEDED => 'Remboursement réussi',
            self::REFUND_FAILED => 'Remboursement échoué',
            self::PAYOUT_CREATED => 'Retrait créé',
            self::PAYOUT_PROCESSING => 'Retrait en traitement',
            self::PAYOUT_COMPLETED => 'Retrait terminé',
            self::PAYOUT_FAILED => 'Retrait échoué',
            self::WALLET_CREDITED => 'Portefeuille crédité',
            self::WALLET_DEBITED => 'Portefeuille débité',
            self::SUBSCRIPTION_CREATED => 'Abonnement créé',
            self::SUBSCRIPTION_RENEWED => 'Abonnement renouvelé',
            self::SUBSCRIPTION_CANCELLED => 'Abonnement annulé',
            self::SUBSCRIPTION_EXPIRED => 'Abonnement expiré',
            self::FRAUD_DETECTED => 'Fraude détectée',
            self::FRAUD_REVIEWED => 'Fraude examinée',
        };
    }

    /**
     * Retourne la catégorie de l'événement
     */
    public function category(): string
    {
        return match($this) {
            self::PAYMENT_CREATED, self::PAYMENT_PENDING, self::PAYMENT_PROCESSING,
            self::PAYMENT_SUCCEEDED, self::PAYMENT_FAILED, self::PAYMENT_CANCELLED,
            self::PAYMENT_REFUNDED, self::PAYMENT_EXPIRED => 'payment',
            
            self::REFUND_CREATED, self::REFUND_SUCCEEDED, self::REFUND_FAILED => 'refund',
            
            self::PAYOUT_CREATED, self::PAYOUT_PROCESSING, self::PAYOUT_COMPLETED,
            self::PAYOUT_FAILED => 'payout',
            
            self::WALLET_CREDITED, self::WALLET_DEBITED => 'wallet',
            
            self::SUBSCRIPTION_CREATED, self::SUBSCRIPTION_RENEWED,
            self::SUBSCRIPTION_CANCELLED, self::SUBSCRIPTION_EXPIRED => 'subscription',
            
            self::FRAUD_DETECTED, self::FRAUD_REVIEWED => 'fraud',
        };
    }

    /**
     * Vérifie si l'événement est un événement de paiement
     */
    public function isPaymentEvent(): bool
    {
        return $this->category() === 'payment';
    }

    /**
     * Vérifie si l'événement est un événement de remboursement
     */
    public function isRefundEvent(): bool
    {
        return $this->category() === 'refund';
    }
}