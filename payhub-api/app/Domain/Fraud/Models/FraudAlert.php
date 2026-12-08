<?php

/**
 * Modèle représentant une alerte de fraude
 * Générée lorsqu'une règle de fraude est déclenchée
 */

namespace App\Domain\Fraud\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Payment\Models\Payment;
use App\Shared\Enums\FraudAlertStatus;
use App\Shared\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FraudAlert extends Model
{
    use BelongsToCompany;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'payment_id',
        'rule_id',
        'score',
        'status',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'score' => 'decimal:2',
        'status' => FraudAlertStatus::class,
        'reviewed_at' => 'datetime',
    ];

    /**
     * Relation : L'alerte est liée à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Relation : L'alerte est liée à une règle
     *
     * @return BelongsTo<FraudRule, $this>
     */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(FraudRule::class);
    }

    /**
     * Relation : L'alerte a été revue par un utilisateur
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si l'alerte est résolue
     */
    public function isResolved(): bool
    {
        return $this->status?->isResolved() ?? false;
    }

    /**
     * Vérifie si l'alerte est en attente
     */
    public function isPending(): bool
    {
        return $this->status === FraudAlertStatus::PENDING;
    }

    /**
     * Vérifie si c'est un faux positif
     */
    public function isFalsePositive(): bool
    {
        return $this->status === FraudAlertStatus::FALSE_POSITIVE;
    }

    /**
     * Vérifie si la fraude est confirmée
     */
    public function isConfirmed(): bool
    {
        return $this->status === FraudAlertStatus::CONFIRMED;
    }

    /**
     * Marque l'alerte comme revue
     */
    public function markAsReviewed(int $reviewerId, FraudAlertStatus $status): void
    {
        $this->update([
            'status' => $status,
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
        ]);
    }

    /**
     * Marque comme fraude confirmée
     */
    public function confirmFraud(int $reviewerId): void
    {
        $this->markAsReviewed($reviewerId, FraudAlertStatus::CONFIRMED);
    }

    /**
     * Marque comme faux positif
     */
    public function markAsFalsePositive(int $reviewerId): void
    {
        $this->markAsReviewed($reviewerId, FraudAlertStatus::FALSE_POSITIVE);
    }

    /**
     * Scope : Filtrer les alertes en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', FraudAlertStatus::PENDING->value);
    }

    /**
     * Scope : Filtrer les alertes résolues
     */
    public function scopeResolved($query)
    {
        return $query->whereIn('status', [
            FraudAlertStatus::REVIEWED->value,
            FraudAlertStatus::CONFIRMED->value,
            FraudAlertStatus::FALSE_POSITIVE->value,
        ]);
    }

    /**
     * Scope : Filtrer les alertes par score
     */
    public function scopeWithScoreAbove($query, float $score)
    {
        return $query->where('score', '>=', $score);
    }

    /**
     * Scope : Filtrer par paiement
     */
    public function scopeForPayment($query, int $paymentId)
    {
        return $query->where('payment_id', $paymentId);
    }

    public function tenancyRelationPath(): ?string
    {
        return 'payment';
    }
}
