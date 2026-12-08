<?php

/**
 * Statuts possibles pour un paiement
 * Représente le cycle de vie complet d'une transaction
 */

namespace App\Shared\Enums;

enum PaymentStatus: string
{
    case CREATED = 'created';
    case VALIDATING = 'validating';
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SUCCESS = 'success';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case REFUND_PENDING = 'refund_pending';
    case REFUNDED = 'refunded';
    case EXPIRED = 'expired';

    /**
     * Retourne le libellé en français
     */
    public function label(): string
    {
        return match ($this) {
            self::CREATED => 'Créé',
            self::VALIDATING => 'En validation',
            self::PENDING => 'En attente',
            self::PROCESSING => 'En traitement',
            self::SUCCESS => 'Réussi',
            self::FAILED => 'Échoué',
            self::CANCELLED => 'Annulé',
            self::REFUND_PENDING => 'Remboursement en cours',
            self::REFUNDED => 'Remboursé',
            self::EXPIRED => 'Expiré',
        };
    }

    /**
     * Vérifie si le paiement est terminé
     */
    public function isFinal(): bool
    {
        return in_array($this, [
            self::SUCCESS,
            self::FAILED,
            self::CANCELLED,
            self::REFUNDED,
            self::EXPIRED,
        ]);
    }

    /**
     * Vérifie si le paiement peut être remboursé
     */
    public function canBeRefunded(): bool
    {
        return in_array($this, [self::SUCCESS, self::REFUNDED], true);
    }

    /**
     * Vérifie si le paiement peut être annulé
     */
    public function canBeCancelled(): bool
    {
        return in_array($this, [
            self::CREATED,
            self::VALIDATING,
            self::PENDING,
        ]);
    }

    /**
     * Vérifie si le paiement est en cours de traitement
     */
    public function isProcessing(): bool
    {
        return in_array($this, [
            self::VALIDATING,
            self::PENDING,
            self::PROCESSING,
        ]);
    }

    /**
     * Retourne les statuts autorisés pour une transition
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::CREATED => [self::VALIDATING, self::PENDING, self::PROCESSING, self::SUCCESS, self::FAILED, self::CANCELLED, self::EXPIRED],
            self::VALIDATING => [self::PENDING, self::PROCESSING, self::SUCCESS, self::FAILED, self::CANCELLED, self::EXPIRED],
            self::PENDING => [self::PROCESSING, self::SUCCESS, self::FAILED, self::CANCELLED, self::EXPIRED],
            self::PROCESSING => [self::SUCCESS, self::FAILED, self::EXPIRED],
            self::SUCCESS => [self::REFUND_PENDING],
            self::REFUND_PENDING => [self::REFUNDED, self::SUCCESS],
            self::FAILED => [],
            self::CANCELLED => [],
            self::REFUNDED => [self::REFUND_PENDING],
            self::EXPIRED => [],
        };
    }

    /**
     * Vérifie si la transition vers un nouveau statut est valide
     */
    public function canTransitionTo(self $newStatus): bool
    {
        return in_array($newStatus, $this->allowedTransitions());
    }
}
