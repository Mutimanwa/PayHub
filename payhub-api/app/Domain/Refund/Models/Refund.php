<?php

/**
 * Modèle représentant un remboursement
 * Gère les remboursements de paiements effectués
 */

namespace App\Domain\Refund\Models;

use App\Domain\Payment\Models\Payment;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Shared\Enums\RefundStatus;
use App\Shared\Support\DateRange;
use App\Shared\Tenancy\BelongsToCompany;
use App\Shared\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Refund extends Model
{
    use BelongsToCompany, HasUuid;

    /**
     * Les attributs qui peuvent être assignés en masse
     */
    protected $fillable = [
        'uuid',
        'payment_id',
        'reference',
        'amount',
        'currency',
        'reason',
        'status',
        'provider_refund_id',
        'cancelled_at',
        'failure_reason',
    ];

    /**
     * Les attributs qui doivent être castés
     */
    protected $casts = [
        'amount' => 'integer',
        'status' => RefundStatus::class,
        'cancelled_at' => 'datetime',
    ];

    /**
     * Relation : Le remboursement appartient à un paiement
     *
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Relation : Le remboursement a plusieurs transactions de wallet
     *
     * @return HasMany<WalletTransaction, $this>
     */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class, 'source_id', 'id')
            ->where('source_type', 'refund');
    }

    /**
     * Raccourci pour obtenir le statut label
     */
    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? $this->status;
    }

    /**
     * Vérifie si le remboursement est terminé
     */
    public function isFinal(): bool
    {
        return $this->status?->isFinal() ?? false;
    }

    /**
     * Vérifie si le remboursement peut être annulé
     */
    public function canBeCancelled(): bool
    {
        return $this->status?->canBeCancelled() ?? false;
    }

    /**
     * Vérifie si le remboursement est en cours de traitement
     */
    public function isProcessing(): bool
    {
        return $this->status?->isProcessing() ?? false;
    }

    /**
     * Marque le remboursement comme en traitement
     */
    public function markAsProcessing(): void
    {
        $this->update(['status' => RefundStatus::PROCESSING->value]);
    }

    /**
     * Marque le remboursement comme réussi
     */
    public function markAsSuccess(?string $providerRefundId = null): void
    {
        $this->update([
            'status' => RefundStatus::SUCCESS->value,
            'provider_refund_id' => $providerRefundId ?? $this->provider_refund_id,
        ]);
    }

    /**
     * Marque le remboursement comme échoué
     */
    public function markAsFailed(string $reason): void
    {
        $this->update([
            'status' => RefundStatus::FAILED->value,
            'failure_reason' => $reason,
        ]);
    }

    /**
     * Annule le remboursement
     */
    public function cancel(): void
    {
        if (! $this->canBeCancelled()) {
            throw new \InvalidArgumentException('Ce remboursement ne peut pas être annulé.');
        }

        $this->update([
            'status' => RefundStatus::CANCELLED->value,
            'cancelled_at' => now(),
        ]);
    }

    /**
     * Scope : Filtrer les remboursements en attente
     */
    public function scopePending($query)
    {
        return $query->where('status', RefundStatus::PENDING->value);
    }

    /**
     * Scope : Filtrer les remboursements en traitement
     */
    public function scopeProcessing($query)
    {
        return $query->where('status', RefundStatus::PROCESSING->value);
    }

    /**
     * Scope : Filtrer les remboursements réussis
     */
    public function scopeSuccessful($query)
    {
        return $query->where('status', RefundStatus::SUCCESS->value);
    }

    /**
     * Scope : Filtrer par paiement
     */
    public function scopeForPayment($query, int $paymentId)
    {
        return $query->where('payment_id', $paymentId);
    }

    /**
     * Scope : Filtrer par période
     */
    public function scopeBetweenDates($query, string $start, string $end)
    {
        return $query->whereBetween('created_at', DateRange::timestamps($start, $end));
    }

    public function effectiveCurrency(): string
    {
        return (string) ($this->currency ?? $this->payment->currency ?? 'EUR');
    }

    public function tenancyRelationPath(): ?string
    {
        return 'payment';
    }
}
